<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Index');
    }

    /**
     * Update the user's name. The email is managed by Google sign-in.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update(['name' => $request->validated('name')]);

        return to_route('settings.edit');
    }

    /**
     * Delete the user's account. The only super admin cannot delete themself.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        // The lock makes two admins deleting at once wait for each other, so one admin always remains
        $deleted = DB::transaction(function () use ($user) {
            $admins = User::where('super_admin', true)->lockForUpdate()->pluck('id');

            if ($admins->contains($user->id) && $admins->count() === 1) {
                return false;
            }

            // Log out before deleting: logout saves the remember token and would re-insert a deleted user
            Auth::guard('web')->logout();

            // Sessions have no foreign key, so the user's other devices are cleared by hand
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            $user->delete();

            return true;
        });

        if (! $deleted) {
            return back()->withErrors([
                'account' => 'You are the only admin. Give the admin role to someone else before deleting your account.',
            ]);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Back must not show the deleted account's pages (config/inertia.php)
        Inertia::clearHistory();

        return redirect('/login');
    }
}
