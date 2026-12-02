<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class UserTourController extends Controller
{
    /**
     * Mark the product tour as seen ("do not offer it again"). Idempotent: the first value is kept.
     */
    public function seen(Request $request)
    {
        $user = $request->user();

        if ($user->tour_seen_at === null) {
            $user->forceFill(['tour_seen_at' => now()])->save();
        }

        return response()->json(['tour_seen_at' => $user->tour_seen_at->toIso8601String()]);
    }
}
