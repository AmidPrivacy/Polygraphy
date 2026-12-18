<?php

namespace App\Services\Ai;

use Illuminate\Contracts\Container\Container;

/**
 * Factory to select between JSON and HTML layout generators.
 * Configurable via ANTHROPIC_LAYOUT_MODE env var (json | html).
 * Defaults to html for superior visual design quality.
 */
final class LayoutGeneratorFactory
{
    public function __construct(private readonly Container $container) {}

    public function make(): LayoutGenerator
    {
        $mode = env('ANTHROPIC_LAYOUT_MODE', 'json');

        $generator = match ($mode) {
            'json' => $this->container->make(ClaudeLayoutService::class),
            'html' => $this->container->make(HtmlLayoutService::class),
            default => $this->container->make(ClaudeLayoutService::class),
        };

        \Illuminate\Support\Facades\Log::info("Layout generator selected: {$mode}", [
            'class' => class_basename($generator),
        ]);

        return $generator;
    }
}
