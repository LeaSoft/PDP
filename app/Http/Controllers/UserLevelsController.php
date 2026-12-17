<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ProfessionalLevelService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserLevelsController extends Controller
{
    /**
     * GET /users/levels — moderator page for adjusting users' starting levels
     */
    public function page(Request $request)
    {
        $this->authorizeModerator($request);

        return Inertia::render('users/Levels');
    }

    /**
     * GET /users/levels.json — list users with their levels
     * Filter: q (case-insensitive substring of name or email)
     * Fields: user_id, name, email, pro_level_key, current_level_key
     */
    public function index(Request $request)
    {
        $this->authorizeModerator($request);

        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(10, (int) $request->query('per_page', 20)));

        $query = User::query();

        if ($q !== '') {
            $like = '%'.preg_replace('/[%_!]/', '!$0', mb_strtolower($q)).'%';
            $query->where(function ($w) use ($like) {
                $w->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like]);
            });
        }

        $total = (clone $query)->count();

        $rows = $query
            ->orderBy('name')
            ->orderBy('id')
            ->forPage($page, $perPage)
            ->get(['id', 'name', 'email', 'pro_level_key', 'current_level_key', 'level_adjustment']);
        // Worked out live (starting level + closed skills + adjustment), as in Admin → Users
        $current = app(ProfessionalLevelService::class)->currentKeysFor($rows);
        $rows = $rows->map(fn (User $u) => [
            'user_id' => (int) $u->id,
            'name' => (string) $u->name,
            'email' => (string) $u->email,
            'pro_level_key' => $u->pro_level_key !== null ? (string) $u->pro_level_key : null,
            'current_level_key' => $current[$u->id] ?? ($u->current_level_key !== null ? (string) $u->current_level_key : null),
        ]);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => (int) $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    private function authorizeModerator(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->is_moderator || $user->isSuperAdmin()), 403);
    }
}
