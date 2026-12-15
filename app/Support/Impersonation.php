<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * "Login as": a super admin works in someone else's account to debug it. The session
 * remembers who they really are, so they can come back; nothing else is stored.
 */
class Impersonation
{
    public const KEY = 'impersonator_id';

    public static function active(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::KEY);
    }

    /** The super admin behind the session, if it is theirs (looked up once a request). */
    public static function impersonator(Request $request): ?User
    {
        if (! self::active($request)) {
            return null;
        }
        $id = (int) $request->session()->get(self::KEY);
        $cached = $request->attributes->get(self::KEY);
        if (! $cached || $cached['id'] !== $id) {
            $admin = User::query()->find($id);
            $cached = ['id' => $id, 'admin' => $admin && $admin->isSuperAdmin() ? $admin : null];
            $request->attributes->set(self::KEY, $cached);
        }

        return $cached['admin'];
    }

    public static function end(Request $request): void
    {
        $request->session()->forget(self::KEY);
        $request->attributes->remove(self::KEY);
    }
}
