<?php

namespace App\Services\Ai;

use App\Exceptions\AiGenerationLimitReached;
use App\Models\AiGenerationLog;
use App\Models\Asset;
use App\Models\Design;
use App\Models\Product;
use App\Models\User;
use App\Services\Layout\LayoutFactory;
use App\Services\Layout\LayoutValidator;
use Illuminate\Support\Str;

/**
 * One AI generation: reserve one of the account's attempts, ask Claude,
 * validate, fall back safely, save the design and log tokens, cost and latency.
 */
final class AiDesignService
{
    public function __construct(
        private readonly LayoutGenerator $generator,
        private readonly LayoutValidator $validator,
        private readonly LayoutFactory $factory,
    ) {}

    /**
     * @param  array<int, string>|null  $assetCodes  null = every asset of the session
     * @param  array<string, mixed>  $brief  style, language and structured content (headline, subheadline, contacts, cta)
     */
    public function generate(
        string $sessionToken,
        ?Design $design,
        Product $product,
        string $prompt,
        int $pageCount,
        ?array $assetCodes,
        User $user,
        array $brief = [],
    ): AiDesignResult {
        // Reserve first: with no attempts left, nothing (not even a blank design) is created.
        $attempt = $this->reserveAttempt($user);

        $hadLayout = $design !== null;
        $design ??= Design::create([
            'session_token' => $sessionToken,
            'user_id' => $user->id,
            'product_id' => $product->id,
            'title' => Str::limit($prompt !== '' ? $prompt : (string) ($brief['content']['headline'] ?? 'AI dizayn'), 60, '…'),
            'layout_json' => $this->factory->blank($product, $pageCount),
        ]);

        $assets = Asset::query()
            ->where('session_token', $sessionToken)
            ->when($assetCodes !== null, fn ($q) => $q->whereIn('asset_code', $assetCodes))
            ->orderBy('id')
            ->get(['asset_code', 'disk', 'file_path', 'width_px', 'height_px', 'aspect_ratio', 'has_alpha', 'dominant_colors']);

        // Pass attempt number so Claude can vary the layout per regeneration
        $attemptNumber = $user->ai_generations_used + 1;
        $brief['attempt_number'] = $attemptNumber;
        // ✅ Pass AI model selection (defaults to 'opus')
        $brief['model'] = $brief['model'] ?? 'opus';

        $started = hrtime(true);
        $result = $this->generator->generate(
            $product,
            $pageCount,
            $prompt,
            $assets->map(fn (Asset $a) => $a->only('asset_code', 'width_px', 'height_px', 'aspect_ratio', 'has_alpha', 'dominant_colors'))->values()->all(),
            $hadLayout ? $design->layout_json['pages'] ?? null : null,
            $brief,
        );
        $latencyMs = (int) ((hrtime(true) - $started) / 1_000_000);

        $error = $result->error;
        $layout = null;

        \Illuminate\Support\Facades\Log::info('AI generation result', [
            'hasPages' => $result->pages !== null,
            'pagesCount' => count($result->pages ?? []),
            'error' => $result->error,
        ]);

        if ($result->pages !== null) {
            // Pages with extracted elements from HTML
            $newPages = $result->pages;

            // MERGE: If there's an existing design, merge old elements with new ones
            if ($hadLayout && isset($design->layout_json['pages'])) {
                $oldPages = $design->layout_json['pages'];
                foreach ($newPages as $pageIdx => &$newPage) {
                    if (isset($oldPages[$pageIdx])) {
                        $oldElements = $oldPages[$pageIdx]['elements'] ?? [];
                        $newElements = $newPage['elements'] ?? [];
                        // Keep old elements, append new ones
                        // (old elements are user-drawn, new are from AI)
                        $newPage['elements'] = array_merge($oldElements, $newElements);
                        \Illuminate\Support\Facades\Log::info('Merged elements', [
                            'page' => $pageIdx,
                            'old_count' => count($oldElements),
                            'new_count' => count($newElements),
                            'merged_count' => count($newPage['elements'])
                        ]);
                    }
                }
            }

            $layout = $this->factory->make($product, $newPages);
            \Illuminate\Support\Facades\Log::info('AI layout created', [
                'has_html' => true,
                'pages_count' => count($newPages),
                'elements_per_page' => array_map(fn($p) => count($p['elements'] ?? []), $newPages),
                'merged' => $hadLayout ? true : false
            ]);
        }

        $usedFallback = $layout === null;

        if ($usedFallback) {
            // A failed generation does not use up the customer's attempt.
            $user->decrement('ai_generations_used');
            $layout = $hadLayout
                ? $design->layout_json
                : $this->factory->fallback($product, $pageCount, $assets->first());
        }

        // STRICT SANITIZE: Remove duplicates, out-of-bounds elements
        if ($layout !== null && isset($layout['pages'])) {
            $productHeight = $product->height_mm;
            $productWidth = $product->width_mm;
            $bleed = $product->bleed_mm ?? 2;
            $maxY = $productHeight + $bleed + 10; // Allow 10mm tolerance

            foreach ($layout['pages'] as &$page) {
                if (!isset($page['elements'])) continue;

                $seenIds = [];
                $cleaned = [];
                $duplicatesRemoved = 0;
                $outOfBoundsRemoved = 0;

                foreach ($page['elements'] as $el) {
                    // Skip out-of-bounds elements
                    $y = $el['y'] ?? 0;
                    $x = $el['x'] ?? 0;
                    if ($y > $maxY || $x > $productWidth + 10) {
                        \Illuminate\Support\Facades\Log::warning('Element out of bounds', ['id' => $el['id'] ?? 'unknown', 'y' => $y, 'x' => $x]);
                        $outOfBoundsRemoved++;
                        continue;
                    }

                    // Skip duplicates - keep only last occurrence
                    $elId = $el['id'] ?? uniqid();
                    if (in_array($elId, $seenIds)) {
                        \Illuminate\Support\Facades\Log::warning('Duplicate element ID removed', ['id' => $elId]);
                        $duplicatesRemoved++;
                        continue;
                    }

                    $seenIds[] = $elId;
                    $cleaned[] = $el;
                }

                $page['elements'] = $cleaned;
                \Illuminate\Support\Facades\Log::info('Page sanitized', [
                    'side' => $page['side'] ?? 'unknown',
                    'final_count' => count($cleaned),
                    'duplicates_removed' => $duplicatesRemoved,
                    'out_of_bounds_removed' => $outOfBoundsRemoved,
                ]);
            }
        }

        // Extract raw AI HTML if present (from HtmlLayoutService._raw_ai_html)
        $rawAiHtml = null;
        if (!empty($layout['pages']) && isset($layout['pages'][0]['_raw_ai_html'])) {
            $rawAiHtml = $layout['pages'][0]['_raw_ai_html'];
            // Remove internal field before saving
            unset($layout['pages'][0]['_raw_ai_html']);
        }

        // Post-process: fix safe-zone violations, auto-fit chips/text
        if ($layout !== null && isset($layout['pages'])) {
            LayoutPostProcessor::process($layout);
        }

        $updateData = ['layout_json' => $layout];
        if ($rawAiHtml) {
            $updateData['raw_ai_html'] = $rawAiHtml;
        }

        $design->updateQuietly($updateData);
        if (! $usedFallback) {
            // Per-design count, for history only: the limit is on the account.
            $design->increment('ai_generations_used');
        }

        AiGenerationLog::create([
            'design_id' => $design->id,
            'user_id' => $user->id,
            'session_token' => $sessionToken,
            'attempt_number' => $attempt,
            'has_existing_layout' => $hadLayout,
            'asset_codes_count' => $assets->count(),
            'prompt_chars' => mb_strlen($prompt),
            'input_tokens' => $result->inputTokens + $result->cacheReadTokens + $result->cacheWriteTokens,
            'output_tokens' => $result->outputTokens,
            'estimated_cost_usd' => $result->estimatedCostUsd(),
            'used_fallback' => $usedFallback,
            'latency_ms' => $latencyMs,
            'error_message' => $error !== null ? Str::limit($error, 495) : null,
        ]);

        return new AiDesignResult($design->refresh(), $usedFallback, $hadLayout === false, $result->debugSource);
    }

    /**
     * Atomic check-and-increment on the account, so parallel requests cannot
     * exceed the allowance.
     */
    private function reserveAttempt(User $user): int
    {
        $reserved = User::query()
            ->whereKey($user->id)
            ->whereColumn('ai_generations_used', '<', 'ai_generations_limit')
            ->increment('ai_generations_used');

        if ($reserved === 0) {
            throw new AiGenerationLimitReached($user->refresh());
        }

        return (int) $user->refresh()->ai_generations_used;
    }
}
