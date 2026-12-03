<?php

namespace App\Services\Receipts;

use RuntimeException;

/**
 * Turns a raw signature image (canvas PNG data-URL or uploaded file)
 * into a clean, compact PNG: white/transparent margins trimmed,
 * near-white pixels keyed to transparency, ink recoloured dark, and
 * the result scaled to fit 300x100 without cropping or stretching.
 */
class SignatureImageProcessor
{
    public const MAX_WIDTH = 300;

    public const MAX_HEIGHT = 100;

    private const INK = [29, 36, 48]; // #1D2430

    public const DEFAULT_THRESHOLD = 0.92;

    /**
     * @return array{contents: string, width: int, height: int}
     */
    public function process(string $binary, float $threshold = self::DEFAULT_THRESHOLD): array
    {
        $threshold = max(0.05, min(0.999, $threshold));

        $source = @imagecreatefromstring($binary);
        if ($source === false) {
            throw new RuntimeException('That file is not a readable image.');
        }

        // Work on a bounded copy so per-pixel passes stay fast on photos.
        $work = $this->downscaleTo($source, 1200);
        if ($work !== $source) {
            imagedestroy($source);
        }

        imagepalettetotruecolor($work);
        imagealphablending($work, false);
        imagesavealpha($work, true);

        $this->keyOutWhite($work, $threshold);
        [$x, $y, $w, $h] = $this->inkBounds($work);

        if ($w < 2 || $h < 2) {
            imagedestroy($work);
            throw new RuntimeException('No signature ink was found in that image.');
        }

        $cropped = imagecrop($work, ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]);
        imagedestroy($work);
        if ($cropped === false) {
            throw new RuntimeException('Could not process that signature image.');
        }

        [$outW, $outH] = $this->containSize(imagesx($cropped), imagesy($cropped), self::MAX_WIDTH, self::MAX_HEIGHT);
        $out = imagecreatetruecolor($outW, $outH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefilledrectangle($out, 0, 0, $outW, $outH, $transparent);
        imagecopyresampled($out, $cropped, 0, 0, 0, 0, $outW, $outH, imagesx($cropped), imagesy($cropped));
        imagedestroy($cropped);

        ob_start();
        imagepng($out);
        $png = (string) ob_get_clean();
        imagedestroy($out);

        return ['contents' => $png, 'width' => $outW, 'height' => $outH];
    }

    /**
     * Strips a data-URL wrapper and returns the decoded binary.
     */
    public function decodeDataUrl(string $dataUrl): string
    {
        if (preg_match('/^data:image\/[a-zA-Z0-9.+-]+;base64,(.+)$/s', $dataUrl, $m) !== 1) {
            throw new RuntimeException('Signature must be a PNG image.');
        }

        $binary = base64_decode($m[1], true);
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Signature image data could not be read.');
        }

        return $binary;
    }

    /**
     * Turns near-white pixels transparent (with a soft edge) and
     * recolours surviving ink to a single dark colour.
     */
    private function keyOutWhite(\GdImage $img, float $threshold): void
    {
        $w = imagesx($img);
        $h = imagesy($img);
        [$inkR, $inkG, $inkB] = self::INK;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($img, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                if ($a === 127) {
                    continue; // already fully transparent
                }

                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $avg = ($r + $g + $b) / 765; // 0 = black, 1 = white

                if ($avg >= $threshold) {
                    imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, 0, 0, 0, 127));

                    continue;
                }

                // Soft edge: pixels just under the threshold fade out.
                $edge = min(1.0, ($threshold - $avg) / max(0.02, $threshold * 0.35));
                $alpha = 127 - (int) round($edge * 127);
                imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, $inkR, $inkG, $inkB, max(0, min(127, $alpha))));
            }
        }
    }

    /**
     * Bounding box of visible ink, or zeros when the image is blank.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function inkBounds(\GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $a = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
                if ($a < 120) { // mostly opaque
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }

        if ($maxX < 0) {
            return [0, 0, 0, 0];
        }

        return [$minX, $minY, $maxX - $minX + 1, $maxY - $minY + 1];
    }

    private function downscaleTo(\GdImage $img, int $maxSide): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $maxSide / max($w, $h));
        if ($scale >= 1.0) {
            return $img;
        }

        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function containSize(int $w, int $h, int $maxW, int $maxH): array
    {
        $scale = min($maxW / $w, $maxH / $h, 1.0);

        return [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
    }
}
