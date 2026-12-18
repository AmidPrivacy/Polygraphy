<?php

namespace App\Services\Print;

use App\Models\Asset;
use App\Models\Design;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Renders designs.layout_json (docs/layout-json-schema.md) into a print PDF:
 * every page is the full bleed box rasterised at config('print.dpi').
 *
 * Each element is drawn on its own transparent layer, then rotated, faded by
 * its opacity and composited onto the page in array (stacking) order.
 */
final class PrintFileRenderer
{
    private const MM_PER_INCH = 25.4;

    /** GD's FreeType sizes assume 96 DPI. */
    private const GD_FONT_DPI = 96;

    private const WEIGHT_STYLES = [
        300 => 'Light', 400 => 'Regular', 500 => 'Medium',
        600 => 'SemiBold', 700 => 'Bold', 800 => 'ExtraBold',
    ];

    private int $dpi;

    private float $bleed = 0.0;

    /** @var array<string, string> */
    private array $fontCache = [];

    public function __construct(?int $dpi = null, private ?string $fontsPath = null)
    {
        $this->dpi = $dpi ?? (int) config('print.dpi', 300);
        $this->fontsPath ??= (string) config('print.fonts_path');
    }

    /**
     * @return string PDF bytes
     */
    public function render(Design $design): string
    {
        $layout = $design->layout_json;
        $canvas = $layout['canvas'] ?? throw new \InvalidArgumentException("Design {$design->id} has no canvas.");
        $pages = $layout['pages'] ?? [];
        if ($pages === []) {
            throw new \InvalidArgumentException("Design {$design->id} has no pages.");
        }

        $assets = $this->loadAssets($design, $pages);
        $pdf = new PdfWriter;

        foreach ($pages as $page) {
            $image = $this->renderPage($page, $canvas, $assets);
            $pdf->addPage($this->toPng($image), (float) $canvas['width_mm'], (float) $canvas['height_mm'], (float) $canvas['bleed_mm']);
            imagedestroy($image);
        }

        return $pdf->output();
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>  $canvas
     * @param  Collection<string, Asset>  $assets  keyed by asset_code
     */
    public function renderPage(array $page, array $canvas, Collection $assets): GdImage
    {
        $this->bleed = (float) $canvas['bleed_mm'];
        $width = $this->len((float) $canvas['width_mm'] + 2 * $this->bleed);
        $height = $this->len((float) $canvas['height_mm'] + 2 * $this->bleed);

        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($image, true);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $this->color($image, '#FFFFFF'));
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $this->color($image, $page['background'] ?? '#FFFFFF'));

        foreach ($page['elements'] ?? [] as $element) {
            $this->drawElement($image, $element, $assets);
        }

        return $image;
    }

    /** Millimetres from the trim origin to an absolute pixel coordinate on the bleed-box page. */
    public function px(float $mm): int
    {
        return (int) round(($mm + $this->bleed) * $this->dpi / self::MM_PER_INCH);
    }

    /** A length in millimetres to pixels. */
    public function len(float $mm): int
    {
        return (int) round($mm * $this->dpi / self::MM_PER_INCH);
    }

    /**
     * @param  array<string, mixed>  $el
     * @param  Collection<string, Asset>  $assets
     */
    private function drawElement(GdImage $page, array $el, Collection $assets): void
    {
        // Edges are rounded independently so adjacent elements never gap or overlap.
        $x0 = $this->px((float) $el['x']);
        $y0 = $this->px((float) $el['y']);
        $w = $this->px((float) $el['x'] + (float) $el['width']) - $x0;
        $h = $this->px((float) $el['y'] + (float) $el['height']) - $y0;
        if ($w <= 0 || $h <= 0) {
            return;
        }

        // $pad: extra pixels around the box the layer needs (e.g. a centred stroke).
        [$layer, $pad] = match ($el['type']) {
            'rect' => $this->rectLayer($el, $w, $h),
            'text' => [$this->textLayer($el, $w, $h), 0],
            'img' => [$this->imageLayer($el, $w, $h, $assets), 0],
            default => throw new \InvalidArgumentException("Unknown element type '{$el['type']}'."),
        };

        // Rotation pivots on the box centre. A text layer can be taller than its box
        // (overflowing lines), so its own centre sits $offY below the pivot.
        $offY = (imagesy($layer) - 2 * $pad - $h) / 2;
        $rotation = fmod((float) ($el['rotation'] ?? 0), 360);
        $rad = deg2rad($rotation);
        $cx = $x0 + $w / 2 - $offY * sin($rad);
        $cy = $y0 + $h / 2 + $offY * cos($rad);

        if ($rotation != 0.0) {
            // GD rotates counter-clockwise; the schema's rotation is clockwise.
            $rotated = imagerotate($layer, -$rotation, $this->clear($layer))
                ?: throw new \RuntimeException('Could not rotate element.');
            imagedestroy($layer);
            $layer = $rotated;
        }

        $opacity = max(0.0, min(1.0, (float) ($el['opacity'] ?? 1)));
        if ($opacity < 1.0) {
            // Adds to every pixel's alpha (0 opaque … 127 transparent). With blending on,
            // GD would composite the faded pixel over the old one and undo the change.
            imagealphablending($layer, false);
            imagefilter($layer, IMG_FILTER_COLORIZE, 0, 0, 0, (int) round(127 * (1 - $opacity)));
        }

        imagecopy($page, $layer, (int) round($cx - imagesx($layer) / 2), (int) round($cy - imagesy($layer) / 2), 0, 0, imagesx($layer), imagesy($layer));
        imagedestroy($layer);
    }

    /**
     * @param  array<string, mixed>  $el
     * @return array{GdImage, int}
     */
    private function rectLayer(array $el, int $w, int $h): array
    {
        $stroke = $el['stroke'] ?? null;
        $strokePx = $stroke !== null ? $this->len((float) ($el['stroke_width_mm'] ?? 0)) : 0;
        $half = intdiv($strokePx + 1, 2);
        $radius = $this->len((float) ($el['radius_mm'] ?? 0));

        $layer = $this->transparent($w + 2 * $half, $h + 2 * $half);
        imagealphablending($layer, false);

        if (($el['fill'] ?? null) !== null) {
            $this->roundedRect($layer, $half, $half, $w, $h, $radius, $this->color($layer, $el['fill']));
        }

        if ($strokePx > 0) {
            // Stroke centred on the box edge, as in the canvas editor: outer shape minus inner shape.
            $ring = $this->transparent(imagesx($layer), imagesy($layer));
            imagealphablending($ring, false);
            $this->roundedRect($ring, 0, 0, imagesx($ring), imagesy($ring), $radius + $half, $this->color($ring, $stroke));
            $inner = $strokePx - $half;
            if ($w - 2 * $inner > 0 && $h - 2 * $inner > 0) {
                $this->roundedRect($ring, $strokePx, $strokePx, imagesx($ring) - 2 * $strokePx, imagesy($ring) - 2 * $strokePx,
                    max(0, $radius - $inner), $this->clear($ring));
            }
            imagealphablending($layer, true);
            imagecopy($layer, $ring, 0, 0, 0, 0, imagesx($ring), imagesy($ring));
            imagedestroy($ring);
        }

        return [$layer, $half];
    }

    private function roundedRect(GdImage $im, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = min($r, intdiv($w, 2), intdiv($h, 2));
        if ($r <= 0) {
            imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, $color);

            return;
        }

        imagefilledrectangle($im, $x + $r, $y, $x + $w - 1 - $r, $y + $h - 1, $color);
        imagefilledrectangle($im, $x, $y + $r, $x + $w - 1, $y + $h - 1 - $r, $color);
        foreach ([[$x + $r, $y + $r], [$x + $w - 1 - $r, $y + $r], [$x + $r, $y + $h - 1 - $r], [$x + $w - 1 - $r, $y + $h - 1 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }

    /**
     * @param  array<string, mixed>  $el
     */
    private function textLayer(array $el, int $w, int $h): GdImage
    {
        $font = $this->font((string) $el['font_family'], (int) ($el['font_weight'] ?? 400), ($el['font_style'] ?? 'normal') === 'italic');
        $fontPx = (float) $el['font_size_pt'] * $this->dpi / 72;
        $size = $fontPx * 72 / self::GD_FONT_DPI;
        $spacing = $this->len((float) ($el['letter_spacing_mm'] ?? 0));
        $lineHeight = $fontPx * (float) ($el['line_height'] ?? 1.2);

        $lines = $this->wrap((string) $el['text'], $w, $size, $font, $spacing);

        // Centre the font's ink extent in each line box (CSS half-leading).
        $ascent = -$this->bbox($size, $font, 'ÄÉÖÇŞĞİ')[7];
        $descent = $this->bbox($size, $font, 'gjpqyş')[1];
        $firstBaseline = ($lineHeight - ($ascent + $descent)) / 2 + $ascent;

        $layer = $this->transparent($w, max($h, (int) ceil(count($lines) * $lineHeight)));
        imagealphablending($layer, true);
        $color = $this->color($layer, (string) $el['color']);

        foreach ($lines as $i => $line) {
            $lineWidth = $this->measure($line, $size, $font, $spacing);
            $x = match ($el['align'] ?? 'left') {
                'center' => ($w - $lineWidth) / 2,
                'right' => $w - $lineWidth,
                default => 0,
            };
            $baseline = (int) round($firstBaseline + $i * $lineHeight);

            if ($spacing === 0) {
                imagettftext($layer, $size, 0, (int) round($x), $baseline, $color, $font, $line);

                continue;
            }

            $chars = mb_str_split($line);
            foreach ($chars as $c => $char) {
                $prefix = implode('', array_slice($chars, 0, $c));
                $cx = $x + $this->measure($prefix, $size, $font, 0) + $c * $spacing;
                imagettftext($layer, $size, 0, (int) round($cx), $baseline, $color, $font, $char);
            }
        }

        return $layer;
    }

    /**
     * Greedy word wrap; explicit "\n" always breaks.
     *
     * @return list<string>
     */
    private function wrap(string $text, int $maxWidth, float $size, string $font, int $spacing): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $paragraph) {
            $current = '';
            foreach (explode(' ', $paragraph) as $word) {
                $candidate = $current === '' ? $word : $current.' '.$word;
                if ($current !== '' && $this->measure($candidate, $size, $font, $spacing) > $maxWidth) {
                    $lines[] = $current;
                    $current = $word;
                } else {
                    $current = $candidate;
                }
            }
            $lines[] = $current;
        }

        return $lines;
    }

    /** Advance width in pixels, including trailing spaces and kerning. */
    private function measure(string $text, float $size, string $font, int $spacing): float
    {
        if ($text === '') {
            return 0;
        }

        return $this->bbox($size, $font, $text.'H')[2] - $this->bbox($size, $font, 'H')[2] + max(0, mb_strlen($text) - 1) * $spacing;
    }

    /**
     * @param  array<string, mixed>  $el
     * @param  Collection<string, Asset>  $assets
     */
    private function imageLayer(array $el, int $w, int $h, Collection $assets): GdImage
    {
        $asset = $assets->get($el['asset_code'])
            ?? throw new \RuntimeException("Asset '{$el['asset_code']}' not found for this design.");
        $bytes = Storage::disk($asset->disk)->get($asset->file_path)
            ?? throw new \RuntimeException("Asset file missing: {$asset->file_path}");
        $src = imagecreatefromstring($bytes) ?: throw new \RuntimeException("Unreadable image: {$asset->file_path}");
        if (! imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }

        $sw = imagesx($src);
        $sh = imagesy($src);
        $layer = $this->transparent($w, $h);
        imagealphablending($layer, false);

        if (($el['fit'] ?? 'contain') === 'cover') {
            // Crop the source to the box's aspect ratio, centred.
            $scale = max($w / $sw, $h / $sh);
            $cropW = (int) round($w / $scale);
            $cropH = (int) round($h / $scale);
            imagecopyresampled($layer, $src, 0, 0, intdiv($sw - $cropW, 2), intdiv($sh - $cropH, 2), $w, $h, $cropW, $cropH);
        } else {
            $scale = min($w / $sw, $h / $sh);
            $dw = max(1, (int) round($sw * $scale));
            $dh = max(1, (int) round($sh * $scale));
            imagecopyresampled($layer, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        }

        imagedestroy($src);

        return $layer;
    }

    private function font(string $family, int $weight, bool $italic): string
    {
        $key = "{$family}|{$weight}|".(int) $italic;
        if (isset($this->fontCache[$key])) {
            return $this->fontCache[$key];
        }

        // Exact weight first, then the nearest available; matching style before the other style.
        $weights = array_keys(self::WEIGHT_STYLES);
        usort($weights, fn (int $a, int $b) => [abs($a - $weight), $a < $weight] <=> [abs($b - $weight), $b < $weight]);
        $base = $this->fontsPath.DIRECTORY_SEPARATOR.$family.DIRECTORY_SEPARATOR.str_replace(' ', '', $family).'-';

        foreach ([$italic, ! $italic] as $useItalic) {
            foreach ($weights as $w) {
                $style = self::WEIGHT_STYLES[$w];
                $name = $useItalic ? ($w === 400 ? 'Italic' : $style.'Italic') : $style;
                if (is_file($path = $base.$name.'.ttf')) {
                    return $this->fontCache[$key] = $path;
                }
            }
        }

        throw new \RuntimeException("No font file for '{$family}' in {$this->fontsPath}.");
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @return Collection<string, Asset>
     */
    private function loadAssets(Design $design, array $pages): Collection
    {
        $codes = [];
        foreach ($pages as $page) {
            foreach ($page['elements'] ?? [] as $element) {
                if (($element['type'] ?? null) === 'img') {
                    $codes[] = (string) $element['asset_code'];
                }
            }
        }

        if ($codes === []) {
            return collect();
        }

        return Asset::query()
            ->where('session_token', $design->session_token)
            ->whereIn('asset_code', array_unique($codes))
            ->get()
            ->keyBy('asset_code');
    }

    private function transparent(int $w, int $h): GdImage
    {
        $im = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagealphablending($im, false);
        imagefilledrectangle($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1, $this->clear($im));
        imagesavealpha($im, true);

        return $im;
    }

    /** "#RRGGBB" or "#RRGGBBAA" to a GD colour (GD alpha: 0 opaque, 127 transparent). */
    private function color(GdImage $im, string $hex): int
    {
        if (! preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/i', $hex, $m)) {
            throw new \InvalidArgumentException("Invalid colour '{$hex}'.");
        }
        [$r, $g, $b] = array_map(static fn (string $c): int => max(0, min(255, (int) hexdec($c))), str_split($m[1], 2));
        $alpha = isset($m[2]) ? max(0, min(127, 127 - (int) round(hexdec($m[2]) * 127 / 255))) : 0;

        return $this->allocated(imagecolorallocatealpha($im, $r, $g, $b, $alpha), $hex);
    }

    /** Fully transparent colour. */
    private function clear(GdImage $im): int
    {
        return $this->allocated(imagecolorallocatealpha($im, 0, 0, 0, 127), 'transparent');
    }

    /** Opaque black is colour 0 on truecolour images, so only `false` means failure. */
    private function allocated(int|false $color, string $name): int
    {
        if ($color === false) {
            throw new \RuntimeException("Could not allocate colour '{$name}'.");
        }

        return $color;
    }

    /**
     * @return array<int, int>
     */
    private function bbox(float $size, string $font, string $text): array
    {
        return imagettfbbox($size, 0, $font, $text)
            ?: throw new \RuntimeException("Could not measure text with {$font}.");
    }

    private function toPng(GdImage $image): string
    {
        imagesavealpha($image, false);
        imageinterlace($image, false);
        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }
}
