<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CheckPlan;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureShopOwner;
use App\Http\Middleware\SetTenantContext;
use App\Support\RelataHome;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => RelataHome::url());
        $middleware->validateCsrfTokens(except: [
            'webhooks/paystack',
        ]);
        $middleware->web(append: [
            SetTenantContext::class,
            EnsurePasswordIsChanged::class,
        ]);
        $middleware->alias([
            'auth.api' => AuthenticateApiToken::class,
            'platform' => EnsurePlatformAdmin::class,
            'shop.owner' => EnsureShopOwner::class,
            'plan' => CheckPlan::class,
            'subscription.active' => EnsureActiveSubscription::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('crm:send-task-digests')->dailyAt('07:00');
        $schedule->command('crm:send-overdue-task-notifications')->dailyAt('07:15');
        $schedule->command('crm:send-task-reminders')->everyFiveMinutes();
        $schedule->command('crm:send-report-subscriptions')->everyFiveMinutes();
        $schedule->command('crm:archive-old-records')->dailyAt('02:30');
        $schedule->command('relata:retention-cleanup')->dailyAt('03:15');
    })->create();
