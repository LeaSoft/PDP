<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnsureDatabaseIsMigrated;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\GuardImpersonation;
use App\Http\Middleware\LogActivity;
use App\Http\Middleware\NoStoreForSignedIn;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Outside the web group on purpose: a check every minute must not start a
        // session (they live in the database), set cookies or render Inertia.
        // No throttle either: SELECT 1 costs less than the limiter's own cache writes.
        then: function () {
            Route::get('/api/health', HealthController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            // First: it may end a "Login as" session or refuse the request, and the
            // page data (Inertia) and the activity log must see the outcome
            GuardImpersonation::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureDatabaseIsMigrated::class,
            LogActivity::class,
            // Back after signing out must not show the stored page
            NoStoreForSignedIn::class,
        ]);

        // Register route middleware aliases
        $middleware->alias([
            'super_admin' => EnsureSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A signed-in user opening a page they may not see (403) or that doesn't exist (404)
        // gets it in the app layout with a way back. JSON requests and guests keep the usual answer.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if (! in_array($status, [403, 404], true) || $request->expectsJson() || ! $request->user()) {
                return $response;
            }

            // In case the error came before HandleInertiaRequests ran: the layout needs its props
            // (`auth` and the rest), without them it renders a blank page
            Inertia::share(app(HandleInertiaRequests::class)->share($request));

            return Inertia::render('Error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
