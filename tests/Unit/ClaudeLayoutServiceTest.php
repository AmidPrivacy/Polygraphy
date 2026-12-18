<?php

namespace Tests\Unit;

use App\Services\Ai\ClaudeLayoutService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClaudeLayoutServiceTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function fenced(): array
    {
        return [
            'bare' => ['{"pages":[]}', '{"pages":[]}'],
            'json fence' => ["```json\n{\"pages\":[]}\n```", '{"pages":[]}'],
            'plain fence' => ["  ```\n{\"pages\":[]}\n```  ", '{"pages":[]}'],
        ];
    }

    #[DataProvider('fenced')]
    public function test_strips_markdown_fences(string $input, string $expected): void
    {
        $this->assertSame($expected, ClaudeLayoutService::stripFences($input));
    }
}
