<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Short-window duplicate submission guard. claim() returns true the
 * first time a key is seen and false for repeats inside the window, so
 * double-clicks, retries and refresh-resubmits cannot create twice.
 */
class SubmissionGuard
{
    public function claim(string $key, int $seconds = 60): bool
    {
        return Cache::add('submission:'.$key, 1, $seconds);
    }
}
