<?php

namespace App\Services\Receipts;

use App\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Shop logo upload for receipts. Images are validated, trimmed of
 * blank margins, and stored as PNG on the private tenant disk. The
 * stored file keeps its aspect ratio; rendering constrains it to
 * 140x44 (contain) so logos are never cropped or stretched. When no
 * logo exists, receipts fall back to an initials tile.
 */
class ReceiptLogoService
{
    public const DISK = 'tenant_files';

    public const MAX_UPLOAD_BYTES = 2 * 1024 * 1024;

    public const MIN_SOURCE_PX = 200;

    /** Display box on the receipt (contain). */
    public const DISPLAY_MAX_W = 140;

    public const DISPLAY_MAX_H = 44;

    /** Watermark canvas size (px, ~A4 width at 96dpi). */
    private const WATERMARK_W = 794;

    private const WATERMARK_H = 1123;

    private const WATERMARK_MAX_W = 460;

    private const WATERMARK_MAX_H = 460;

    public function pathFor(Company $shop): string
    {
        return sprintf('tenants/%s/branding/logo.png', $this->tenantHash($shop));
    }

    /**
     * Process an uploaded logo and store it, replacing any previous
     * logo. Returns the stored pixel size.
     *
     * @return array{width: int, height: int}
     */
    public function store(Company $shop, UploadedFile $upload): array
    {
        $binary = (string) $upload->get();
        $processed = $this->process($binary);

        Storage::disk(self::DISK)->put($this->pathFor($shop), $processed['contents']);

        $settings = $shop->settings ?? [];
        $settings['receipt_logo_path'] = $this->pathFor($shop);
        $settings['receipt_logo_size'] = [$processed['width'], $processed['height']];
        $shop->forceFill(['settings' => $settings])->save();

        return ['width' => $processed['width'], 'height' => $processed['height']];
    }

    public function remove(Company $shop): void
    {
        $path = $shop->settings['receipt_logo_path'] ?? $this->pathFor($shop);
        Storage::disk(self::DISK)->delete($path);

        $settings = $shop->settings ?? [];
        unset($settings['receipt_logo_path'], $settings['receipt_logo_size']);
        $shop->forceFill(['settings' => $settings])->save();
    }

    public function hasLogo(Company $shop): bool
    {
        $path = $shop->settings['receipt_logo_path'] ?? null;

        return is_string($path) && $path !== '' && Storage::disk(self::DISK)->exists($path);
    }

    /**
     * PNG data URI of the stored logo, or null.
     */
    public function dataUri(Company $shop): ?string
    {
        if (! $this->hasLogo($shop)) {
            return null;
        }

        $contents = Storage::disk(self::DISK)->get($shop->settings['receipt_logo_path']);

        return $contents === null ? null : 'data:image/png;base64,'.base64_encode($contents);
    }

    /**
     * Pixel size the logo should render at inside the 140x44 box.
     *
     * @return array{0: int, 1: int}|null
     */
    public function displaySize(Company $shop): ?array
    {
        if (! $this->hasLogo($shop)) {
            return null;
        }

        [$w, $h] = $shop->settings['receipt_logo_size'] ?? [0, 0];
        if ($w <= 0 || $h <= 0) {
            return null;
        }

        // Contain-fit the stored aspect ratio inside the display box.
        $scale = min(self::DISPLAY_MAX_W / $w, self::DISPLAY_MAX_H / $h);

        return [
            max(1, (int) round($w * $scale)),
            max(1, (int) round($h * $scale)),
        ];
    }

    /**
     * Centred, upright, greyscale watermark at ~5% opacity with true
     * alpha. Only rendered when a logo exists.
     */
    public function watermarkDataUri(Company $shop): ?string
    {
        if (! $this->hasLogo($shop)) {
            return null;
        }

        $contents = Storage::disk(self::DISK)->get($shop->settings['receipt_logo_path']);
        if ($contents === null) {
            return null;
        }

        $src = @imagecreatefromstring($contents);
        if ($src === false) {
            return null;
        }

        [$sw, $sh] = $this->containSize(imagesx($src), imagesy($src), self::WATERMARK_MAX_W, self::WATERMARK_MAX_H);
        $mark = imagecreatetruecolor($sw, $sh);
        imagealphablending($mark, false);
        imagesavealpha($mark, true);
        imagefilledrectangle($mark, 0, 0, $sw, $sh, (int) imagecolorallocatealpha($mark, 0, 0, 0, 127));
        imagecopyresampled($mark, $src, 0, 0, 0, 0, $sw, $sh, imagesx($src), imagesy($src));
        imagefilter($mark, IMG_FILTER_GRAYSCALE);

        // ~5% opacity: opaque source pixels land at GD alpha ~120.
        for ($y = 0; $y < $sh; $y++) {
            for ($x = 0; $x < $sw; $x++) {
                $rgba = imagecolorat($mark, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                if ($a === 127) {
                    continue;
                }
                $newA = 127 - (int) round((127 - $a) * 0.05);
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                imagesetpixel($mark, $x, $y, imagecolorallocatealpha($mark, $r, $g, $b, $newA));
            }
        }

        $canvas = imagecreatetruecolor(self::WATERMARK_W, self::WATERMARK_H);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefilledrectangle($canvas, 0, 0, self::WATERMARK_W, self::WATERMARK_H, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopy($canvas, $mark, (int) ((self::WATERMARK_W - $sw) / 2), (int) ((self::WATERMARK_H - $sh) / 2), 0, 0, $sw, $sh);

        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($mark);
        imagedestroy($canvas);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * Trim transparent/white margins, keep aspect ratio, cap the stored
     * size at 560px on the longest side, and re-encode as PNG.
     *
     * @return array{contents: string, width: int, height: int}
     */
    public function process(string $binary): array
    {
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            throw new RuntimeException('That file is not a readable PNG, JPG or WebP image.');
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < self::MIN_SOURCE_PX || $h < self::MIN_SOURCE_PX) {
            imagedestroy($src);
            throw new RuntimeException('Logo images must be at least '.self::MIN_SOURCE_PX.'px wide and tall.');
        }

        imagepalettetotruecolor($src);
        imagealphablending($src, false);
        imagesavealpha($src, true);

        [$x, $y, $cw, $ch] = $this->contentBounds($src);
        if ($cw < 2 || $ch < 2) {
            imagedestroy($src);
            throw new RuntimeException('That image has no visible logo to use.');
        }

        $scale = min(1.0, 560 / max($cw, $ch));
        $outW = max(1, (int) round($cw * $scale));
        $outH = max(1, (int) round($ch * $scale));

        $out = imagecreatetruecolor($outW, $outH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefilledrectangle($out, 0, 0, $outW, $outH, (int) imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $src, 0, 0, $x, $y, $outW, $outH, $cw, $ch);
        imagedestroy($src);

        ob_start();
        imagepng($out);
        $png = (string) ob_get_clean();
        imagedestroy($out);

        return ['contents' => $png, 'width' => $outW, 'height' => $outH];
    }

    /**
     * Bounding box of non-white, non-transparent pixels.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function contentBounds(\GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $rgba = imagecolorat($img, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                if ($a === 127) {
                    continue;
                }
                $avg = ((($rgba >> 16) & 0xFF) + (($rgba >> 8) & 0xFF) + ($rgba & 0xFF)) / 765;
                if ($avg < 0.97) {
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }

        // Sampled scan may miss the true edge by one step; pad slightly.
        if ($maxX < 0) {
            return [0, 0, 0, 0];
        }

        return [
            max(0, $minX - 1),
            max(0, $minY - 1),
            min($w, $maxX + 2) - max(0, $minX - 1),
            min($h, $maxY + 2) - max(0, $minY - 1),
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function containSize(int $w, int $h, int $maxW, int $maxH): array
    {
        $scale = min($maxW / $w, $maxH / $h, 1.0);

        return [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
    }

    private function tenantHash(Company $shop): string
    {
        return $shop->storage_hash ?: hash('sha256', 'tenant-'.$shop->id);
    }
}
