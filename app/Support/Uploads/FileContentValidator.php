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
    ];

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
