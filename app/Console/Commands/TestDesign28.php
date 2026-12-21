<?php

namespace App\Console\Commands;

use App\Services\Ai\HtmlLayoutService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TestDesign28 extends Command
{
    protected $signature = 'test:design-28';
    protected $description = 'Load design_28 to trigger LayoutPostProcessor';

    public function handle(HtmlLayoutService $service)
    {
        $this->info('Loading design_28 through post-processor...');

        $result = $service->generateFromMock(2);

        if ($result->error) {
            $this->error('Error: ' . $result->error);
            return 1;
        }

        $this->info('✓ Design 28 loaded successfully');
        $this->info('Pages: ' . count($result->pages ?? []));

        // Show footer element positions
        if (isset($result->pages[1])) {
            $back = $result->pages[1];
            foreach ($back['elements'] as $el) {
                if (strpos($el['id'], 'footer') !== false) {
                    $this->line("  {$el['id']}: y={$el['y']}, h={$el['height']}, bottom=" . ($el['y'] + $el['height']));
                }
            }
        }

        return 0;
    }
}
