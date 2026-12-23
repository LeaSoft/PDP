<?php

namespace App\Http\Controllers;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ProfessionalLevelService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserProfessionalLevelController extends Controller
{
    public function __construct(private ProfessionalLevelService $service) {}

    public function show(Request $request)
    {
        $user = $request->user();
        $data = $this->service->current($user);
        // Also return the levels list so the client can render ladder/labels
        $data['levels'] = $this->service->levels();

        return response()->json($data);
    }

    /**
     * Set initial professional level for the current user.
     * - Allowed for any authenticated user if not set yet.
     * - If already set, only moderators may override via this endpoint as well.
     */
    public function setSelf(Request $request)
    {
        $payload = $request->validate([
            'level_key' => ['required', 'string'],
        ]);

        $levels = $this->service->levels();
        $key = (string) $payload['level_key'];
        $exists = false;
        foreach ($levels as $lvl) {
            if (($lvl['key'] ?? null) === $key) {
                $exists = true;
                break;
            }
        }
        if (! $exists) {
            return response()->json(['message' => 'Unknown level key'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user();
        if ($user->pro_level_key && ! ($user->is_moderator)) {
            return response()->json(['message' => 'Initial level already set'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->changeStartLevel($user, $key, $levels);
        $user->save();

        $data = $this->service->current($user);
        $data['levels'] = $levels;

        return response()->json($data, Response::HTTP_OK);
    }

    /**
     * PUT /users/{user}/current-level.json — Moderator or Super Admin: set a person's
     * current level by hand (Admin panel → Users). The starting level stays; an
     * adjustment (in skills) puts them at the start of that level, and the skills
     * they close afterwards move them on from there.
     */
    public function setCurrentForUser(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor && ($actor->is_moderator || $actor->isSuperAdmin()), Response::HTTP_FORBIDDEN);

        $payload = $request->validate([
            'level_key' => ['required', 'string'],
        ]);
        $levels = $this->service->levels();
        $target = collect($levels)->firstWhere('key', (string) $payload['level_key']);
        if (! $target) {
            return response()->json(['message' => 'Unknown level key'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $previous = $this->service->current($user)['key'];
        // No starting level yet: the one set here is it (so they aren't asked to pick one)
        if (! $user->pro_level_key) {
            $user->pro_level_key = (string) $target['key'];
        }
        $base = $this->service->baseThresholdForUser($user, $levels) + $this->service->countClosedSkills($user);
        $user->forceFill(['level_adjustment' => (int) $target['threshold'] - $base])->save();

        AdminActionLog::create([
            'admin_user_id' => (int) $actor->id,
            'action' => 'update_user_current_level',
            'target_type' => 'user',
            'target_id' => (int) $user->id,
            'meta' => ['from' => $previous, 'to' => $target['key']],
        ]);
        if ($previous !== $target['key']) {
            app(NotificationService::class)->forPerson(
                (int) $user->id,
                $actor,
                'Your level changed',
                ($actor->name ?: 'A moderator')." set your professional level to {$target['title']}",
                '/dashboard',
            );
        }

        $data = $this->service->current($user);
        $data['levels'] = $levels;
        $data['user_id'] = $user->id;

        return response()->json($data, Response::HTTP_OK);
    }

    /**
     * Moderator or Super Admin: set/override professional level for a specific user.
     */
    public function setForUser(Request $request, User $user)
    {
        // Moderators and super admins can set level for any user
        $actor = $request->user();
        $canSetForAnyUser = $actor && ($actor->is_moderator || $actor->isSuperAdmin());
        abort_unless($canSetForAnyUser, Response::HTTP_FORBIDDEN);

        $payload = $request->validate([
            'level_key' => ['required', 'string'],
        ]);

        $levels = $this->service->levels();
        $key = (string) $payload['level_key'];
        $exists = false;
        foreach ($levels as $lvl) {
            if (($lvl['key'] ?? null) === $key) {
                $exists = true;
                break;
            }
        }
        if (! $exists) {
            return response()->json(['message' => 'Unknown level key'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $previous = $user->pro_level_key;
        $this->changeStartLevel($user, $key, $levels);
        $user->save();

        AdminActionLog::create([
            'admin_user_id' => (int) $actor->id,
            'action' => 'update_user_pro_level',
            'target_type' => 'user',
            'target_id' => (int) $user->id,
            'meta' => ['from' => $previous, 'to' => $key],
        ]);
        if ($previous !== $key) {
            $title = collect($levels)->firstWhere('key', $key)['title'] ?? $key;
            app(NotificationService::class)->forPerson(
                (int) $user->id,
                $actor,
                'Your level changed',
                ($actor->name ?: 'A moderator')." set your starting level to {$title}",
                '/dashboard',
            );
        }

        $data = $this->service->current($user);
        $data['levels'] = $levels;
        $data['user_id'] = $user->id;

        return response()->json($data, Response::HTTP_OK);
    }

    /**
     * A new starting level. A current level set by hand stays where it is (the
     * adjustment is rebased); otherwise the level follows the new start.
     */
    private function changeStartLevel(User $user, string $key, array $levels): void
    {
        $oldBase = $this->service->baseThresholdForUser($user, $levels);
        $user->pro_level_key = $key;
        if ((int) $user->level_adjustment !== 0) {
            $user->level_adjustment = (int) $user->level_adjustment + $oldBase - $this->service->baseThresholdForUser($user, $levels);
        }
    }
}
