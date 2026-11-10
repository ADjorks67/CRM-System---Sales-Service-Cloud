<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class RelataDate
{
    public static function friendly(null|Carbon|string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $date = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $date->timezone('Africa/Accra')->format('D j M, g:i a');
    }
}
