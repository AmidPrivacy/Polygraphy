<?php

namespace App\Services\Print;

/**
 * Minimal PDF writer: one full-page raster image per page. PNG IDAT data is
 * copied straight into the PDF (FlateDecode + PNG predictor), so it is lossless
 * and needs no re-encoding.
 */
final class PdfWriter
{
    private const PT_PER_MM = 72 / 25.4;

    /** @var list<array{png: string, width_mm: float, height_mm: float, bleed_mm: float}> */
    private array $pages = [];

    /**
     * @param  string  $png  8-bit RGB, non-interlaced PNG covering the full bleed box
     */
    public function addPage(string $png, float $widthMm, float $heightMm, float $bleedMm): void
    {
        $this->pages[] = ['png' => $png, 'width_mm' => $widthMm, 'height_mm' => $heightMm, 'bleed_mm' => $bleedMm];
    }

    public function output(): string
    {
        if ($this->pages === []) {
            throw new \LogicException('A PDF needs at least one page.');
        }

        // Object 1: catalog, 2: page tree, then 3 objects per page (page, content, image).
        $objects = [];
        $kids = [];

        foreach ($this->pages as $i => $page) {
            $pageId = 3 + $i * 3;
            $kids[] = "{$pageId} 0 R";
            [$pxW, $pxH, $idat] = $this->parsePng($page['png']);

            $mediaW = $this->pt($page['width_mm'] + 2 * $page['bleed_mm']);
            $mediaH = $this->pt($page['height_mm'] + 2 * $page['bleed_mm']);
            $b = $this->pt($page['bleed_mm']);
            $trim = sprintf('[%s %s %s %s]', $b, $b, $this->pt($page['width_mm'] + $page['bleed_mm']), $this->pt($page['height_mm'] + $page['bleed_mm']));

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %1$s %2$s] /BleedBox [0 0 %1$s %2$s] /TrimBox %3$s '
                .'/Resources << /XObject << /Im0 %4$d 0 R >> >> /Contents %5$d 0 R >>',
                $mediaW, $mediaH, $trim, $pageId + 2, $pageId + 1,
            );

            $content = "q {$mediaW} 0 0 {$mediaH} 0 0 cm /Im0 Do Q";
            $objects[$pageId + 1] = $this->stream('', $content);
            $objects[$pageId + 2] = $this->stream(
                "/Type /XObject /Subtype /Image /Width {$pxW} /Height {$pxH} /ColorSpace /DeviceRGB "
                ."/BitsPerComponent 8 /Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns {$pxW} >>",
                $idat,
            );
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function stream(string $dict, string $data): string
    {
        return '<< '.$dict.' /Length '.strlen($data)." >>\nstream\n".$data."\nendstream";
    }

    private function pt(float $mm): string
    {
        return rtrim(rtrim(number_format($mm * self::PT_PER_MM, 4, '.', ''), '0'), '.');
    }

    /**
     * @return array{int, int, string} width, height, concatenated IDAT data
     */
    private function parsePng(string $png): array
    {
        if (! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new \InvalidArgumentException('Not a PNG.');
        }

        $pos = 8;
        $idat = '';
        $header = null;
        $length = strlen($png);

        while ($pos + 8 <= $length) {
            $chunkLength = (unpack('N', substr($png, $pos, 4)) ?: throw new \InvalidArgumentException('Corrupt PNG.'))[1];
            $type = substr($png, $pos + 4, 4);
            $data = substr($png, $pos + 8, $chunkLength);
            $pos += 12 + $chunkLength;

            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $data) ?: null;
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($header === null || $header['depth'] !== 8 || $header['color'] !== 2 || $header['interlace'] !== 0) {
            throw new \InvalidArgumentException('PNG must be 8-bit RGB without alpha or interlacing.');
        }

        return [$header['width'], $header['height'], $idat];
    }
}
