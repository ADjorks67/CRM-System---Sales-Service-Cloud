<?php

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;

/**
 * Best-effort audio duration probe. Returns null when ffprobe is not
 * installed so callers can fall back to the size cap.
 */
class AudioProbe
{
    private static ?bool $available = null;

    public function durationSeconds(UploadedFile $file): ?float
    {
        if (! $this->available()) {
            return null;
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return null;
        }

        $command = 'ffprobe -v error -show_entries format=duration -of csv=p=0 '.escapeshellarg($path).' 2>NUL';
        $output = shell_exec($command);
        if (! is_string($output)) {
            return null;
        }

        $duration = trim($output);
        if ($duration === '' || ! is_numeric($duration)) {
            return null;
        }

        return (float) $duration;
    }

    private function available(): bool
    {
        if (self::$available === null) {
            $output = shell_exec('ffprobe -version 2>NUL');
            self::$available = is_string($output) && str_contains($output, 'ffprobe');
        }

        return self::$available;
    }
}
