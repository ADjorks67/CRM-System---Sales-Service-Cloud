<?php

namespace App\Support;

class Phone
{
    /**
     * Normalise Ghana numbers toward +233… for customer matching.
     */
    public static function normalizeGhana(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '233') && strlen($digits) >= 12) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+233'.substr($digits, 1);
        }

        if (strlen($digits) === 9) {
            return '+233'.$digits;
        }

        return str_starts_with($phone, '+') ? '+'.$digits : $digits;
    }
}
