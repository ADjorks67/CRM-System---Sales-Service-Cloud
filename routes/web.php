<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        $user = auth()->user();

        // Relata shop staff land on Today — not the legacy Sales Cloud home.
        if ($user?->company_id !== null) {
            return redirect()->route('today');
        }

        return app(HomeController::class)(request());
    }

    return app(WelcomeController::class)();
})->name('welcome');

Route::permanentRedirect('/welcome', '/');

Route::middleware('auth')->group(function (): void {
    Route::post('/home/assistant/dismiss', [HomeController::class, 'dismissAssistant'])->name('home.assistant.dismiss');
});

require __DIR__.'/auth.php';
require __DIR__.'/relata.php';
require __DIR__.'/users.php';
require __DIR__.'/accounts.php';
require __DIR__.'/contacts.php';
require __DIR__.'/leads.php';
require __DIR__.'/opportunities.php';
require __DIR__.'/cases.php';
require __DIR__.'/tasks.php';
require __DIR__.'/imports.php';
require __DIR__.'/search.php';
require __DIR__.'/reports.php';
require __DIR__.'/events.php';
require __DIR__.'/dashboards.php';
require __DIR__.'/subscriptions.php';
require __DIR__.'/attachments.php';
require __DIR__.'/mfa.php';
require __DIR__.'/api_tokens.php';
require __DIR__.'/api_docs.php';
require __DIR__.'/gdpr.php';
require __DIR__.'/health.php';
