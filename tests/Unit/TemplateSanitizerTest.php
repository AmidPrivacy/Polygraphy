<?php

namespace Tests\Unit;

use App\Services\Template\TemplateSanitizer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class TemplateSanitizerTest extends TestCase
{
    private function clean(string $text): string
    {
        $layout = ['pages' => [['side' => 'front', 'elements' => [['id' => 't', 'type' => 'text', 'text' => $text]]]]];

        return (new TemplateSanitizer)->sanitize($layout)['layout']['pages'][0]['elements'][0]['text'];
    }

    #[TestWith(['Tel: +994 (50) 123-45-67', 'Tel: '.TemplateSanitizer::PHONE])]
    #[TestWith(['050 123 45 67', TemplateSanitizer::PHONE])]
    #[TestWith(['0501234567', TemplateSanitizer::PHONE])]
    #[TestWith(['Satış: sales@firma.com.az', 'Satış: '.TemplateSanitizer::EMAIL])]
    #[TestWith(['https://firma.az/menu', TemplateSanitizer::URL])]
    #[TestWith(['firma.com', TemplateSanitizer::URL])]
    #[TestWith(['Instagram: @firma_baku', 'Instagram: '.TemplateSanitizer::HANDLE])]
    public function test_contact_details_are_replaced(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->clean($text));
    }

    #[TestWith(['Since 2015'])]
    #[TestWith(['Qiymət: 25.50 AZN'])]
    #[TestWith(['Nizami küç. 10, mən. 45'])]
    #[TestWith(['Əli Məmmədov — Satış meneceri'])]
    public function test_ordinary_text_is_kept(string $text): void
    {
        $this->assertSame($text, $this->clean($text));
    }

    public function test_images_are_removed_and_reported(): void
    {
        $result = (new TemplateSanitizer)->sanitize(['pages' => [['side' => 'front', 'elements' => [
            ['id' => 'image_1', 'type' => 'img', 'asset_code' => 'img_7'],
            ['id' => 'rect_1', 'type' => 'rect'],
        ]]]]);

        $this->assertSame(['rect_1'], array_column($result['layout']['pages'][0]['elements'], 'id'));
        $this->assertSame([['page' => 0, 'element_id' => 'image_1', 'kind' => 'image', 'original' => 'img_7']], $result['findings']);
    }
}
