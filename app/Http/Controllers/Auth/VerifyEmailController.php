<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailVerificationCodeService;
use App\Support\RelataHome;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    public function __construct(
        private readonly EmailVerificationCodeService $codes,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(RelataHome::url($user).'?verified=1');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $this->codes->verify($user, $validated['code'])) {
            return back()->withErrors([
                'code' => 'Invalid or expired verification code.',
            ]);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()
            ->intended(RelataHome::url($user))
            ->with('success', 'Email verified. Continue to billing to activate your shop.');
    }
}
