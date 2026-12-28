<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a super admin is logged in as someone else: what only the person may do
 * (rename, delete the account, choose the starting level) and the admin area stay
 * closed, and what would change how the person sees the app (notifications read,
 * the tour seen) is skipped. If the admin lost the role or is gone, the borrowed
 * session ends.
 */
class GuardImpersonation
{
    /** Routes closed while logged in as another user. */
    private const BLOCKED_NAMES = ['settings.update', 'settings.destroy'];

    private const BLOCKED_PATHS = ['admin', 'admin/*'];

    /** Changes only the person makes (looking is fine: the dashboard shows the level). */
    private const BLOCKED_CHANGES = ['profile/pro-level.json'];

    /** The person's own "seen" marks: answered as done, nothing changes. */
    private const SKIPPED_PATHS = ['notifications/*/read', 'notifications/read-all', 'profile/tour-seen.json'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Impersonation::active($request)) {
            return $next($request);
        }

        $admin = Impersonation::impersonator($request);
        if (! $admin) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            // Back must not show the borrowed account's pages (config/inertia.php)
            Inertia::clearHistory();

            return $request->expectsJson()
                ? response()->json(['message' => 'Your session has ended'], Response::HTTP_UNAUTHORIZED)
                : redirect('/login');
        }

        $user = $request->user();
        // The person is gone (the admin's remember-me cookie signed them back in), or
        // became an admin meanwhile: the admin is back in their own account
        if (! $user || $user->is($admin) || $user->isSuperAdmin()) {
            Impersonation::end($request);
            if (! $user || ! $user->is($admin)) {
                Auth::guard('web')->login($admin);
                $request->session()->regenerate();
            }
            Inertia::clearHistory();
            // A change meant for the other account must not land in the admin's own
            if (! $request->isMethodSafe()) {
                $message = 'You are back in your own account; nothing was changed';

                return $request->expectsJson() || ! $request->header('X-Inertia')
                    ? response()->json(['message' => $message], Response::HTTP_CONFLICT)
                    : redirect('/dashboard');
            }

            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::BLOCKED_NAMES, true)
            || $request->is(...self::BLOCKED_PATHS)
            || (! $request->isMethodSafe() && $request->is(...self::BLOCKED_CHANGES))) {
            abort(Response::HTTP_FORBIDDEN, 'Not available while logged in as another user');
        }
        if (! $request->isMethodSafe() && $request->is(...self::SKIPPED_PATHS)) {
            return response()->json(['status' => 'ok', 'skipped' => 'logged in as another user']);
        }

        return $next($request);
    }
}
