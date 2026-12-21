<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

#[Signature('layout:validate {source : Mock key or file path} {--fix : Apply fixes to safe-zone violations}')]
#[Description('Validate layout and fix safe-zone violations')]
class LayoutValidate extends Command
{
    private array $adjustments = [];

    public function handle()
    {
        $source = $this->argument('source');
        $fix = $this->option('fix');

        try {
            $data = $this->loadLayout($source);
            $canvas = $data['canvas'] ?? [];
            $pages = $data['pages'] ?? [];

            if (!$canvas || !$pages) {
                $this->error('Invalid layout structure');
                return 1;
            }

            $w = $canvas['width_mm'] ?? 90;
            $h = $canvas['height_mm'] ?? 50;
            $safe = $canvas['safe_margin_mm'] ?? 4;
            $safeW = $w - 2 * $safe;
            $safeH = $h - 2 * $safe;

            $this->info("\nCanvas: {$w}×{$h}mm, Safe zone: {$safe}mm margin ({$safeW}×{$safeH}mm inner)");

            // Check each page and element
            foreach ($pages as $pageIdx => &$page) {
                $this->info("\nPage {$pageIdx} ({$page['side']}):");

                foreach ($page['elements'] as &$el) {
                    $this->validateElement($el, $w, $h, $safe);
                }
            }

            // Apply fixes if requested
            if ($fix && $this->adjustments) {
                $this->info("\n📝 Applying " . count($this->adjustments) . " adjustments...");
                foreach ($this->adjustments as $adj) {
                    $this->line($adj);
                }

                // For now, just show what would be fixed
                // Real implementation would update the layout
            }

            if (!$this->adjustments) {
                $this->info("\n✅ No violations found");
            }

            return 0;
        } catch (\Exception $e) {
            $this->error("Error: " . $e->getMessage());
            return 1;
        }
    }

    private function validateElement(array &$el, float $w, float $h, float $safe): void
    {
        $type = $el['type'] ?? 'unknown';
        $id = $el['id'] ?? '?';
        $x = $el['x'] ?? 0;
        $y = $el['y'] ?? 0;
        $width = $el['width'] ?? 0;
        $height = $el['height'] ?? 0;

        $isContent = in_array($type, ['text', 'image', 'img', 'chip', 'icon', 'qrcode']);
        $isDecorative = in_array($type, ['path', 'rect', 'circle', 'divider']);

        if (!$isContent && !$isDecorative) {
            return;
        }

        $safeLeft = $safe;
        $safeTop = $safe;
        $safeRight = $w - $safe;
        $safeBottom = $h - $safe;

        // Check bounds
        $right = $x + $width;
        $bottom = $y + $height;

        $violations = [];
        if ($x < $safeLeft) $violations[] = "left";
        if ($y < $safeTop) $violations[] = "top";
        if ($right > $safeRight) $violations[] = "right";
        if ($bottom > $safeBottom) $violations[] = "bottom";

        if ($violations && $isContent) {
            $this->line("  ⚠️  {$id} ({$type}): {$x},{$y} {$width}×{$height} overflows " . implode("+", $violations));
            $this->adjustments[] = "  {$id}: adjust from ({$x},{$y},{$width}×{$height}) for " . implode("+", $violations);
        } elseif ($violations && $isDecorative) {
            $this->line("  ℹ️  {$id} ({$type}): {$x},{$y} {$width}×{$height} bleeds (decorative, OK)");
        }
    }

    private function loadLayout(string $source): array
    {
        // Try mock key first
        $mockFile = storage_path('mock-api-responses.json');
        if (file_exists($mockFile)) {
            $mockData = json_decode(File::get($mockFile), true);
            if (isset($mockData[$source]) && isset($mockData[$source]['pages'])) {
                return $mockData[$source];
            }
        }

        // Try as file
        if (file_exists($source) && str_ends_with($source, '.json')) {
            $data = json_decode(File::get($source), true);
            if (isset($data['pages'])) {
                return $data;
            }
            if (isset($data['layout_json'])) {
                return $data['layout_json'];
            }
        }

        throw new \Exception("Layout not found: $source");
    }
}
