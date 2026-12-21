<?php

namespace App\Services\Ai;

final readonly class GeneratedLayout
{
    /**
     * @param  list<array<string, mixed>>|null  $pages
     */
    public function __construct(
        public ?array $pages,
        public ?string $error = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
        public ?string $debugSource = null,
    ) {}

    public static function failed(string $error, self $usage = new self(null), ?string $debugSource = null): self
    {
        return new self(
            null, $error, $usage->inputTokens, $usage->outputTokens,
            $usage->cacheReadTokens, $usage->cacheWriteTokens, $debugSource,
        );
    }

    public function estimatedCostUsd(): float
    {
        /** @var array{input: float, output: float, cache_read: float, cache_write: float} $price */
        $price = config('services.anthropic.pricing');

        return round((
            $this->inputTokens * $price['input']
            + $this->outputTokens * $price['output']
            + $this->cacheReadTokens * $price['cache_read']
            + $this->cacheWriteTokens * $price['cache_write']
        ) / 1_000_000, 6);
    }
}
