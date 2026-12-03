<?php

use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPaymentPermissionsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::resource('users', UserController::class);
    Route::put('/users/{user}/payment-permissions', [UserPaymentPermissionsController::class, 'update'])
        ->name('users.payment-permissions');
});
