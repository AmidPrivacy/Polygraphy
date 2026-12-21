<?php

namespace App\Console\Commands;

use App\Models\Design;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('layout:reextract {designId : Design ID} {--save : Save extracted layout}')]
#[Description('Re-run parser on stored raw AI HTML')]
class LayoutReextract extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $designId = $this->argument('designId');
        $save = $this->option('save');

        $design = Design::findOrFail($designId);

        if (!$design->raw_ai_html) {
            $this->error("Design {$designId} has no stored raw HTML");
            return 1;
        }

        $this->info("Re-extracting layout for design {$designId}...");

        // Simulate parseHtml extraction on raw HTML
        $html = $design->raw_ai_html;

        // Try to extract JSON
        $jsonStr = $html;
        $jsonStr = preg_replace('/```json\s*/', '', $jsonStr);
        $jsonStr = preg_replace('/```\s*/', '', $jsonStr);
        if (preg_match('/\{[\s\S]*\}/m', $jsonStr, $matches)) {
            $jsonStr = $matches[0];
        }

        $data = json_decode($jsonStr, true);

        if (!$data || !isset($data['pages'])) {
            $this->error('Failed to extract JSON from raw HTML');
            return 1;
        }

        // Show extraction summary
        $this->info('Extraction successful!');
        $this->line('Schema version: ' . ($data['schemaVersion'] ?? $data['version'] ?? '1'));
        $this->line('Pages: ' . count($data['pages'] ?? []));

        foreach ($data['pages'] ?? [] as $i => $page) {
            $this->newLine();
            $this->line("<fg=cyan>Page {$i} (" . ($page['side'] ?? 'unknown') . ")</>");
            $elements = $page['elements'] ?? [];
            $typeCounts = array_count_values(array_map(fn($e) => $e['type'] ?? 'text', $elements));
            foreach ($typeCounts as $type => $count) {
                $this->line("  - {$type}: {$count}");
            }

            // Show path details
            $paths = array_filter($elements, fn($e) => ($e['type'] ?? '') === 'path');
            if ($paths) {
                $this->line('  <fg=yellow>Paths:</fg=yellow>');
                foreach ($paths as $p) {
                    $hasData = !empty($p['data']);
                    $fillType = isset($p['fill'])
                        ? (is_array($p['fill']) ? ($p['fill']['type'] ?? 'object') : ($p['fill'] === null ? 'null' : $p['fill']))
                        : 'missing';
                    $status = $hasData ? '✓' : '✗';
                    $this->line("    {$status} {$p['id']}: data={$hasData}, fill={$fillType}");
                }
            }

            // Show image details
            $images = array_filter($elements, fn($e) => ($e['type'] ?? '') === 'image');
            if ($images) {
                $this->line('  <fg=yellow>Images:</fg=yellow>');
                foreach ($images as $img) {
                    $asset = $img['asset_code'] ?? 'missing';
                    $this->line("    {$img['id']}: asset={$asset}");
                }
            }
        }

        if ($save) {
            // Post-process: fix safe-zone violations
            \App\Services\Ai\LayoutPostProcessor::process($data);
            $design->update(['layout_json' => $data]);
            $this->info("Layout saved to design {$designId}");
        }

        return 0;
    }
}
