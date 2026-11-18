<?php

namespace App\Support;

/**
 * Build a printable QR image for Relata shop posters without a Composer package.
 *
 * Uses the public qrserver.com chart endpoint (HTTPS). The poster also prints the
 * plain order URL so customers can type it if the image fails to load.
 */
class QrSvg
{
    public static function imageUrl(string $payload, int $size = 280): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?'.http_build_query([
            'size' => $size.'x'.$size,
            'margin' => 8,
            'data' => $payload,
        ]);
    }
}
