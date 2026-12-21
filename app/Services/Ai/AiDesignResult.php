<?php

namespace App\Services\Ai;

use App\Models\Design;

final readonly class AiDesignResult
{
    public function __construct(
        public Design $design,
        public bool $usedFallback,
        public bool $created,
        public ?string $debugSource = null,
    ) {}
}
