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
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'ppt' => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'xls' => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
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
        $mime = (string) ($file->getMimeType() ?: '');

        if (! isset($this->allowed[$extension])) {
            throw ValidationException::withMessages([
                'files' => 'This file type is not allowed.',
            ]);
        }

        $detected = finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file->getRealPath()) ?: $mime;

        if (! in_array($detected, $this->allowed[$extension], true) && ! in_array($mime, $this->allowed[$extension], true)) {
            throw ValidationException::withMessages([
                'files' => 'File content does not match its extension.',
            ]);
        }
    }
}
