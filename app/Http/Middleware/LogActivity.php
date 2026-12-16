<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes every change that went through (approve, return, delete…) to the activity
 * log: who did it and, under "Login as", which super admin really did. Reading pages
 * and the person's own "seen" marks are not logged.
 */
class LogActivity
{
    /** Controller@method => what happened. */
    private const ACTIONS = [
        'PdpSkillController@approveProgress' => 'Approved a progress entry',
        'PdpSkillController@commentProgress' => 'Returned a progress entry',
        'PdpSkillController@addProgress' => 'Added a progress entry',
        'PdpSkillController@updateProgressNote' => 'Edited a progress entry',
        'PdpSkillController@deleteProgress' => 'Deleted a progress entry',
        'PdpSkillController@updateCriterionDone' => 'Changed a criterion',
        'PdpSkillController@updateCriterionComment' => 'Commented on a criterion',
        'PdpSkillController@store' => 'Added a skill',
        'PdpSkillController@update' => 'Edited a skill',
        'PdpSkillController@destroy' => 'Deleted a skill',
        'PdpProgressFileController@store' => 'Attached a file',
        'PdpProgressFileController@destroy' => 'Removed a file',
        'PdpController@store' => 'Created a PDP',
        'PdpController@update' => 'Edited a PDP',
        'PdpController@destroy' => 'Deleted a PDP',
        'AdminDeletedPdpsController@restore' => 'Restored a deleted PDP',
        'PdpController@publish' => 'Published a PDP',
        'PdpController@close' => 'Closed a PDP',
        'PdpController@reopen' => 'Reopened a PDP',
        'PdpController@import' => 'Imported a PDP',
        'PdpController@transfer' => 'Shared a copy of a PDP',
        'PdpController@assignCurator' => 'Assigned a mentor',
        'PdpController@removeCurator' => 'Removed a mentor',
        'PdpController@assignTemplate' => 'Created a PDP from a template',
        'PdpController@assignTemplateToPdp' => 'Added skills from a template',
        'PdpController@createTemplate' => 'Created a template',
        'PdpController@updateTemplate' => 'Edited a template',
        'PdpController@deleteTemplate' => 'Deleted a template',
        'PdpController@syncTemplate' => 'Synced a template',
        'AdminUsersController@updateRoles' => 'Changed roles',
        'AdminCuratorsController@nudge' => 'Nudged a mentor',
        'UserProfessionalLevelController@setForUser' => 'Set a user’s level',
        'UserProfessionalLevelController@setSelf' => 'Chose the starting level',
        'AdminImpersonationController@start' => 'Logged in as another user',
        'AdminImpersonationController@stop' => 'Went back to own account',
        'ProfileController@update' => 'Renamed the profile',
        'ProfileController@destroy' => 'Deleted the account',
        'AuthenticatedSessionController@destroy' => 'Signed out',
    ];

    /** The person's own "seen" marks: no one needs them in the log. */
    private const SKIPPED = ['notifications/*', 'profile/tour-seen.json', 'email/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->is(...self::SKIPPED)) {
            return $next($request);
        }
        // Who it is before the request runs: Login as, Back and Sign out change it
        $user = $request->user();
        $admin = Impersonation::impersonator($request);

        $response = $next($request);

        // Refused (4xx/5xx), or sent back with validation errors (a 302 that did nothing)
        $failed = $response->getStatusCode() >= 400
            || ($request->hasSession() && in_array('errors', (array) $request->session()->get('_flash.new', []), true));
        if ($user && ! $failed) {
            try {
                $this->write($request, $response, $user, $admin);
            } catch (\Throwable $e) {
                // The log never breaks what the person did
                Log::warning('Activity log not written: '.$e->getMessage());
            }
        }

        return $response;
    }

    private function write(Request $request, Response $response, User $user, ?User $admin): void
    {
        $route = $request->route();
        $action = $route ? class_basename((string) $route->getActionName()) : '';
        $description = self::ACTIONS[$action] ?? ($request->method().' /'.$request->path());
        $params = $route?->parameters() ?? [];
        $parts = [];
        $meta = ['route' => $route?->uri(), 'method' => $request->method()];

        $pdp = $params['pdp'] ?? null;
        if ($action === 'PdpController@store' && $response instanceof JsonResponse) {
            $data = $response->getData(true);
            $pdp = isset($data['id']) ? Pdp::query()->find($data['id']) : null;
        }
        $entry = $params['entry'] ?? null;
        $file = $params['file'] ?? null;
        if ($file instanceof PdpProgressFile) {
            $parts[] = 'File “'.Str::limit((string) $file->name, 60).'”';
            $entry ??= $file->progress()->first();
        }
        $skill = $params['skill'] ?? ($entry instanceof PdpSkillCriterionProgress ? PdpSkill::query()->find($entry->pdp_skill_id) : null);
        if (! $pdp instanceof Pdp && $skill instanceof PdpSkill) {
            $pdp = Pdp::query()->find($skill->pdp_id);
        }

        if ($pdp instanceof Pdp) {
            $owner = User::query()->find($pdp->user_id);
            $parts[] = 'PDP “'.Str::limit((string) $pdp->title, 60).'”'.($owner ? " of {$owner->email}" : '');
            $meta['pdp_id'] = $pdp->id;
        }
        if ($skill instanceof PdpSkill) {
            $parts[] = 'skill “'.Str::limit((string) $skill->skill, 60).'”';
            $meta['skill_id'] = $skill->id;
        }
        if (isset($params['index'])) {
            $parts[] = 'criterion '.((int) $params['index'] + 1);
        }
        if ($entry instanceof PdpSkillCriterionProgress) {
            $parts[] = 'entry “'.Str::limit((string) $entry->note, 60).'”';
            $meta['entry_id'] = $entry->id;
        }
        if (($target = $params['user'] ?? null) instanceof User) {
            $parts[] = 'user '.$target->email;
            $meta['target_user_id'] = $target->id;
        }
        if (isset($params['key'])) {
            $parts[] = 'template '.Str::limit((string) $params['key'], 60);
        }
        // What changed, where it says more than the action itself
        if ($action === 'PdpSkillController@updateCriterionDone') {
            $description = $request->boolean('done') ? 'Marked a criterion done' : 'Marked a criterion not done';
        }
        if ($action === 'PdpController@update' && $request->filled('status')) {
            $parts[] = 'status → '.$request->string('status');
        }
        if ($action === 'PdpController@destroy' && $request->filled('reason')) {
            $parts[] = 'reason “'.(Pdp::DELETE_REASONS[(string) $request->string('reason')] ?? $request->string('reason')).'”'
                .($request->filled('comment') ? ': '.Str::limit((string) $request->string('comment'), 80) : '');
        }
        if ($action === 'PdpSkillController@commentProgress' && $request->filled('comment')) {
            $parts[] = 'reason “'.Str::limit((string) $request->string('comment'), 80).'”';
        }
        if ($action === 'AdminUsersController@updateRoles') {
            $parts[] = collect($request->only(['super_admin', 'is_moderator']))
                ->map(fn ($v, $k) => ($k === 'super_admin' ? 'admin' : 'moderator').' '.($v ? 'on' : 'off'))
                ->implode(', ');
        }

        ActivityLog::create([
            // Deleted their account just now: the email stays, the link can't
            'user_id' => User::query()->whereKey($user->id)->exists() ? $user->id : null,
            'user_email' => $user->email,
            'impersonator_id' => $admin?->id,
            'impersonator_email' => $admin?->email,
            'action' => Str::limit($action ?: 'other', 64, ''),
            'description' => Str::limit($description, 255, ''),
            'details' => Str::limit(implode(' · ', array_filter($parts)), 500, '…') ?: null,
            'meta' => $meta,
            'ip' => $request->ip(),
        ]);
    }
}
