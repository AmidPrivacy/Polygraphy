<?php

namespace App\Services\Layout;

/**
 * The layout_json vocabulary (see docs/layout-json-schema.md), shared by the
 * validator and the structured-output schema sent to Claude.
 */
final class LayoutSchema
{
    public const VERSION = 1;

    /** Fonts the editor and the print renderer both load (all cover Azerbaijani letters). */
    public const FONTS = ['Inter', 'Montserrat', 'Roboto', 'Open Sans', 'Playfair Display'];

    public const FONT_WEIGHTS = [300, 400, 500, 600, 700, 800];

    public const MIN_FONT_SIZE_PT = 6;

    public const MAX_ELEMENTS_PER_PAGE = 60;

    /**
     * JSON schema for Claude's structured output: the pages only. The canvas
     * comes from the product row, so Claude never decides physical sizes.
     *
     * @return array<string, mixed>
     */
    public static function forClaude(): array
    {
        $number = ['type' => 'number'];
        $box = [
            'id' => ['type' => 'string', 'description' => 'Unique across all pages, e.g. name_1'],
            'x' => $number + ['description' => 'mm from the trim-box left edge; negative = bleed'],
            'y' => $number + ['description' => 'mm from the trim-box top edge; negative = bleed'],
            'width' => $number,
            'height' => $number,
            'opacity' => $number + ['description' => '0-1'],
            'rotation' => $number + ['description' => 'Degrees clockwise; usually 0'],
        ];

        $cornerRadius = [
            'cornerRadius' => $number + ['description' => 'Corner radius in mm; 0 = sharp corners (optional, defaults to 0)'],
        ];

        $element = static fn (string $type, array $props): array => [
            'type' => 'object',
            'properties' => ['type' => ['type' => 'string', 'enum' => [$type]]] + $box + $cornerRadius + $props,
            'required' => array_merge(['type'], array_keys($box), array_keys($props)),
            'additionalProperties' => false,
        ];

        $rect = $element('rect', [
            'fill' => ['type' => ['string', 'null'], 'description' => 'Hex #RRGGBB or null'],
            'stroke' => ['type' => ['string', 'null'], 'description' => 'Hex #RRGGBB or null'],
            'stroke_width_mm' => $number,
        ]);

        $text = $element('text', [
            'text' => ['type' => 'string'],
            'font_family' => ['type' => 'string', 'enum' => self::FONTS],
            'font_size_pt' => $number,
            'font_weight' => ['type' => 'integer', 'enum' => self::FONT_WEIGHTS],
            'font_style' => ['type' => 'string', 'enum' => ['normal', 'italic']],
            'color' => ['type' => 'string', 'description' => 'Hex #RRGGBB'],
            'align' => ['type' => 'string', 'enum' => ['left', 'center', 'right']],
            'line_height' => $number,
            'letter_spacing_mm' => $number,
        ]);

        $img = $element('img', [
            'asset_code' => ['type' => 'string', 'description' => 'One of the provided asset codes'],
            'fit' => ['type' => 'string', 'enum' => ['contain', 'cover']],
        ]);

        return [
            'type' => 'object',
            'properties' => [
                'pages' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'side' => ['type' => 'string', 'enum' => ['front', 'back']],
                            'background' => ['type' => 'string', 'description' => 'Hex #RRGGBB'],
                            'elements' => ['type' => 'array', 'items' => ['anyOf' => [$rect, $text, $img]]],
                        ],
                        'required' => ['side', 'background', 'elements'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['pages'],
            'additionalProperties' => false,
        ];
    }
}
