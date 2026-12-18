<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (env('APP_ENV') === 'production') {
            URL::forceScheme('https');
        }

        // `/signin/auto` (Hub links): its own counter, so Hub traffic never locks out the
        // button's callback. Over the limit the person just gets the plain login page.
        RateLimiter::for('google-silent', fn (Request $request) => Limit::perMinute(20)
            ->by('google-silent|'.$request->ip())
            ->response(fn () => to_route('login')));
    }
}
