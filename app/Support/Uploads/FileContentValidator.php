<?php

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class FileContentValidator
{
    /**
     * @var array<string, list<string>>
     */
    private array $allowed = [
        'pdf' => ['application/pdf'],
        // Legacy Office + ZIP container mimes (Windows/Herd often reports OOXML as zip).
        'doc' => ['application/msword', 'application/octet-stream'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => [
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'heic' => ['image/heic', 'image/heif', 'application/octet-stream'],
        'heif' => ['image/heic', 'image/heif', 'application/octet-stream'],
        'svg' => ['image/svg+xml', 'text/plain', 'text/xml', 'application/xml'],
        'ai' => ['application/postscript', 'application/pdf', 'application/octet-stream'],
        'eps' => ['application/postscript', 'application/octet-stream'],
        'psd' => ['image/vnd.adobe.photoshop', 'application/octet-stream'],
        'cdr' => ['application/octet-stream', 'application/x-coreldraw'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'mp3' => ['audio/mpeg', 'audio/mp3'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'],
        'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a'],
        'aac' => ['audio/aac', 'audio/x-aac', 'audio/aacp', 'audio/x-hx-aac-adts'],
        'ogg' => ['audio/ogg', 'application/ogg'],
        'webm' => ['audio/webm'],
    ];

    /**
     * Audio extensions whose real container may be reported by finfo as a
     * video/* mime (m4a is an MP4 box, webm is a WebM container). For these we
     * inspect the container's codec atoms instead of trusting the mime alone.
     *
     * @var list<string>
     */
    private const CONTAINER_AUDIO_EXTENSIONS = ['m4a', 'webm'];

    public function assertAllowed(UploadedFile $file): void
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) ($file->getMimeType() ?: ''));

        if (! isset($this->allowed[$extension])) {
            throw ValidationException::withMessages([
                'files' => 'This file type is not allowed.',
            ]);
        }

        $path = $file->getRealPath();
        $detected = '';
        if (is_string($path) && $path !== '' && is_file($path)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detected = $finfo ? strtolower((string) finfo_file($finfo, $path)) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
        }

        $allowedMimes = $this->allowed[$extension];
        $ok = ($detected !== '' && in_array($detected, $allowedMimes, true))
            || ($mime !== '' && in_array($mime, $allowedMimes, true));

        // Audio must never be a renamed video. finfo reports m4a/webm
        // recordings as video/*, so those two verify codec atoms instead;
        // every other audio extension rejects video containers outright.
        if ($this->isAudioExtension($extension) && $this->isVideoContainerMime($detected)) {
            $ok = in_array($extension, self::CONTAINER_AUDIO_EXTENSIONS, true)
                && $this->containerSoundsLikeAudio($path);
        } elseif (! $ok
            && in_array($extension, self::CONTAINER_AUDIO_EXTENSIONS, true)
            && in_array($detected, ['video/mp4', 'video/webm', 'video/quicktime', 'application/octet-stream'], true)) {
            $ok = $this->containerSoundsLikeAudio($path);
        }

        // OOXML files are ZIP packages; accept zip when the zip contains the expected part.
        if (! $ok && in_array($extension, ['docx', 'pptx', 'xlsx'], true) && $this->looksLikeOfficeZip($path, $extension)) {
            $ok = true;
        }

        if (! $ok) {
            throw ValidationException::withMessages([
                'files' => 'File content does not match its extension.',
            ]);
        }
    }

    private function isAudioExtension(string $extension): bool
    {
        return in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'webm'], true);
    }

    private function isVideoContainerMime(string $mime): bool
    {
        return in_array($mime, [
            'video/mp4',
            'video/quicktime',
            'video/webm',
            'video/x-matroska',
            'video/x-msvideo',
            'video/mpeg',
        ], true);
    }

    /**
     * True when an MP4/WebM-style container carries an audio codec and no
     * video codec. Codec fourccs appear literally inside the container.
     */
    private function containerSoundsLikeAudio(?string $path): bool
    {
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return false;
        }

        $videoCodecs = ['avc1', 'avc3', 'hvc1', 'hev1', 'vp09', 'av01', 'mp4v', 'V_VP8', 'V_VP9', 'V_AV1', 'V_MPEG', 'V_THEORA'];
        $audioCodecs = ['mp4a', 'Opus', 'opus', 'ac-3', 'ec-3', 'dtsc', 'dtsl', 'alac', 'sowt', 'twos', 'lpcm', 'fLaC', 'A_OPUS', 'A_VORBIS', 'A_AAC', 'A_MPEG', 'vorb'];

        return ! $this->fileContains($path, $videoCodecs)
            && $this->fileContains($path, $audioCodecs);
    }

    /**
     * @param  list<string>  $needles
     */
    private function fileContains(string $path, array $needles): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $carry = '';
        while (! feof($handle)) {
            $chunk = fread($handle, 1048576);
            if ($chunk === false || $chunk === '') {
                break;
            }

            $haystack = $carry.$chunk;
            foreach ($needles as $needle) {
                if (strpos($haystack, $needle) !== false) {
                    fclose($handle);

                    return true;
                }
            }

            $carry = substr($haystack, -16);
        }

        fclose($handle);

        return false;
    }

    private function looksLikeOfficeZip(?string $path, string $extension): bool
    {
        if (! is_string($path) || $path === '' || ! class_exists(\ZipArchive::class)) {
            return false;
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        $marker = match ($extension) {
            'docx' => 'word/document.xml',
            'pptx' => 'ppt/presentation.xml',
            'xlsx' => 'xl/workbook.xml',
            default => null,
        };

        $ok = $marker !== null && $zip->locateName($marker) !== false;
        $zip->close();

        return $ok;
    }
}
