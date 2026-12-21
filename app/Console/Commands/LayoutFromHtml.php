<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('layout:from-html {file : Path to HTML file} {--save : Save as new design}')]
#[Description('Extract layout from HTML file (regression test)')]
class LayoutFromHtml extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $filePath = $this->argument('file');

        if (!File::exists($filePath)) {
            $this->error("File not found: {$filePath}");
            return 1;
        }

        $html = File::get($filePath);
        $this->info("Loaded: {$filePath} (" . strlen($html) . " bytes)");

        // Extract JSON
        $jsonStr = $html;
        $jsonStr = preg_replace('/```json\s*/', '', $jsonStr);
        $jsonStr = preg_replace('/```\s*/', '', $jsonStr);
        if (preg_match('/\{[\s\S]*\}/m', $jsonStr, $matches)) {
            $jsonStr = $matches[0];
        }

        $data = json_decode($jsonStr, true);

        if (!$data || !isset($data['pages'])) {
            $this->error('Failed to extract JSON from HTML');
            return 1;
        }

        // Show extraction summary
        $this->newLine();
        $this->info('✓ Extraction successful!');
        $this->line('Schema version: ' . ($data['schemaVersion'] ?? $data['version'] ?? '1'));
        $this->line('Pages: ' . count($data['pages'] ?? []));

        $allValid = true;

        foreach ($data['pages'] ?? [] as $i => $page) {
            $this->newLine();
            $this->line("<fg=cyan>Page {$i} (" . ($page['side'] ?? 'unknown') . ")</>");
            $elements = $page['elements'] ?? [];
            $typeCounts = array_count_values(array_map(fn($e) => $e['type'] ?? 'text', $elements));

            foreach ($typeCounts as $type => $count) {
                $this->line("  {$type}: {$count}");
            }

            // Validate paths
            $paths = array_filter($elements, fn($e) => ($e['type'] ?? '') === 'path');
            if ($paths) {
                $this->line('  <fg=yellow>Paths:</fg=yellow>');
                foreach ($paths as $p) {
                    $hasData = !empty($p['data']);
                    $hasFill = isset($p['fill']);
                    if ($hasFill) {
                        $fillType = is_array($p['fill']) ? ($p['fill']['type'] ?? 'grad') : ($p['fill'] === null ? 'null' : 'solid');
                    } else {
                        $fillType = 'missing';
                    }
                    $status = ($hasData && $hasFill) ? '✓' : '✗';
                    $this->line("    {$status} {$p['id']}: data={$hasData}, fill={$fillType}");
                    if (!$hasData || !$hasFill) $allValid = false;
                }
            }

            // Validate images
            $images = array_filter($elements, fn($e) => ($e['type'] ?? '') === 'image');
            if ($images) {
                $this->line('  <fg=yellow>Images:</fg=yellow>');
                foreach ($images as $img) {
                    $asset = $img['asset_code'] ?? null;
                    $status = $asset ? '✓' : '✗';
                    $this->line("    {$status} {$img['id']}: asset={$asset}");
                    if (!$asset) $allValid = false;
                }
            }
        }

        $this->newLine();
        if ($allValid) {
            $this->info('✓ ALL VALIDATIONS PASSED');
        } else {
            $this->warn('⚠ Some elements missing required fields');
        }

        return 0;
    }
}
