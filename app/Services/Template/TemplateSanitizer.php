<?php

namespace App\Services\Template;

/**
 * Strips a customer's personal details from a layout before it becomes a public
 * template: uploaded images (logos, photos — they also belong to the customer's
 * session) are removed, and emails, links, social handles and phone numbers in text
 * are replaced with placeholders. Names and addresses can't be found reliably by
 * pattern, so an admin reviews the result and can edit the text before approving.
 */
final class TemplateSanitizer
{
    public const EMAIL = 'info@sirket.az';

    public const URL = 'www.sirket.az';

    public const HANDLE = '@sirket';

    public const PHONE = '+994 XX XXX XX XX';

    /** Fewer digits than this is a year, a price or a house number, not a phone. */
    private const PHONE_MIN_DIGITS = 7;

    /**
     * @param  array<string, mixed>  $layout
     * @return array{layout: array<string, mixed>, findings: list<array{page: int, element_id: string, kind: string, original: string}>}
     */
    public function sanitize(array $layout): array
    {
        $findings = [];
        $pages = [];

        foreach ($layout['pages'] ?? [] as $p => $page) {
            $elements = [];
            foreach ($page['elements'] ?? [] as $element) {
                $id = (string) ($element['id'] ?? '');

                if (($element['type'] ?? null) === 'img') {
                    $findings[] = ['page' => $p, 'element_id' => $id, 'kind' => 'image', 'original' => (string) ($element['asset_code'] ?? '')];

                    continue;
                }
                if (($element['type'] ?? null) === 'text' && is_string($element['text'] ?? null)) {
                    $element['text'] = $this->cleanText($element['text'], function (string $kind, string $original) use (&$findings, $p, $id): void {
                        $findings[] = ['page' => $p, 'element_id' => $id, 'kind' => $kind, 'original' => $original];
                    });
                }
                $elements[] = $element;
            }
            $pages[] = ['elements' => $elements] + $page;
        }

        return ['layout' => ['pages' => $pages] + $layout, 'findings' => $findings];
    }

    /**
     * @param  callable(string, string): void  $found
     */
    private function cleanText(string $text, callable $found): string
    {
        // Emails before links (an email contains a domain), links before handles and phones.
        $rules = [
            'email' => ['/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', self::EMAIL],
            // A bare domain right after @ is part of an email (or its placeholder), not a link.
            'url' => ['~\b(?:https?://|www\.)\S+|(?<![@\w.\-])[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:az|com|net|org|info|biz|ru|tr|store|shop|io)\b(?:/\S*)?~iu', self::URL],
            'handle' => ['/(?<![\w@.])@[a-z0-9_.]{3,}/iu', self::HANDLE],
            'phone' => ['/(?:\+|\b00)?\d[\d\s().\-]{5,}\d/u', self::PHONE],
        ];

        foreach ($rules as $kind => [$pattern, $placeholder]) {
            $text = (string) preg_replace_callback($pattern, function (array $m) use ($kind, $placeholder, $found): string {
                if ($m[0] === $placeholder) {
                    return $m[0];
                }
                if ($kind === 'phone' && preg_match_all('/\d/', $m[0]) < self::PHONE_MIN_DIGITS) {
                    return $m[0];
                }
                $found($kind, $m[0]);

                return $placeholder;
            }, $text);
        }

        return $text;
    }
}
