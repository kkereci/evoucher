<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use App\Http\Controllers\Auth\LoginController;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Disable Fortify's authentication routes
        Fortify::ignoreRoutes(); 

        // Register custom login routes to use LoginController instead of Fortify
        app('router')->middleware('checkPort')->get('/login', [LoginController::class, 'showLoginForm'])->name('login');
        app('router')->middleware('checkPort')->post('/login', [LoginController::class, 'login']);
        app('router')->middleware('checkPort')->post('/logout', [LoginController::class, 'logout'])->name('logout');

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input('username')).'|'.$request->ip());
            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
