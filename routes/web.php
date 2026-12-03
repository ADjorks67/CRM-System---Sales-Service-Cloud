<?php

use App\Http\Controllers\CspReportController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::post('/csp-report', CspReportController::class)
    ->middleware('throttle:120,1')
    ->name('csp.report');

Route::get('/', function () {
    if (auth()->check()) {
        $user = auth()->user();

        // Relata shop staff land on Today.
        if ($user?->company_id !== null) {
            return redirect()->route('today');
        }

        if ($user?->isPlatformAdmin()) {
            return redirect()->route('platform.companies.index');
        }
    }

    return app(WelcomeController::class)();
})->name('welcome');

Route::permanentRedirect('/welcome', '/');

require __DIR__.'/auth.php';
require __DIR__.'/relata.php';
require __DIR__.'/users.php';
require __DIR__.'/mfa.php';
require __DIR__.'/gdpr.php';
require __DIR__.'/health.php';
