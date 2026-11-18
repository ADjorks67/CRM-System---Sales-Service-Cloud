<?php

use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SetupAdministratorController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/setup', [SetupAdministratorController::class, 'create'])->name('setup');
    Route::post('/setup', [SetupAdministratorController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('setup.store');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');
});

// Outside guest so an open admin session does not swallow the reset link.
Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
Route::post('/reset-password', [ResetPasswordController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('password.update');

Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
    Route::post('/email/verify', [VerifyEmailController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('verification.verify');
    // Old signed links from earlier emails — send people to the code form.
    Route::get('/email/verify/{id}/{hash}', fn () => redirect()
        ->route('verification.notice')
        ->with('success', 'Enter the 6-digit verification code from your email.'))
        ->name('verification.verify.link');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/password/change', [ForcePasswordChangeController::class, 'create'])->name('password.force');
    Route::post('/password/change', [ForcePasswordChangeController::class, 'store'])->name('password.force.store');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
