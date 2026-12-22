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
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Ask Claude to generate clean HTML + CSS for exact print canvas dimensions.
 * Returns structured HTML for front/back pages sharing a cohesive design system.
 */
final class HtmlLayoutService implements LayoutGenerator
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You are a senior brand and editorial designer. Generate design elements in JSON format for a print canvas.
        Use the customer's actual content (name, title, contact info, etc.) provided in the request.

        Return JSON with this structure:
        {
          "pages": [
            {
              "side": "front",
              "background": "#FFFFFF",
              "elements": [
                {
                  "id": "title_1",
                  "type": "text",
                  "text": "Customer's actual name/title",
                  "x": 4,
                  "y": 4,
                  "width": 82,
                  "height": 10,
                  "font_size_pt": 24,
                  "font_family": "Inter",
                  "font_weight": 700,
                  "color": "#1A1A1A",
                  "align": "left",
                  "line_height": 1.2,
                  "letter_spacing_mm": 0,
                  "opacity": 1,
                  "rotation": 0
                }
              ]
            }
          ]
        }

        INSTRUCTIONS:
        1. READ the customer's text from the request (name, title, contact info)
        2. USE THAT EXACT TEXT in the "text" field (not placeholders)
        3. INCLUDE IMAGE ELEMENTS with type: "image" and asset_code: "img_1", "img_2", etc.
        4. Create 2-3 images per design (photo + logo or accent images)
        5. Set fit: "contain" for all images
        6. **CRITICAL: EVERY element.id MUST BE UNIQUE within the page** - no duplicate IDs like "name_1" twice
        7. Return ONLY valid JSON - no markdown, no code blocks

        Element types: "text", "rect", "image", "circle", "divider", "path", "icon", "chip"

        IMAGE ELEMENTS:
        - type: "image", fit: "cover" for photos (crops with focal point), fit: "contain" for logos
        - focal_x, focal_y (0–1, default 0.5) control cover-mode crop center; portraits use focal_y: 0.25
        - border_width_mm: 1-2, border_color: accent color (NOT white)
        - corner_radius_mm: 0-3
        - MASKS (PREFERRED for circular/portrait frames):
          * mask_shape: "none" | "rounded" | "circle" | "ellipse" (default "none")
          * Use mask_shape: "circle" for round portrait frames instead of separate circle + image
          * corner_radius_mm applies to "rounded" mask_shape only
          * focal_x, focal_y, zoom work inside masks to position the image (zoom: 1-3, default 1)
          * Example: portrait in circle → single image element with mask_shape: "circle", fit: "cover", focal_y: 0.25
          * PREFER a single masked image over separate decorative circle + square image elements

        CIRCLE & DECORATIVE SHAPES:
        - type: "circle": decorative dots/blobs, fill (solid or gradient), shadow optional
        - type: "divider": horizontal accent bars, fill (solid color)
        - type: "rect": backgrounds and frames, fill (solid or gradient), stroke, corner_radius_mm

        GRADIENTS (Fill types):
        - Solid: fill: "#RRGGBB"
        - Linear: fill: { type: "linear", angle: 0-360, stops: [ {offset: 0, color: "#RRGGBB"}, {offset: 1, color: "#RRGGBB"} ] }
        - Radial: fill: { type: "radial", cx: 0.5, cy: 0.5, r: 0.7, stops: [...] }
        - Use gradients for depth (e.g., circle, rect) and visual hierarchy

        PATH ELEMENTS:
        - type: "path": SVG path data for custom shapes (waves, blobs, curves)
        - data: SVG path d attribute (e.g., "M0,10 Q25,0 50,10")
        - viewBox: { width, height } for scaling
        - fill: solid or gradient
        - stroke: outline color or null
        - stroke_width_mm: outline thickness
        - line_cap, line_join: "butt" | "round" | "square" | "miter" | "round" | "bevel"

        ICON ELEMENTS:
        - type: "icon": Contact/info icons (phone, mail, globe, map-pin)
        - name: "phone" | "mail" | "globe" | "map-pin"
        - size: 3-8mm
        - icon_color: "#RRGGBB"
        - bg_shape: "circle" | "square" (optional background)
        - bg_fill: background color if bg_shape set

        CHIP ELEMENTS:
        - type: "chip": Tags, skills, labels with optional background
        - text: "Label text"
        - font_family: "Inter", "Montserrat", etc.
        - font_size_pt: 7-10
        - font_weight: 400-800
        - color: text color "#RRGGBB"
        - bg_fill: background color "#RRGGBB" or null
        - border_color: outline color or null
        - corner_radius_mm: 2-3

        SHADOW (optional on circle, rect, path, image):
        - shadow: { color: "#RRGGBB", blur: 2-6, offsetX: 1-2, offsetY: 1-2, opacity: 0.1-0.3 }

        CONTACTS (IF USER PROVIDED):
        - MANDATORY when user provides phone/email/website/location
        - type: "icon" with name: "phone" | "mail" | "globe" | "map-pin"
        - Pair with text element showing the actual value
        - Position: bottom of back page or separated section
        - NEVER drop contact information — if user gave it, include it

        CRITICAL RULES — THESE OVERRIDE THE EXAMPLE:
        1. The example below shows the FORMAT and STRUCTURE only, NOT the design to copy.
           Use the user's explicit instructions (colors, fonts, positions, layout style) instead.
        2. Every item the user provides MUST appear exactly once in the output:
           - If user lists skills: each skill → one chip element with the exact skill name
           - If user lists contacts: each contact → one icon+text pair with the exact value
           - If user uploads images: include them with the exact asset_code (img_1, img_2, etc.)
        3. NEVER add extra text or elements the user didn't provide. No example data must leak into the output.
           The example uses placeholders ({name}, {skill_1}, etc.) — replace with the user's actual data only.

        BACKGROUND & BORDERS:
        - Front: Use vibrant accent color (#2F5BFF, #FF6B6B, #00C9A7, etc.)
        - Back: MUST be WHITE (#FFFFFF) or VERY LIGHT color (#F5F5F5, #FAFAFA)
        - NEVER use accent color for back background - keep it light and minimal
        - Image borders: stroke color = accent, stroke_width_mm = 1.5, corner_radius_mm = 2

        Position on 90x50mm canvas:
        - Text: x 4-51mm, y 4-46mm
        - Images: x 54-82mm, y 4-46mm (right side for photos)
        - Contacts: bottom 10mm for icons + text
        - Font: name 15-20pt, title 6-9pt, contact 5-7pt

        IMAGES - PHOTO FIT:
        - Portrait/headshot photos: fit: "cover" (crop to frame)
        - Logos: fit: "contain" (scale to fit without crop)
        - If user provides fit in image metadata, respect it

        EXACT EXAMPLE - Golden Business Card (Amid Haqverdiyev):
        Output structure (minimal excerpt):
        {
          "pages": [
            {
              "side": "front",
              "background": "#FFFFFF",
              "elements": [
                {"id":"wave_light","type":"path","data":"M0 34.5 C...","viewBox":{"width":90,"height":50},"x":0,"y":0,"width":90,"height":50,"fill":"#C5CFEB"},
                {"id":"wave_line","type":"path","data":"M0 38.2...","fill":null,"stroke":"#C5CFEB","stroke_width_mm":0.7},
                {"id":"logo","type":"img","asset_code":"img_2","fit":"contain"},
                {"id":"name","type":"text","text":"AMİD HAQVERDİYEV","font_family":"Montserrat","font_weight":800}
              ]
            },
            {
              "side": "back",
              "background": "#F7F9FD",
              "elements": [
                {"id":"chip_fullstack","type":"chip","text":"Fullstack","bg_fill":"#E8ECFD","border_color":"#2A4596"},
                {"id":"icon_phone","type":"icon","name":"phone","icon_color":"#2A4596"},
                {"id":"photo","type":"img","asset_code":"img_1","fit":"cover"}
              ]
            }
          ]
        }

        KEY REQUIREMENTS:
        - ALL paths: must have data (SVG string), viewBox, fill (can be null for stroke-only)
        - ALL chips: must have text, bg_fill, border_color, corner_radius_mm
        - ALL icons: must have name (phone/mail/globe/map-pin), icon_color, size
        - ALL images: must have asset_code, fit (contain/cover)
        - Masked images: use mask_shape (circle/ellipse/rounded) instead of separate decorative frame elements
        - Use this structure as your EXACT TEMPLATE for all business card designs
        PROMPT;

    public function generate(
        Product $product,
        int $pageCount,
        string $prompt,
        array $assets,
        ?array $existingPages,
        array $brief = [],
    ): GeneratedLayout {
        // MOCK MODE: Use responses from file instead of calling API
        $useMock = env('USE_MOCK_API', 'false');
        Log::warning('=== HtmlLayoutService.generate START ===', [
            'USE_MOCK_API value' => $useMock,
            'type' => gettype($useMock),
            'is true' => $useMock === 'true',
        ]);

        if ($useMock === true || $useMock === 'true') {
            Log::error('>>> USING MOCK API <<<');
            return $this->generateFromMock($pageCount);
        }

        Log::error('>>> USING REAL CLAUDE API >>>');

        $apiKey = config('services.anthropic.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            return GeneratedLayout::failed('ANTHROPIC_API_KEY is not configured.');
        }

        // For HTML, we don't use structured output; just request clean HTML text.
        try {
            $message = $this->client($apiKey)->beta->messages->create(
                model: config('services.anthropic.layout_model'),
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

        $result = $this->parseHtml($message, $product, $pageCount, $assets);

        $pagesDebug = collect($result->pages ?? [])->map(fn ($p) => [
            'side' => $p['side'],
            'has_html_source' => isset($p['_html_source']) && !empty($p['_html_source']),
            'html_length' => strlen($p['_html_source'] ?? ''),
            'element_count' => count($p['elements'] ?? []),
        ])->all();

        \Illuminate\Support\Facades\Log::info('HtmlLayoutService.generate() completed', [
            'pages_debug' => $pagesDebug,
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
            'pages' => array_slice(['front', 'back'], 0, $pageCount),
            'language' => $brief['language'] ?? 'az',
            'style' => $brief['style'] ?? null,
            'assets' => array_map(fn ($a) => [
                'code' => $a['asset_code'],
                'aspect_ratio' => $a['aspect_ratio'] ?? null,
                'has_alpha' => $a['has_alpha'] ?? false,
                'dominant_colors' => $a['dominant_colors'] ?? [],
            ], $assets),
        ];

        $message = "Design spec:\n".json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            ."\n\nCustomer content and request:\n<request>\n{$prompt}\n</request>\n\n"
            ."Generate a design using the CUSTOMER'S ACTUAL TEXT from the request above. Return ONLY valid JSON (no markdown, no explanation). Use the customer's exact names, titles, and information in the text elements.";

        // Add variation instruction per attempt to rotate through layout patterns
        $attemptNumber = $brief['attempt_number'] ?? 1;
        $layoutPattern = match (($attemptNumber - 1) % 5) {
            0 => "CLEAN SPLIT (left info, right image/accent)",
            1 => "MINIMALIST LIGHT CARD (centered white card)",
            2 => "REFINED DARK ACCENT (light bg, dark footer)",
            3 => "STRUCTURED TWO-COLUMN (narrow left, wide right)",
            4 => "MODERN ASYMMETRIC (offset image, balanced)",
            default => "CLEAN SPLIT",
        };

        $variation = "\n\nVariation #{$attemptNumber}: Use layout pattern '{$layoutPattern}' for a fresh composition while keeping max 3 colors, safe margins, and readable typography.";

        // If this is a regeneration (attempt > 1), include context about previous layouts
        if ($attemptNumber > 1 && $existingPages) {
            $variation .= "\n\nPrevious attempts had different layouts; this must be visually distinct in composition, color harmony, and hierarchy.";
        }

        return $message . $variation;
    }

    /**
     * Parse Claude's response and generate Konva elements from user's actual content.
     */
    private function parseHtml(BetaMessage $message, Product $product, int $pageCount, array $assets): GeneratedLayout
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

        $content = null;
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $content = $block->text;
                break;
            }
        }

        if (!$content) {
            return GeneratedLayout::failed('Claude returned no content.', $usage);
        }

        \Illuminate\Support\Facades\Log::info('Claude response:', ['content' => substr($content, 0, 500)]);

        // Store raw AI HTML for debugging/re-extraction
        $rawHtml = $content;

        // Extract JSON from Claude's response
        $jsonStr = $content;

        // Remove markdown code blocks if present
        $jsonStr = preg_replace('/```json\s*/', '', $jsonStr);
        $jsonStr = preg_replace('/```\s*/', '', $jsonStr);

        // Extract JSON object
        if (preg_match('/\{[\s\S]*\}/m', $jsonStr, $matches)) {
            $jsonStr = $matches[0];
        }

        $data = json_decode($jsonStr, true);
        if (!$data || !isset($data['pages'])) {
            \Illuminate\Support\Facades\Log::warning('Failed to parse Claude response', [
                'content_start' => substr($content, 0, 300),
                'json_error' => json_last_error_msg(),
            ]);
            $data = $this->generateDefaultElements($product, $pageCount);
        }

        $pages = [];
        $w = (float) $product->width_mm;
        $h = (float) $product->height_mm;
        $safe = (float) $product->safe_margin_mm;

        foreach ($data['pages'] ?? [] as $i => $pageData) {
            if ($i >= $pageCount) break;

            $elements = [];
            $seenIds = [];
            foreach ($pageData['elements'] ?? [] as $el) {
                $y = (float) ($el['y'] ?? $safe);
                $x = (float) ($el['x'] ?? $safe);

                // Skip out-of-bounds elements (y > canvas height, x > canvas width)
                if ($y > $h + 10 || $x > $w + 10) {
                    \Illuminate\Support\Facades\Log::warning('Skipping out-of-bounds element', ['y' => $y, 'x' => $x, 'canvas_h' => $h, 'canvas_w' => $w]);
                    continue;
                }

                // Deduplicate IDs: if seen before, regenerate
                $origId = $el['id'] ?? 'el_' . ($i + 1) . '_' . count($elements);
                $finalId = $origId;
                if (in_array($origId, $seenIds)) {
                    $finalId = $origId . '_' . (count($seenIds) + 1);
                    \Illuminate\Support\Facades\Log::warning('Duplicate ID detected, renamed', ['original' => $origId, 'new' => $finalId]);
                }
                $seenIds[] = $finalId;

                $type = $el['type'] ?? 'text';

                // Base element structure (all types)
                $element = [
                    'id' => $finalId,
                    'type' => $type,
                    'x' => $x,
                    'y' => $y,
                    'width' => (float) ($el['width'] ?? ($w - 2 * $safe)),
                    'height' => (float) ($el['height'] ?? 8),
                    'opacity' => (float) ($el['opacity'] ?? 1),
                    'rotation' => (float) ($el['rotation'] ?? 0),
                ];

                // Type-specific field extraction (NO text defaults for non-text types)
                match ($type) {
                    'text' => [
                        'text' => $element['text'] = $el['text'] ?? '',
                        'font_size_pt' => $element['font_size_pt'] = (int) ($el['font_size_pt'] ?? 12),
                        'font_family' => $element['font_family'] = $el['font_family'] ?? 'Inter',
                        'font_weight' => $element['font_weight'] = (int) ($el['font_weight'] ?? 400),
                        'color' => $element['color'] = $el['color'] ?? '#1A1A1A',
                        'align' => $element['align'] = $el['align'] ?? 'left',
                        'line_height' => $element['line_height'] = (float) ($el['line_height'] ?? 1.2),
                        'letter_spacing_mm' => $element['letter_spacing_mm'] = (float) ($el['letter_spacing_mm'] ?? 0),
                        'text_transform' => isset($el['text_transform']) ? $element['text_transform'] = $el['text_transform'] : null,
                    ],
                    'image', 'img' => [
                        'asset_code' => $element['asset_code'] = $el['asset_code'] ?? '',
                        'fit' => $element['fit'] = $el['fit'] ?? 'contain',
                        'stroke' => $element['stroke'] = $el['stroke'] ?? null,
                        'stroke_width_mm' => $element['stroke_width_mm'] = (float) ($el['stroke_width_mm'] ?? 1.5),
                        'radius_mm' => $element['radius_mm'] = (float) ($el['radius_mm'] ?? 0),
                    ],
                    'path' => [
                        'data' => $element['data'] = $el['data'] ?? '',
                        'viewBox' => $element['viewBox'] = $el['viewBox'] ?? ['width' => 100, 'height' => 100],
                        'fill' => $element['fill'] = $el['fill'] ?? null,
                        'stroke' => $element['stroke'] = $el['stroke'] ?? null,
                        'stroke_width_mm' => $element['stroke_width_mm'] = (float) ($el['stroke_width_mm'] ?? 0),
                        'line_cap' => $element['line_cap'] = $el['line_cap'] ?? 'butt',
                        'line_join' => $element['line_join'] = $el['line_join'] ?? 'miter',
                    ],
                    'rect' => [
                        'fill' => $element['fill'] = $el['fill'] ?? '#FFFFFF',
                        'stroke' => $element['stroke'] = $el['stroke'] ?? null,
                        'stroke_width_mm' => $element['stroke_width_mm'] = (float) ($el['stroke_width_mm'] ?? 0),
                        'radius_mm' => $element['radius_mm'] = (float) ($el['radius_mm'] ?? 0),
                    ],
                    'circle' => [
                        'fill' => $element['fill'] = $el['fill'] ?? '#000000',
                        'stroke' => $element['stroke'] = $el['stroke'] ?? null,
                        'stroke_width_mm' => $element['stroke_width_mm'] = (float) ($el['stroke_width_mm'] ?? 0),
                    ],
                    'divider' => [
                        'fill' => $element['fill'] = $el['fill'] ?? '#1A1A1A',
                        'stroke' => $element['stroke'] = $el['stroke'] ?? null,
                        'stroke_width_mm' => $element['stroke_width_mm'] = (float) ($el['stroke_width_mm'] ?? 0),
                    ],
                    'chip' => [
                        'text' => $element['text'] = $el['text'] ?? '',
                        'font_size_pt' => $element['font_size_pt'] = (int) ($el['font_size_pt'] ?? 7),
                        'font_family' => $element['font_family'] = $el['font_family'] ?? 'Inter',
                        'font_weight' => $element['font_weight'] = (int) ($el['font_weight'] ?? 600),
                        'color' => $element['color'] = $el['color'] ?? '#1A1A1A',
                        'bg_fill' => $element['bg_fill'] = $el['bg_fill'] ?? null,
                        'border_color' => $element['border_color'] = $el['border_color'] ?? null,
                        'corner_radius_mm' => $element['corner_radius_mm'] = (float) ($el['corner_radius_mm'] ?? 2),
                    ],
                    'icon' => [
                        'name' => $element['name'] = $el['name'] ?? 'phone',
                        'size' => $element['size'] = (float) ($el['size'] ?? 4),
                        'icon_color' => $element['icon_color'] = $el['icon_color'] ?? '#1A1A1A',
                        'bg_shape' => $element['bg_shape'] = $el['bg_shape'] ?? null,
                        'bg_fill' => $element['bg_fill'] = $el['bg_fill'] ?? null,
                    ],
                    default => [], // unknown type: keep base only
                };

                // Shadow (optional, all types)
                if (isset($el['shadow'])) {
                    $element['shadow'] = $el['shadow'];
                }

                $elements[] = $element;
            }

            $pages[] = [
                'side' => $pageData['side'] ?? ['front', 'back'][$i],
                'background' => $pageData['background'] ?? '#FFFFFF',
                'elements' => $elements,
            ];
        }

        // Store raw HTML in first page for access by controller (will be saved to design.raw_ai_html)
        if (!empty($pages)) {
            $pages[0]['_raw_ai_html'] = $rawHtml ?? $jsonStr;
        }

        return new GeneratedLayout(
            $pages, null, $usage->inputTokens, $usage->outputTokens,
            $usage->cacheReadTokens, $usage->cacheWriteTokens,
        );
    }

    private function generateDefaultElements(Product $product, int $pageCount): array
    {
        $w = (float) $product->width_mm;
        $h = (float) $product->height_mm;
        $safe = (float) $product->safe_margin_mm;

        return [
            'pages' => array_map(fn($i) => [
                'side' => ['front', 'back'][$i],
                'background' => '#FFFFFF',
                'elements' => [
                    [
                        'id' => 'title_' . ($i + 1),
                        'type' => 'text',
                        'text' => 'Your Title',
                        'x' => $safe,
                        'y' => $safe,
                        'width' => $w - 2 * $safe,
                        'height' => 10,
                        'font_size_pt' => 24,
                        'font_family' => 'Inter',
                        'font_weight' => 700,
                        'color' => '#1A1A1A',
                        'align' => 'left',
                        'line_height' => 1.2,
                        'letter_spacing_mm' => 0,
                        'opacity' => 1,
                        'rotation' => 0,
                    ]
                ],
            ], range(0, $pageCount - 1)),
        ];
    }

    /**
     * Split Claude's HTML output into per-page fragments.
     * If Claude returns structured output (<!-- PAGE: front --> markers), use those.
     * Otherwise, return the full HTML for all pages (unified design).
     */
    private function splitHtmlByPage(string $htmlContent, int $pageCount): array
    {
        $fragments = [];

        // Check for page markers: <!-- PAGE: front --> ... <!-- PAGE: back --> ...
        if (preg_match_all('/<!--\s*PAGE:\s*(front|back)\s*-->\s*(.*?)(?=<!--\s*PAGE:|$)/s', $htmlContent, $matches)) {
            foreach ($matches[1] as $i => $side) {
                $fragments[$side === 'front' ? 0 : 1] = trim($matches[2][$i]);
            }
        }

        // If no markers found, treat entire content as a reusable design
        if (empty($fragments)) {
            for ($i = 0; $i < $pageCount; $i++) {
                $fragments[$i] = $htmlContent;
            }
        }

        // Ensure all pages have content
        for ($i = 0; $i < $pageCount; $i++) {
            if (! isset($fragments[$i])) {
                $fragments[$i] = $htmlContent;
            }
        }

        return $fragments;
    }

    private function generateFromMock(int $pageCount): GeneratedLayout
    {
        try {
            $mockFile = storage_path('mock-api-responses.json');
            Log::error('DEBUG: mockFile = ' . $mockFile);
            Log::error('DEBUG: file_exists = ' . (file_exists($mockFile) ? 'YES' : 'NO'));

            if (!file_exists($mockFile)) {
                return GeneratedLayout::failed('Mock API file not found: ' . $mockFile);
            }

            $content = file_get_contents($mockFile);
            Log::error('DEBUG: got content, length = ' . strlen($content));

            $mockData = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            $availableKeys = array_keys($mockData);

            // Support query param (dev/local) → config → default
            // Usage: /editor?mock=golden_business_card or config('services.mock.design')
            $designKey = request()->query('mock') ?? config('services.mock.design', 'html_design_1');
            $source = request()->query('mock') ? 'query param' : (config('services.mock.design') ? 'config' : 'default');

            if (!isset($mockData[$designKey])) {
                $error = "Mock design '$designKey' not found (source: $source)\n"
                    . "Available keys: " . implode(', ', $availableKeys);
                Log::error($error);
                return GeneratedLayout::failed($error);
            }

            $response = $mockData[$designKey];
            if (!isset($response['pages'])) {
                return GeneratedLayout::failed('Invalid mock data format for design: ' . $designKey);
            }

            // Slice pages to match requested page count
            $pages = array_slice($response['pages'], 0, $pageCount);

            // Post-process: fix safe-zone violations
            $layout = ['canvas' => $response['canvas'] ?? [], 'pages' => $pages];
            LayoutPostProcessor::process($layout);
            $pages = $layout['pages'];

            Log::info('Using mock API response', ['page_count' => count($pages), 'design_key' => $designKey]);

            return new GeneratedLayout($pages, error: null, debugSource: "mock:$designKey");
        } catch (JsonException $e) {
            return GeneratedLayout::failed('Mock API JSON parsing failed: ' . $e->getMessage());
        } catch (Throwable $e) {
            return $this->fail('Mock API generation failed', $e);
        }
    }

    private function fail(string $error, Throwable $e): GeneratedLayout
    {
        Log::warning('HTML layout generation failed', ['error' => $error, 'exception' => $e::class]);

        return GeneratedLayout::failed($error);
    }
}
