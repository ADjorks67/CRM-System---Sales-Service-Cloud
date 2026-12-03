<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\PasswordHistoryService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    public function __construct(private readonly PasswordHistoryService $passwordHistory) {}

    public function create(Request $request, string $token): View
    {
        $this->logoutCurrentSession($request);

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function store(ResetPasswordRequest $request): RedirectResponse
    {
        $this->logoutCurrentSession($request);

        if ($this->isRateLimited($request)) {
            return back()->withErrors(['email' => ['Too many attempts. Please try again later.']]);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $this->passwordHistory->store($user, $password);

                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                    'must_change_password' => false,
                ])->save();

                RateLimiter::clear('login|'.strtolower($user->email));

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }

    private function isRateLimited(Request $request): bool
    {
        $tokenKey = 'password-reset-token|'.$request->string('token')->toString();
        $ipKey = 'password-reset-ip|'.$request->ip();

        if (RateLimiter::tooManyAttempts($tokenKey, 10) || RateLimiter::tooManyAttempts($ipKey, 10)) {
            return true;
        }

        RateLimiter::hit($tokenKey, 3600);
        RateLimiter::hit($ipKey, 3600);

        return false;
    }

    private function logoutCurrentSession(Request $request): void
    {
        if (! Auth::check()) {
            return;
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
