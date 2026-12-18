<?php

namespace App\Services\Ai;

use App\Models\Product;

interface LayoutGenerator
{
    /**
     * Must not throw: failures come back as GeneratedLayout::$error so the
     * caller can fall back and still log the tokens spent.
     *
     * @param  array<int, array{asset_code: string, width_px: int|null, height_px: int|null}>  $assets
     * @param  list<array<string, mixed>>|null  $existingPages
     * @param  array{style?: string|null, language?: string|null, content?: array{headline?: string|null, subheadline?: string|null, contacts?: array<string, string>|null, cta?: string|null}}  $brief
     */
    public function generate(
        Product $product,
        int $pageCount,
        string $prompt,
        array $assets,
        ?array $existingPages,
        array $brief = [],
    ): GeneratedLayout;
}
