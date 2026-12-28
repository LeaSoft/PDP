<?php

namespace App\Http\Controllers;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** "Login as" for super admins (debugging), and the way back. Both are logged. */
class AdminImpersonationController extends Controller
{
    /** POST /admin/users/{user}/login-as.json */
    public function start(Request $request, User $user)
    {
        $admin = $request->user();
        abort_if($user->is($admin), Response::HTTP_UNPROCESSABLE_ENTITY, 'This is your own account');
        abort_if($user->isSuperAdmin(), Response::HTTP_FORBIDDEN, 'You cannot log in as another admin');
        // Their pages would stop at "verify your email", where there is no way back
        abort_if(
            $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail(),
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'This user has not verified their email yet',
        );

        AdminActionLog::create([
            'admin_user_id' => (int) $admin->id,
            'action' => 'login_as_start',
            'target_type' => 'user',
            'target_id' => (int) $user->id,
            'meta' => ['email' => $user->email, 'ip' => $request->ip()],
        ]);

        // A new session id; the admin's remember-me cookie stays theirs
        Auth::guard('web')->login($user);
        $request->session()->put(Impersonation::KEY, (int) $admin->id);
        $request->session()->regenerate();
        // Another person in this browser: Back must not show the admin's pages (config/inertia.php)
        Inertia::clearHistory();

        return response()->json(['redirect' => '/dashboard']);
    }

    /** POST /login-as/stop — back to the admin's own account */
    public function stop(Request $request)
    {
        $admin = Impersonation::impersonator($request);
        // Already back (the session ended or was switched meanwhile): nothing to undo
        if (! $admin) {
            return redirect('/dashboard');
        }
        $target = $request->user();

        Impersonation::end($request);
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        // Back must not show the other person's pages (config/inertia.php)
        Inertia::clearHistory();

        AdminActionLog::create([
            'admin_user_id' => (int) $admin->id,
            'action' => 'login_as_stop',
            'target_type' => 'user',
            'target_id' => (int) $target?->id,
            'meta' => ['email' => $target?->email],
        ]);

        return redirect('/admin/users');
    }
}
