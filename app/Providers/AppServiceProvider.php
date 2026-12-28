<?php

namespace App\Providers;

use App\Http\Controllers\Auth\GoogleAuthController;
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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // `/signin/auto` (Hub links): its own counter. Over the limit the person just gets the
        // plain login page.
        RateLimiter::for('google-silent', fn (Request $request) => Limit::perMinute(20)
            ->by('google-silent|'.$request->ip())
            ->response(fn () => to_route('login')));

        // Google's callback. The return leg of a silent attempt is not counted here: it is
        // already capped by `google-silent` (one single-use marker per `/signin/auto`), and
        // counting it would let Hub traffic lock out the button.
        RateLimiter::for('google-callback', fn (Request $request) => GoogleAuthController::silentAttemptPending($request)
            ? Limit::none()
            : Limit::perMinute(20)->by('google-callback|'.$request->ip()));
    }
}
