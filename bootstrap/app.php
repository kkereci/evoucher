<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CheckPort;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\BktS2sBasicAuth;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\OperatorMiddleware;
use App\Http\Middleware\AdminOrOperatorMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
            Route::middleware('web')
                ->group(base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'locale' => SetLocale::class,
            'checkPort' => CheckPort::class,
			'operator' => OperatorMiddleware::class,
			'adminOrOperator' => AdminOrOperatorMiddleware::class,
            'bkt.s2s' => BktS2sBasicAuth::class,

        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->withSchedule(function ($schedule) {
        $schedule->command('vouchers:fetch')->everyMinute();
        $schedule->command('vouchers:release-reserved-vouchers')->hourly();
        $schedule->command('bkt:release-expired-reservations')->everyFiveMinutes();
        $schedule->command('vouchers:verify')->everyFifteenMinutes();
        $schedule->command('vouchers:notify-low-stock')->hourly();
    })->create();
