<?php

namespace App\Http\Middleware;

use App\Support\AuthFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes password routes (login, registration, reset, change) when the app is Google-only.
 */
class EnsurePasswordLoginEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AuthFeatures::passwordLogin()) {
            return $next($request);
        }

        abort_unless($request->routeIs('register', 'password.request', 'password.reset', 'password.edit', 'password.confirm'), 404);

        return to_route('login');
    }
}
