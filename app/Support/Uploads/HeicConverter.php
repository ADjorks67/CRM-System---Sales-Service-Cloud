<?php

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Convert iPhone HEIC/HEIF artwork to JPEG (RL-FIL-001).
 *
 * Prefers Imagick when the extension is loaded; otherwise tries the ImageMagick
 * `magick` CLI. Environments without either cannot decode HEIC — callers should
 * reject the upload with a clear customer-facing message.
 */
class HeicConverter
{
    /**
     * @return array{contents: string, extension: string, mime: string, original_name: string}|null
     *                                                                                              Null when the upload is not HEIC/HEIF.
     */
    public function convertIfNeeded(UploadedFile $upload): ?array
    {
        $extension = strtolower($upload->getClientOriginalExtension());

        if (! in_array($extension, ['heic', 'heif'], true)) {
            return null;
        }

        $sourcePath = $upload->getRealPath();
        if ($sourcePath === false || $sourcePath === '') {
            throw ValidationException::withMessages([
                'files' => 'Could not read the uploaded photo.',
            ]);
        }

        $jpeg = $this->viaImagick($sourcePath) ?? $this->viaMagickCli($sourcePath);

        if ($jpeg === null) {
            throw ValidationException::withMessages([
                'files' => 'HEIC photos need converting to JPEG on this server. Please export the photo as JPEG or PNG from your phone and upload that instead.',
            ]);
        }

        $base = pathinfo((string) $upload->getClientOriginalName(), PATHINFO_FILENAME) ?: 'photo';
        $safe = Str::slug($base) ?: 'photo';

        return [
            'contents' => $jpeg,
            'extension' => 'jpg',
            'mime' => 'image/jpeg',
            'original_name' => $safe.'.jpg',
        ];
    }

    public function isAvailable(): bool
    {
        return $this->imagickSupportsHeic() || $this->magickCliAvailable();
    }

    private function viaImagick(string $sourcePath): ?string
    {
        if (! $this->imagickSupportsHeic()) {
            return null;
        }

        try {
            $image = new \Imagick($sourcePath);
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(85);
            $blob = $image->getImageBlob();
            $image->clear();
            $image->destroy();

            return is_string($blob) && $blob !== '' ? $blob : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function viaMagickCli(string $sourcePath): ?string
    {
        if (! $this->magickCliAvailable()) {
            return null;
        }

        $temp = tempnam(sys_get_temp_dir(), 'relata-heic-');
        if ($temp === false) {
            return null;
        }

        $target = $temp.'.jpg';
        @unlink($temp);

        try {
            $result = Process::timeout(30)->run([
                'magick',
                $sourcePath,
                '-quality',
                '85',
                $target,
            ]);

            if (! $result->successful() || ! is_file($target)) {
                return null;
            }

            $contents = file_get_contents($target);

            return is_string($contents) && $contents !== '' ? $contents : null;
        } catch (Throwable) {
            return null;
        } finally {
            if (is_file($target)) {
                @unlink($target);
            }
        }
    }

    private function imagickSupportsHeic(): bool
    {
        if (! extension_loaded('imagick') || ! class_exists(\Imagick::class)) {
            return false;
        }

        try {
            $formats = array_map('strtoupper', \Imagick::queryFormats('HEI*'));

            return in_array('HEIC', $formats, true) || in_array('HEIF', $formats, true);
        } catch (Throwable) {
            return false;
        }
    }

    private function magickCliAvailable(): bool
    {
        try {
            $result = Process::timeout(5)->run(['magick', '-version']);

            return $result->successful() && str_contains($result->output(), 'ImageMagick');
        } catch (Throwable) {
            return false;
        }
    }
}
