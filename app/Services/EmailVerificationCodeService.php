<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\EmailVerificationCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class EmailVerificationCodeService
{
    public const CODE_TTL_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public function issue(User $user): void
    {
        $code = (string) random_int(100000, 999999);

        Cache::put($this->cacheKey($user), [
            'hash' => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(self::CODE_TTL_MINUTES));

        $user->notify(new EmailVerificationCodeNotification($code));
    }

    public function verify(User $user, string $code): bool
    {
        $payload = Cache::get($this->cacheKey($user));

        if (! is_array($payload) || ! isset($payload['hash'])) {
            return false;
        }

        $attempts = (int) ($payload['attempts'] ?? 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            return false;
        }

        if (! Hash::check(trim($code), $payload['hash'])) {
            $payload['attempts'] = $attempts + 1;
            Cache::put($this->cacheKey($user), $payload, now()->addMinutes(self::CODE_TTL_MINUTES));

            return false;
        }

        Cache::forget($this->cacheKey($user));

        return true;
    }

    private function cacheKey(User $user): string
    {
        return 'email_verification_code:'.$user->id;
    }
}
