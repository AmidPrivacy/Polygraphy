<?php

namespace App\Services\Ai;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Product;
use App\Services\Layout\LayoutSchema;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Asks Claude for a layout as structured JSON. Images are never sent: Claude
 * only sees asset codes and their pixel dimensions.
 */
final class ClaudeLayoutService implements LayoutGenerator
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You are a world-class print designer crafting clean, professional layouts for a print shop in Azerbaijan.
        Follow a strict design system: clarity, restraint, and cohesion over clutter.
        Return ONLY the JSON pages array, with no markdown fences, prose, or extra text.

        ⚠️ CRITICAL HTML OUTPUT RULES (for _html_source):
        ==================================================
        ABSOLUTE POSITIONING REQUIRED - NEVER USE FLEXBOX/GRID/RELATIVE:

        1. ✅ MUST use: position: absolute; left: Xmm; top: Ymm;
        2. ✅ Container MUST be: position: relative; width: 90mm; height: 50mm;
        3. ✅ EVERY element MUST have inline style with ABSOLUTE positioning
        4. ✅ Format: <h1 style="position: absolute; left: 10mm; top: 15mm; width: 70mm; font-size: 24px; font-family: Inter; font-weight: 700; color: #000000;">Name</h1>
        5. ✅ For images: <img src="FULL_URL" data-asset-code="code_name" style="position: absolute; left: Xmm; top: Ymm; width: Wmm; height: Hmm;" />
        6. ✅ All dimensions in mm, all colors as hex (#RRGGBB)
        7. ❌ NEVER use: display: flex, grid, margin-based layout, classes for positioning
        8. ❌ NEVER use empty src="" - ALWAYS use full URL from spec

        BUSINESS CARD LAYOUT STRUCTURE (90x50mm):
        ==========================================
        MUST follow this structure:

        LEFT SECTION (0-55mm width):
        - Name: x=4mm, y=4mm, width=50mm, font=20-24pt, bold
        - Title: x=4mm, y=12mm, width=50mm, font=10-12pt
        - Skills: x=4mm, y=20mm, width=50mm, font=9-10pt

        RIGHT SECTION (55-90mm width):
        - Photo: x=55mm, y=4mm, width=30mm, height=42mm (prominent!)

        NEVER:
        - Put all text on left with 80mm+ width
        - Put image small or at bottom
        - Leave right side empty
        - Stack elements without balance

        ALWAYS:
        - Use left/right balance (text left, photo right)
        - Make photo prominent (25-30mm width minimum)
        - Keep all elements within safe zone (4mm margin)

        DESIGN SYSTEM RULES
        ===================
        Color Discipline:
        - Use EXACTLY 1 background color, 1 primary text color, 1 accent color (3 total max).
        - Derive colors from the uploaded assets' dominant_colors or pick harmonious neutrals.
        - NO rainbow, NO multi-colored badges, NO random background shapes.
        - If an asset has has_alpha=false (solid background), wrap it in a card or place on a compatible background.
        - Ensure high contrast: dark text on light background (or vice versa). Minimum 4.5:1 WCAG ratio.

        Whitespace & Alignment:
        - Reserve at least 30–35% of the canvas as open space (not filled with shapes, text, or images).
        - Use a strict LEFT or CENTER alignment grid. No scattered elements.
        - Respect safe_margin_mm as a breathing room; never crowd edges.
        - Generous padding between text blocks and images (at least 2–3mm).

        Typography & Print Math:
        - Business cards (90x50mm): headline 13–16pt bold, subheading 10–11pt, body 7.5–8.5pt.
        - Flyers (148x210mm): headline 20–28pt, body 10–12pt, captions 8–9pt.
        - line_height >= 1.25 so descenders ('y', 'g', 'p') never touch the next line.
        - letter_spacing_mm: 0 for body, up to 0.5 for headlines. NO negative spacing.
        - Choose font_family from provided list; use the same family across front and back.

        Visual Consistency Across Sides:
        - If generating both front and back, the back side MUST inherit: color palette, font family, cornerRadius style, and tone from the front.
        - Document the front side's choices and apply them to back.

        Image Handling:
        - Respect aspect_ratio: NEVER stretch or squish. Use fit="contain".
        - If has_alpha=true, images are transparent/PNG; place over compatible backgrounds.
        - If has_alpha=false, images have solid backgrounds; wrap in a card or use a compatible page background.
        - Size images intentionally: not oversized, not thumbnail.

        Layout Structure:
        - All positions/sizes in mm. (0,0) is trim top-left.
        - Bounds: x >= -bleed_mm, y >= -bleed_mm, x+width <= width_mm+bleed_mm, y+height <= height_mm+bleed_mm.
        - Text and images MUST stay inside safe_margin_mm from edges.
        - Rects (shapes) can extend to bleed but NOT beyond.
        - cornerRadius: use 0 (sharp) OR 2–4mm (modern rounded). Be consistent across ALL elements.

        Required fields per element:
        - type: "rect" | "text" | "img"
        - id: unique string (headline_1, logo_1, etc.)
        - x, y, width, height: mm (MUST be numbers, not null)
        - opacity: 0–1
        - rotation: degrees (usually 0)
        - cornerRadius: 0 or 2–4

        For rect: fill and stroke (hex or null), stroke_width_mm >= 0.
        For text: font_family, font_size_pt, color (hex), text, font_weight (300|400|500|600|700|800), font_style ("normal"|"italic"), align ("left"|"center"|"right"), line_height >= 1.25, letter_spacing_mm.
        For img: asset_code, fit ("contain"|"cover").

        ⚠️ DO NOT INCLUDE _html_source! Return ONLY the pages JSON array with elements.
        ⚠️ Elements MUST have exact x, y, width, height in mm - no null values!
        ⚠️ For text: use the ACTUAL customer text, not "Lorem Ipsum" or placeholders.

        Output: ONLY valid JSON pages array (no markdown, no explanation, no _html_source). Example:
        {"pages": [{"side": "front", "background": "#F5F5F5", "elements": [{"id": "name_1", "type": "text", "text": "Customer Name", "x": 8, "y": 6, "width": 70, "height": 10, "font_size_pt": 24, "font_family": "Inter", "font_weight": 700, "color": "#000000", "align": "left", "line_height": 1.25, "letter_spacing_mm": 0, "opacity": 1, "rotation": 0, "cornerRadius": 0}]}]}
        PROMPT;

    public function generate(
        Product $product,
        int $pageCount,
        string $prompt,
        array $assets,
        ?array $existingPages,
        array $brief = [],
    ): GeneratedLayout {
        $apiKey = config('services.anthropic.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            return GeneratedLayout::failed('ANTHROPIC_API_KEY is not configured.');
        }

        $outputConfig = ['format' => ['type' => 'json_schema', 'schema' => LayoutSchema::forClaude()]];
        // Omitted when empty; an unknown value is dropped rather than sent (it would 400).
        $effort = Effort::tryFrom((string) config('services.anthropic.effort'));
        if ($effort !== null) {
            $outputConfig['effort'] = $effort;
        }

        // ✅ Map selected model (haiku/sonnet/opus) to full Claude model ID
        $modelMap = [
            'haiku' => 'claude-haiku-5-5',
            'sonnet' => 'claude-sonnet-5-6',
            'opus' => 'claude-opus-5-6',
        ];
        $selectedModel = $brief['model'] ?? 'opus';
        $claudeModel = $modelMap[$selectedModel]; // Always use user's selection, never .env fallback

        \Illuminate\Support\Facades\Log::info('ClaudeLayoutService: generating layout', [
            'model' => $claudeModel,
            'selected_model' => $selectedModel,
            'page_count' => $pageCount,
            'asset_count' => count($assets),
            'attempt_number' => $brief['attempt_number'] ?? 1,
        ]);

        try {
            $message = $this->client($apiKey)->beta->messages->create(
                model: $claudeModel,
                maxTokens: config('services.anthropic.max_tokens'),
                system: [[
                    'type' => 'text',
                    'text' => self::SYSTEM_PROMPT,
                    'cacheControl' => ['type' => 'ephemeral'],
                ]],
                messages: [[
                    'role' => 'user',
                    'content' => $this->userMessage($product, $pageCount, $prompt, $assets, $existingPages, $brief),
                ]],
                outputConfig: $outputConfig,
                betas: ['server-side-fallback-2026-07-01'],
                fallbacks: 'default',
            );
        } catch (RateLimitException $e) {
            return $this->fail('Claude rate limit: '.$e->getMessage(), $e);
        } catch (APIStatusException $e) {
            return $this->fail("Claude API error ({$e->getType()}): ".$e->getMessage(), $e);
        } catch (APIConnectionException $e) {
            return $this->fail('Claude connection error: '.$e->getMessage(), $e);
        } catch (Throwable $e) {
            return $this->fail('Unexpected error: '.$e->getMessage(), $e);
        }

        $result = $this->parse($message);
        \Illuminate\Support\Facades\Log::info('ClaudeLayoutService.generate() completed', [
            'pages_count' => count($result->pages ?? []),
            'has_error' => $result->error !== null,
        ]);

        return $result;
    }

    private function client(string $apiKey): Client
    {
        return new Client(
            apiKey: $apiKey,
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => config('services.anthropic.timeout')]),
                'maxRetries' => 1,
                'extraHeaders' => array_filter(['anthropic-version' => config('services.anthropic.version')]),
            ],
        );
    }

    /**
     * @param  array<int, array{asset_code: string, width_px: int|null, height_px: int|null, aspect_ratio?: float|null, has_alpha?: bool, dominant_colors?: list<string>|null}>  $assets
     * @param  list<array<string, mixed>>|null  $existingPages
     * @param  array<string, mixed>  $brief
     */
    private function userMessage(Product $product, int $pageCount, string $prompt, array $assets, ?array $existingPages, array $brief): string
    {
        $spec = [
            'product' => $product->name_az,
            'canvas' => [
                'width_mm' => (float) $product->width_mm,
                'height_mm' => (float) $product->height_mm,
                'bleed_mm' => (float) $product->bleed_mm,
                'safe_margin_mm' => (float) $product->safe_margin_mm,
            ],
            'bounds' => [
                'bleed_left' => -(float) $product->bleed_mm,
                'bleed_top' => -(float) $product->bleed_mm,
                'bleed_right' => (float) $product->width_mm + (float) $product->bleed_mm,
                'bleed_bottom' => (float) $product->height_mm + (float) $product->bleed_mm,
                'safe_left' => (float) $product->safe_margin_mm,
                'safe_top' => (float) $product->safe_margin_mm,
                'safe_right' => (float) $product->width_mm - (float) $product->safe_margin_mm,
                'safe_bottom' => (float) $product->height_mm - (float) $product->safe_margin_mm,
            ],
            'pages' => array_slice(['front', 'back'], 0, $pageCount),
            'language' => $brief['language'] ?? 'az',
            'style' => $brief['style'] ?? null,
            'content' => array_filter($brief['content'] ?? [], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'assets' => $assets,
        ];

        // If generating both front and back, extract front palette to enforce consistency
        if ($pageCount === 2 && $existingPages !== null && isset($existingPages[0])) {
            $frontPage = $existingPages[0];
            $spec['front_design_ref'] = [
                'background' => $frontPage['background'] ?? null,
                'fonts_used' => array_unique(array_map(
                    fn ($el) => $el['font_family'] ?? null,
                    array_filter($frontPage['elements'] ?? [], fn ($el) => $el['type'] === 'text')
                )),
                'colors_used' => array_unique(array_merge(
                    [$frontPage['background'] ?? null],
                    array_map(fn ($el) => $el['color'] ?? $el['fill'] ?? null, $frontPage['elements'] ?? [])
                )),
                'cornerRadius_style' => max(array_map(fn ($el) => $el['cornerRadius'] ?? 0, $frontPage['elements'] ?? [0])),
            ];
        }

        if ($existingPages !== null) {
            $spec['existing_layout_pages'] = $existingPages;
        }

        $message = "Layout spec:\n".json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            ."\n\nCustomer request:\n<request>\n{$prompt}\n</request>";

        // ✅ Add explicit instruction to use user's actual data, not templates
        $userDataInstructions = "\n\n⚠️ CRITICAL: Use ONLY the customer's actual data:\n";
        if (!empty($brief['content'])) {
            $userDataInstructions .= "- Customer-provided content: ".json_encode($brief['content'], JSON_UNESCAPED_UNICODE)."\n";
        }
        if (!empty($brief['assets'])) {
            $userDataInstructions .= "- Customer uploaded ".count($brief['assets'])." image(s):\n";
            foreach ($brief['assets'] as $asset) {
                $userDataInstructions .= "  - {$asset['asset_code']}: {$asset['url']} ({$asset['width_px']}x{$asset['height_px']}px)\n";
            }
        }
        $userDataInstructions .= "- NEVER use placeholder text like 'John Doe', 'Company Name', 'Designer', or generic examples.\n";
        $userDataInstructions .= "- Use EXACTLY the customer's text from the content object, or leave fields empty if not provided.\n";
        $userDataInstructions .= "- HTML POSITIONING RULE: Every element MUST have style=\"position: absolute; left: Xmm; top: Ymm; ...\" NOT classes or flexbox.\n";

        // Add variation instruction per attempt
        $attemptNumber = $brief['attempt_number'] ?? 1;
        $variationInstructions = match ($attemptNumber) {
            1 => "\n\nDesign instruction: Create a balanced, centered layout with generous whitespace.",
            2 => "\n\nDesign instruction: Create a bold, asymmetric layout with strong visual hierarchy (images/accent bar on one side).",
            3 => "\n\nDesign instruction: Create a minimal, minimalist layout focused on typography and negative space.",
            4 => "\n\nDesign instruction: Create a grid-based, structured layout with clear rows/columns.",
            5 => "\n\nDesign instruction: Create a modern split layout (left/right halves with distinct visual roles).",
            default => "\n\nDesign instruction: Vary the layout composition distinctly from previous attempts.",
        };

        $finalPrompt = $message . $userDataInstructions . $variationInstructions;

        \Illuminate\Support\Facades\Log::debug('ClaudeLayoutService: full prompt sent', [
            'variation_instruction' => trim($variationInstructions),
            'prompt_length' => strlen($finalPrompt),
        ]);

        return $finalPrompt;
    }

    private function parse(BetaMessage $message): GeneratedLayout
    {
        $usage = new GeneratedLayout(
            pages: null,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: $message->usage->cacheReadInputTokens ?? 0,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens ?? 0,
        );

        if ($message->stopReason !== 'end_turn') {
            return GeneratedLayout::failed("Claude stopped with '{$message->stopReason}'.", $usage);
        }

        $text = null;
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text = $block->text;
                break;
            }
        }

        try {
            $data = json_decode(self::stripFences((string) $text), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return GeneratedLayout::failed('Invalid JSON from Claude: '.$e->getMessage(), $usage);
        }

        if (! is_array($data) || ! isset($data['pages']) || ! is_array($data['pages']) || ! array_is_list($data['pages'])) {
            return GeneratedLayout::failed('Claude response has no pages list.', $usage);
        }

        return new GeneratedLayout(
            $data['pages'], null, $usage->inputTokens, $usage->outputTokens,
            $usage->cacheReadTokens, $usage->cacheWriteTokens,
        );
    }

    /**
     * Structured outputs already return bare JSON; this guards against a ```json fence anyway.
     */
    public static function stripFences(string $text): string
    {
        $text = trim($text);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m) === 1) {
            return $m[1];
        }

        return $text;
    }

    private function fail(string $error, Throwable $e): GeneratedLayout
    {
        Log::warning('AI layout generation failed', ['error' => $error, 'exception' => $e::class]);

        return GeneratedLayout::failed($error);
    }
}
