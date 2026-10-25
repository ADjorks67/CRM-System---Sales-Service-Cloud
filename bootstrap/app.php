<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsurePasswordIsChanged;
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
        $middleware->redirectUsersTo(fn () => route('welcome'));
        $middleware->web(append: [
            EnsurePasswordIsChanged::class,
        ]);
        $middleware->alias([
            'auth.api' => AuthenticateApiToken::class,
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
    })->create();
