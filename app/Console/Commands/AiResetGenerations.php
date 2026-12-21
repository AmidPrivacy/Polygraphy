<?php

namespace App\Console\Commands;

use App\Models\Design;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:reset-generations {designId : Design ID}')]
#[Description('Dev only: Reset ai_generations_used counter for a design')]
class AiResetGenerations extends Command
{
    public function handle()
    {
        $designId = $this->argument('designId');
        $design = Design::findOrFail($designId);

        $old = $design->ai_generations_used;
        $design->update(['ai_generations_used' => 0]);

        $this->info("✓ Reset ai_generations_used for design {$designId}");
        $this->line("  Before: {$old}");
        $this->line("  After: {$design->fresh()->ai_generations_used}");
    }
}
