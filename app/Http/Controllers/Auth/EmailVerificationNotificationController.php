<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\RelataHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()?->hasVerifiedEmail()) {
            return redirect()->intended(RelataHome::url($request->user()));
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', 'A new verification code has been sent to your email.');
    }
}
