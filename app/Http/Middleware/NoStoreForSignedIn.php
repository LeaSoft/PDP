<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A signed-in person's pages are not kept by the browser. With the default "no-cache"
 * the browser still shows its stored copy on Back, so after signing out Back would
 * bring the previous page with its data; "no-store" makes Back ask the server, which
 * sends a signed-out visitor to the sign-in page. Files keep their own caching.
 */
class NoStoreForSignedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user()
            && ! $response instanceof BinaryFileResponse
            && ! $response instanceof StreamedResponse) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
