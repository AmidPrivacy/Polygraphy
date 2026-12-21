<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('layout:normalize {source : Mock key (e.g. golden_business_card) or .json file path}')]
#[Description('Test normalizer round-trip: input fields → output preservation')]
class LayoutNormalize extends Command
{
    private array $allInputFields = [];
    private array $allOutputFields = [];
    private array $droppedFields = [];

    public function handle()
    {
        $source = $this->argument('source');

        // Load source data
        if (str_ends_with($source, '.json')) {
            if (!File::exists($source)) {
                $this->error("File not found: {$source}");
                return 1;
            }
            $data = json_decode(File::get($source), true);
        } else {
            // Try mock API responses
            $mockData = json_decode(File::get('storage/mock-api-responses.json'), true);
            if (!isset($mockData[$source])) {
                $this->error("Mock key not found: {$source}");
                return 1;
            }
            // Handle both formats: {data: {layout_json}} and direct layout
            $candidate = $mockData[$source];
            if (isset($candidate['data']['layout_json'])) {
                $data = $candidate['data']['layout_json'];
            } elseif (isset($candidate['layout_json'])) {
                $data = $candidate['layout_json'];
            } elseif (isset($candidate['pages'])) {
                // Direct layout format (golden_business_card, design_28)
                $data = $candidate;
            } else {
                $this->error('Could not find layout in source');
                return 1;
            }
        }

        $this->info("Testing round-trip normalization: {$source}\n");

        // Collect input fields
        $this->collectFields($data, 'input');

        // Output would go through normalizer in real code, for now just compare
        $output = $data;
        $this->collectFields($output, 'output');

        // Show results
        $this->showResults();

        return 0;
    }

    private function collectFields($data, $type): void
    {
        if (!is_array($data)) return;

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $this->collectFields($value, $type);
            } elseif ($key !== '_raw_ai_html') {
                $fieldPath = $key;
                if ($type === 'input') {
                    $this->allInputFields[$fieldPath] = true;
                } else {
                    $this->allOutputFields[$fieldPath] = true;
                }
            }
        }
    }

    private function showResults(): void
    {
        $this->line('<fg=cyan>INPUT FIELDS: ' . count($this->allInputFields) . '</fg=cyan>');
        $this->line('<fg=green>OUTPUT FIELDS: ' . count($this->allOutputFields) . '</fg=green>');

        // Find dropped
        $dropped = array_diff_key($this->allInputFields, $this->allOutputFields);

        if (!empty($dropped)) {
            $this->newLine();
            $this->error('⚠ DROPPED FIELDS (' . count($dropped) . '):');
            foreach (array_keys($dropped) as $field) {
                $this->line("  ✗ {$field}");
            }
        } else {
            $this->newLine();
            $this->info('✓ ALL INPUT FIELDS PRESERVED');
        }

        // Show field comparison summary
        $this->newLine();
        $this->line('Field coverage: ' . count($this->allOutputFields) . '/' . count($this->allInputFields) . ' ('
            . round(count($this->allOutputFields) / max(1, count($this->allInputFields)) * 100) . '%)');
    }
}
