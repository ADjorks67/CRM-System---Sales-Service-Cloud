<?php

use App\Http\Controllers\Api\TodayDashboardPollController;
use App\Http\Controllers\Auth\ShopRegistrationController;
use App\Http\Controllers\Public\OrderTrackingController;
use App\Http\Controllers\Public\PublicOrderController;
use App\Http\Controllers\Setup\ShopSetupWizardController;
use App\Http\Controllers\TodayDashboardController;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/register-shop', [ShopRegistrationController::class, 'create'])->name('register.shop');
    Route::post('/register-shop', [ShopRegistrationController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('register.shop.store');
});

Route::prefix('order/{shop}')->name('public.orders.')->group(function (): void {
    Route::get('/', [PublicOrderController::class, 'create'])->name('create');
    Route::post('/', [PublicOrderController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('store');
    Route::get('/confirmation/{token}', [PublicOrderController::class, 'confirmation'])->name('confirmation');
    Route::get('/track/{token}', [OrderTrackingController::class, 'show'])->name('track');
});

Route::middleware(['auth', SetTenantContext::class])->group(function (): void {
    Route::get('/today', TodayDashboardController::class)->name('today');
    Route::get('/api/today/poll', TodayDashboardPollController::class)
        ->middleware('throttle:30,1')
        ->name('today.poll');

    Route::get('/setup/wizard', [ShopSetupWizardController::class, 'edit'])->name('setup.wizard');
    Route::post('/setup/wizard', [ShopSetupWizardController::class, 'update'])->name('setup.wizard.update');
});
