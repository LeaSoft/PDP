<?php

namespace App\Http\Controllers;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\PdpTemplate;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PdpListStats;
use App\Services\PdpSkillService;
use App\Services\ProfessionalLevelService;
use App\Support\BlockedStatus;
use App\Support\CriterionLinks;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PdpController extends Controller
{
    public function index(Request $request, PdpListStats $stats)
    {
        // Your drafts (user_id is their creator until publishing) only on request:
        // the PDP list shows them; other screens (dashboard, tour, template assign) don't
        $pdps = Pdp::query()
            ->where('user_id', $request->user()->id)
            ->when(! $request->boolean('with_drafts'), fn ($q) => $q->published())
            ->with('closedBy:id,name')
            ->withCount('skills')
            ->orderByDesc('created_at')
            ->get();
        $this->attachDraftPeople($pdps->all());
        // The PDP List cards' counts (other screens need only the PDPs); drafts
        // have their own card. The owner is you: no level
        if ($request->boolean('with_stats')) {
            $stats->attach($pdps->reject(fn (Pdp $p) => $p->is_draft)->values(), ownerLevel: false);
        }

        return response()->json($pdps);
    }

    public function shared(Request $request, PdpListStats $stats)
    {
        $pdps = Pdp::query()
            ->whereHas('curators', fn ($q) => $q->where('users.id', $request->user()->id))
            ->with(['user:id,name,email', 'closedBy:id,name'])
            ->withCount('skills')
            ->orderByDesc('created_at')
            ->get();

        // Progress entries waiting for your approval: how many per PDP and the first
        // one (oldest), so the list can mark the PDP and open that entry
        // (closed PDPs are read-only, so nothing there can be approved)
        $open = $pdps->reject(fn (Pdp $p) => $p->isFinalized())->pluck('id');
        $pending = DB::table('pdp_skill_criterion_progress as e')
            ->join('pdp_skills as s', 's.id', '=', 'e.pdp_skill_id')
            ->whereIn('s.pdp_id', $open)
            ->where('e.status', 'pending')
            ->orderBy('e.created_at')
            ->orderBy('e.id')
            ->get(['s.pdp_id', 'e.pdp_skill_id', 'e.criterion_index', 's.criteria']);
        $byPdp = [];
        $criteriaCount = [];
        foreach ($pending as $row) {
            // Entries of a criterion that was removed from the skill are skipped
            $criteriaCount[$row->pdp_skill_id] ??= count(app(PdpSkillService::class)->parseCriteriaItems((string) $row->criteria));
            if ((int) $row->criterion_index >= $criteriaCount[$row->pdp_skill_id]) {
                continue;
            }
            $id = (int) $row->pdp_id;
            $byPdp[$id] ??= ['count' => 0, 'first' => ['skill_id' => (int) $row->pdp_skill_id, 'criterion_index' => (int) $row->criterion_index]];
            $byPdp[$id]['count']++;
        }
        foreach ($pdps as $p) {
            $p->setAttribute('pending_count', $byPdp[$p->id]['count'] ?? 0);
            $p->setAttribute('first_pending', $byPdp[$p->id]['first'] ?? null);
        }
        if ($request->boolean('with_stats')) {
            $stats->attach($pdps);
        }

        return response()->json($pdps);
    }

    public function overview(Request $request)
    {
        $uid = $request->user()->id;

        $pdps = Pdp::query()
            ->where(function ($q) use ($uid) {
                $q->where('user_id', $uid)
                    ->orWhereExists(function ($sq) use ($uid) {
                        $sq->selectRaw('1')
                            ->from('pdp_curators')
                            ->whereColumn('pdp_curators.pdp_id', 'pdps.id')
                            ->where('pdp_curators.user_id', $uid);
                    });
            })
            ->published()
            ->with(['user:id,name,email'])
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get();

        $out = [];
        foreach ($pdps as $pdp) {
            $skills = $pdp->skills()->get(['id', 'criteria']);
            $total = 0;
            $doneAwareAny = false;
            $closed = 0;

            foreach ($skills as $s) {
                $items = $this->parseCriteriaItemsForOverview((string) ($s->criteria ?? ''));
                $total += count($items);

                $skillDoneAware = false;
                $skillDoneCount = 0;
                foreach ($items as $it) {
                    if (array_key_exists('done', $it)) {
                        $doneAwareAny = true;
                        $skillDoneAware = true;
                        if (! empty($it['done'])) {
                            $skillDoneCount++;
                        }
                    }
                }

                if ($skillDoneAware) {
                    $closed += $skillDoneCount;
                } else {
                    $skillApproved = (int) PdpSkillCriterionProgress::query()
                        ->where('pdp_skill_id', $s->id)
                        ->where('approved', true)
                        ->distinct()
                        ->get(['criterion_index'])
                        ->count();
                    $closed += $skillApproved;
                }
            }

            $out[] = [
                'id' => (int) $pdp->id,
                'title' => (string) $pdp->title,
                'role' => $pdp->user_id === $uid ? 'owner' : 'curator',
                'status' => (string) $pdp->status,
                'eta' => $pdp->eta,
                'totalCriteria' => (int) $total,
                'closed' => (int) $closed,
                'remaining' => max(0, (int) $total - (int) $closed),
                'updated_at' => (string) $pdp->updated_at,
                'owner' => [
                    'id' => (int) ($pdp->user->id ?? 0),
                    'name' => $pdp->user->name ?? null,
                    'email' => $pdp->user->email ?? null,
                ],
            ];
        }

        return response()->json($out);
    }

    private function parseCriteriaItemsForOverview(string $raw): array
    {
        $items = [];
        try {
            $parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($parsed)) {
                foreach ($parsed as $it) {
                    if (is_string($it)) {
                        $items[] = ['text' => trim($it), 'done' => false];
                    } elseif (is_array($it)) {
                        $text = isset($it['text']) ? trim((string) $it['text']) : '';
                        if ($text !== '') {
                            $comment = isset($it['comment']) && trim((string) $it['comment']) !== '' ? (string) $it['comment'] : null;
                            $done = isset($it['done']) ? (bool) $it['done'] : false;
                            $row = ['text' => $text, 'comment' => $comment, 'done' => $done];
                            $items[] = $row;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }
        if (empty($items)) {
            $parts = array_filter(array_map('trim', preg_split('/[\n,;]+/', $raw) ?: []));
            foreach ($parts as $t) {
                $items[] = ['text' => $t, 'done' => false];
            }
        }

        return $items;
    }

    private function normalizeCriteriaForTransfer(string $raw): ?string
    {
        $items = [];
        try {
            $parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($parsed)) {
                foreach ($parsed as $it) {
                    if (is_string($it)) {
                        $text = trim($it);
                        if ($text !== '') {
                            $items[] = ['text' => $text, 'done' => false];
                        }
                    } elseif (is_array($it)) {
                        $text = isset($it['text']) ? trim((string) $it['text']) : '';
                        if ($text !== '') {
                            $items[] = CriterionLinks::attach(['text' => $text, 'comment' => null, 'done' => false], $it['links'] ?? null);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }
        if (empty($items)) {
            $parts = array_filter(array_map('trim', preg_split('/[\n,;]+/', $raw) ?: []));
            foreach ($parts as $t) {
                if ($t !== '') {
                    $items[] = ['text' => $t, 'done' => false];
                }
            }
        }
        if (empty($items)) {
            return null;
        }

        return json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function assignCurator(Request $request, Pdp $pdp)
    {
        // Only owner can add curators; a closed PDP keeps its mentors until reopened
        abort_unless($pdp->user_id === $request->user()->id, Response::HTTP_FORBIDDEN);
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed; reopen it to make changes');
        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        $user = User::where('email', $data['email'])->firstOrFail();

        // Draft: mentors are only remembered; they become curators on publishing
        if ($pdp->is_draft) {
            // Read-modify-write of the JSON list under a row lock: parallel calls don't lose each other
            DB::transaction(function () use ($pdp, $user) {
                $locked = Pdp::query()->lockForUpdate()->findOrFail($pdp->id);
                $ids = $this->cleanMentorIds(array_merge($locked->draft_mentor_ids ?? [], [$user->id]), $locked->draft_owner_id ? (int) $locked->draft_owner_id : null);
                $locked->update(['draft_mentor_ids' => $ids]);
            });

            return response()->json(['status' => 'ok', 'curator' => $user->only(['id', 'name', 'email'])]);
        }

        // Do not allow duplicate or assigning the owner redundantly
        if ($user->id !== $pdp->user_id) {
            $added = DB::transaction(function () use ($pdp, $user) {
                $pdp->lockOpen();

                return $pdp->curators()->syncWithoutDetaching([$user->id])['attached'];
            });
            // Only someone who wasn't a mentor yet is told
            app(NotificationService::class)->addedAsMentor($pdp, $added, (int) $request->user()->id);
        }

        return response()->json(['status' => 'ok', 'curator' => $user->only(['id', 'name', 'email'])]);
    }

    public function curators(Request $request, Pdp $pdp)
    {
        // The owner and the PDP's mentors see who mentors it (only the owner changes it)
        $me = (int) $request->user()->id;
        abort_unless(
            (int) $pdp->user_id === $me || (! $pdp->is_draft && $pdp->curators()->where('users.id', $me)->exists()),
            Response::HTTP_FORBIDDEN,
        );
        if ($pdp->is_draft) {
            return response()->json($this->withDraftPeople($pdp)->getAttribute('draft_mentors'));
        }
        $list = $pdp->curators()->select('users.id', 'users.name', 'users.email')->orderBy('users.name')->get();

        return response()->json($list);
    }

    // Quick users search by name or email for dropdown suggestions
    /**
     * Quick users search by name or email for the people pickers.
     * Each user comes with `level` (title of their current professional level).
     * include_me=1 puts the current user first (you can be a mentor of a PDP you
     * create for someone else); otherwise they are left out (sharing, assigning to yourself).
     * limit: 1–100 (default 10); the pickers ask for the whole team.
     */
    public function usersSearch(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $limit = (int) $request->query('limit', 10);
        $limit = max(1, min($limit, 100));
        $me = $request->user();
        $includeMe = $request->boolean('include_me');

        $query = User::query()
            ->select('id', 'name', 'email', 'pro_level_key', 'level_adjustment')
            ->when(! $includeMe, fn ($w) => $w->whereKeyNot($me->id))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$me->id])
            ->orderBy('name');
        if ($q !== '') {
            // Escape LIKE wildcards and the escape character itself; ESCAPE works on MySQL and SQLite
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $query->where(function ($w) use ($like) {
                $w->whereRaw("email LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("name LIKE ? ESCAPE '!'", [$like]);
            });
        }
        // Optionally restrict to company domain (uncomment if needed)
        // $query->where('email', 'like', '%@leasoft.org');

        $found = $query->limit($limit)->get();
        // Worked out live (starting level + closed skills), as on the profile
        $titles = app(ProfessionalLevelService::class)->currentTitlesFor($found);
        $users = $found->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'level' => $titles[$u->id] ?? null,
        ]);

        return response()->json($users->values());
    }

    public function show(Request $request, Pdp $pdp)
    {
        $this->authorizeAccess($request, $pdp);
        $pdp->load('skills');

        return response()->json($pdp);
    }

    public function store(Request $request)
    {
        $me = (int) $request->user()->id;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.Pdp::DESCRIPTION_MAX],
            'priority' => ['required', 'in:Low,Medium,High'],
            'eta' => ['nullable', 'string', 'max:255'],
            // A new PDP is open; it is closed later with "Close PDP"
            'status' => ['required', 'in:Planned,In Progress,Blocked'],
            'blocked_reason' => ['nullable', 'string', 'max:500', 'required_if:status,Blocked'],
            'template_keys' => ['nullable', 'array'],
            'template_keys.*' => ['string', 'starts_with:db-'],
            // Skills picked per template: { "db-1": ["skill-key", ...] }; a template without an entry adds all its skills
            'template_skills' => ['nullable', 'array'],
            'template_skills.*' => ['array'],
            'template_skills.*.*' => ['string'],
            // Create page: a draft (only you see it) or a published PDP for "owner_id" with mentors
            'draft' => ['sometimes', 'boolean'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'mentor_ids' => ['nullable', 'array'],
            'mentor_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ], [
            'blocked_reason.required_if' => 'Describe why it is blocked',
        ]);

        $isDraft = (bool) ($data['draft'] ?? false);
        // The old Create PDP modal sends neither owner_id nor draft: a PDP for yourself
        $peopleGiven = array_key_exists('owner_id', $data) || array_key_exists('mentor_ids', $data);
        $ownerId = array_key_exists('owner_id', $data) ? ($data['owner_id'] !== null ? (int) $data['owner_id'] : null) : ($isDraft ? null : $me);
        $mentorIds = $this->cleanMentorIds($data['mentor_ids'] ?? [], $ownerId);

        if (! $isDraft && $peopleGiven) {
            $this->assertPublishable($ownerId, $mentorIds, $me);
        }

        [$templateIds, $templatesById, $error] = $this->resolveTemplates($data['template_keys'] ?? []);
        if ($error) {
            return $error;
        }

        $pdp = DB::transaction(function () use ($data, $isDraft, $ownerId, $mentorIds, $me, $templateIds, $templatesById) {
            $pdp = Pdp::create([
                // A draft belongs to its creator until it is published
                'user_id' => $isDraft ? $me : $ownerId,
                'creator_id' => $me,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'],
                'eta' => $data['eta'] ?? null,
                'status' => $data['status'],
                'blocked_reason' => $data['status'] === 'Blocked' ? trim((string) ($data['blocked_reason'] ?? '')) : null,
                'is_draft' => $isDraft,
                'draft_owner_id' => $isDraft ? $ownerId : null,
                'draft_mentor_ids' => $isDraft ? $mentorIds : null,
            ]);

            if (! $isDraft && $mentorIds) {
                $pdp->curators()->syncWithoutDetaching($mentorIds);
            }

            $this->addTemplateSkills($pdp, $templateIds, $templatesById, $data['template_skills'] ?? null);

            return $pdp;
        });

        if (! $isDraft) {
            $this->notifyCreatedFor($pdp, $me);
            app(NotificationService::class)->addedAsMentor($pdp, $mentorIds, $me);
        }

        return response()->json($this->withDraftPeople($pdp->fresh()->loadCount('skills')), Response::HTTP_CREATED);
    }

    /** Publish a draft: "PDP for" becomes the owner and the chosen mentors become curators. */
    public function publish(Request $request, Pdp $pdp)
    {
        $me = (int) $request->user()->id;
        abort_unless($pdp->is_draft && (int) $pdp->user_id === $me, Response::HTTP_FORBIDDEN);

        if ($pdp->status === 'Blocked' && trim((string) $pdp->blocked_reason) === '') {
            throw ValidationException::withMessages(['blocked_reason' => 'Describe why it is blocked']);
        }
        $ownerId = $pdp->draft_owner_id ? (int) $pdp->draft_owner_id : null;
        // Mentors deleted since the draft was saved are dropped (draft_mentor_ids has no foreign key)
        $mentorIds = $this->existingUserIds($this->cleanMentorIds($pdp->draft_mentor_ids ?? [], $ownerId));
        $this->assertPublishable($ownerId, $mentorIds, $me);

        DB::transaction(function () use ($pdp, $ownerId, $mentorIds) {
            $pdp->update([
                'user_id' => $ownerId,
                'is_draft' => false,
                // A draft saved as Done before "Close PDP" existed starts open
                ...($pdp->status === 'Done' ? ['status' => 'In Progress'] : []),
                'draft_owner_id' => null,
                'draft_mentor_ids' => null,
            ]);
            $pdp->curators()->sync($mentorIds);
        });

        $this->notifyCreatedFor($pdp, $me);
        app(NotificationService::class)->addedAsMentor($pdp->fresh(), $mentorIds, $me);

        return response()->json($pdp->fresh()->loadCount('skills'));
    }

    /** Only the ids of users that still exist, in the same order. */
    private function existingUserIds(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $found = User::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter($ids, fn (int $id) => in_array($id, $found, true)));
    }

    /** Mentor ids without duplicates and without the owner (an owner is not their own mentor). */
    private function cleanMentorIds(array $ids, ?int $ownerId): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0 && $id !== $ownerId && ! in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /** Publishing needs "PDP for", at least one mentor, and the creator must keep access. */
    private function assertPublishable(?int $ownerId, array $mentorIds, int $me): void
    {
        $errors = [];
        if (! $ownerId) {
            $errors['owner_id'] = 'Choose who the PDP is for';
        }
        if (! $mentorIds) {
            $errors['mentor_ids'] = 'Add at least one mentor';
        } elseif ($ownerId && $ownerId !== $me && ! in_array($me, $mentorIds, true)) {
            $errors['mentor_ids'] = 'Add yourself as a mentor or choose yourself in “PDP for”';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Published templates by "db-<id>" keys; a 422 response when one is not available. */
    private function resolveTemplates(array $templateKeys): array
    {
        $templateIds = [];
        foreach ($templateKeys as $templateKey) {
            $id = (int) Str::after((string) $templateKey, 'db-');
            if ($id > 0) {
                $templateIds[] = $id;
            }
        }
        $templateIds = array_values(array_unique($templateIds));
        if (! $templateIds) {
            return [[], [], null];
        }

        $templates = PdpTemplate::query()
            ->whereIn('id', $templateIds)
            ->where('published', true)
            ->get()
            ->keyBy('id');

        if ($templates->count() !== count($templateIds)) {
            return [[], [], response()->json([
                'message' => 'One or more selected templates are not available.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY)];
        }

        return [$templateIds, $templates->all(), null];
    }

    /**
     * Copies template skills into the PDP. A skill in several templates is added once.
     * $picked: template key => skill keys to add; a template missing there adds all its skills.
     */
    private function addTemplateSkills(Pdp $pdp, array $templateIds, array $templatesById, ?array $picked): void
    {
        $maxOrder = PdpSkill::query()->where('pdp_id', $pdp->id)->max('order_column');
        $order = $maxOrder === null ? 0 : (int) $maxOrder + 1;
        $existingTemplateSkillKeys = [];

        foreach ($templateIds as $templateId) {
            $template = $templatesById[$templateId] ?? null;
            if (! $template instanceof PdpTemplate) {
                continue;
            }
            $wanted = is_array($picked) && array_key_exists('db-'.$templateId, $picked)
                ? array_map('strval', (array) $picked['db-'.$templateId])
                : null;

            $templateData = (array) ($template->data ?? []);
            $templateSkills = (array) ($templateData['skills'] ?? []);

            foreach ($templateSkills as $idx => $skillData) {
                $templateSkillKey = (string) ($skillData['key'] ?? ('idx-'.$idx));
                if ($wanted !== null && ! in_array($templateSkillKey, $wanted, true)) {
                    continue;
                }
                if (isset($existingTemplateSkillKeys[$templateSkillKey])) {
                    continue;
                }
                $existingTemplateSkillKeys[$templateSkillKey] = true;

                PdpSkill::create([
                    'pdp_id' => $pdp->id,
                    'skill' => (string) ($skillData['skill'] ?? ''),
                    'description' => $skillData['description'] ?? null,
                    'why' => $skillData['why'] ?? null,
                    'criteria' => $skillData['criteria'] ?? null,
                    'priority' => (string) ($skillData['priority'] ?? 'Medium'),
                    'eta' => $skillData['eta'] ?? null,
                    ...BlockedStatus::normalize($skillData['status'] ?? null),
                    'order_column' => $order,
                    'template_skill_key' => $templateSkillKey,
                    'is_manual_override' => false,
                ]);

                $order++;
            }
        }
    }

    /** Tells the owner when someone else created (published) a PDP for them. */
    private function notifyCreatedFor(Pdp $pdp, int $creatorId): void
    {
        if ((int) $pdp->user_id === $creatorId) {
            return;
        }
        $creator = User::query()->find($creatorId);
        app(NotificationService::class)->send(
            (int) $pdp->user_id,
            'New PDP for you',
            ($creator?->name ?: 'A mentor')." created the PDP “{$pdp->title}” for you.",
            'info',
            "/pdps/{$pdp->id}"
        );
    }

    /** Adds "PDP for" and mentors chosen in a draft (names for the list and the draft banner). */
    private function withDraftPeople(Pdp $pdp): Pdp
    {
        $this->attachDraftPeople([$pdp]);

        return $pdp;
    }

    /**
     * Sets draft_owner / draft_mentors on the drafts among $pdps, loading all the
     * users in one query.
     *
     * @param  Pdp[]  $pdps
     */
    private function attachDraftPeople(array $pdps): void
    {
        $drafts = array_filter($pdps, fn (Pdp $p) => $p->is_draft);
        if (! $drafts) {
            return;
        }
        $ids = [];
        foreach ($drafts as $p) {
            if ($p->draft_owner_id) {
                $ids[] = (int) $p->draft_owner_id;
            }
            foreach ($p->draft_mentor_ids ?? [] as $id) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $users = $ids ? User::query()->whereIn('id', $ids)->get(['id', 'name', 'email'])->keyBy('id') : collect();
        foreach ($drafts as $p) {
            $p->setAttribute('draft_owner', $p->draft_owner_id ? $users->get((int) $p->draft_owner_id)?->only(['id', 'name', 'email']) : null);
            $p->setAttribute('draft_mentors', collect($p->draft_mentor_ids ?? [])
                ->map(fn ($id) => $users->get((int) $id)?->only(['id', 'name', 'email']))
                ->filter()->values()->all());
        }
    }

    /**
     * POST /pdps/{pdp}/close.json — "Close PDP" (owner or a mentor): status Done,
     * read-only, with who, when and an optional summary.
     */
    public function close(Request $request, Pdp $pdp)
    {
        $this->authorizeAccess($request, $pdp);
        abort_if($pdp->is_draft, Response::HTTP_UNPROCESSABLE_ENTITY, 'A draft is not closed; publish it first');
        $data = $request->validate([
            'summary' => ['nullable', 'string', 'max:'.Pdp::CLOSE_SUMMARY_MAX],
        ], ['summary.max' => 'Up to '.Pdp::CLOSE_SUMMARY_MAX.' characters']);
        $summary = trim((string) ($data['summary'] ?? ''));

        // Read again under a lock: two people closing at once close it once
        $pdp = DB::transaction(function () use ($pdp, $request, $summary) {
            $fresh = Pdp::query()->lockForUpdate()->findOrFail($pdp->id);
            abort_if($fresh->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is already closed');
            $fresh->update([
                'status' => 'Done',
                'blocked_reason' => null,
                'closed_at' => now(),
                'closed_by_id' => $request->user()->id,
                'close_summary' => $summary !== '' ? $summary : null,
            ]);

            return $fresh;
        });
        app(NotificationService::class)->pdpChanged(
            $pdp,
            (int) $request->user()->id,
            'PDP closed',
            ($request->user()->name ?: 'Someone')." closed the PDP “{$pdp->title}”",
            "/pdps/{$pdp->id}",
        );

        return response()->json($pdp->load('closedBy:id,name'));
    }

    /** POST /pdps/{pdp}/reopen.json — back to In Progress (owner or a mentor). */
    public function reopen(Request $request, Pdp $pdp)
    {
        $this->authorizeAccess($request, $pdp);
        $pdp = DB::transaction(function () use ($pdp) {
            $fresh = Pdp::query()->lockForUpdate()->findOrFail($pdp->id);
            abort_unless($fresh->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is not closed');
            $fresh->update(['status' => 'In Progress', 'closed_at' => null, 'closed_by_id' => null, 'close_summary' => null]);

            return $fresh;
        });
        app(NotificationService::class)->pdpChanged(
            $pdp,
            (int) $request->user()->id,
            'PDP reopened',
            ($request->user()->name ?: 'Someone')." reopened the PDP “{$pdp->title}”",
            "/pdps/{$pdp->id}",
        );

        return response()->json($pdp);
    }

    public function update(Request $request, Pdp $pdp)
    {
        $this->authorizeAccess($request, $pdp);
        // A closed PDP is read-only; "Close PDP" and "Reopen" change its status.
        // (A draft saved as Done before closing existed stays editable.)
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed; reopen it to make changes');
        if ($request->input('status') === 'Done' && $pdp->status !== 'Done') {
            throw ValidationException::withMessages(['status' => 'Use “Close PDP” to close it']);
        }
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            // A longer description saved before the limit stays as it is until it is edited
            'description' => ['nullable', 'string', 'max:20000', function (string $attribute, mixed $value, \Closure $fail) use ($pdp) {
                // Compared trimmed: the request is trimmed (TrimStrings), the stored text may not be
                if (is_string($value) && mb_strlen($value) > Pdp::DESCRIPTION_MAX && trim($value) !== trim((string) $pdp->description)) {
                    $fail('The description must not be greater than '.Pdp::DESCRIPTION_MAX.' characters.');
                }
            }],
            'priority' => ['sometimes', 'required', 'in:Low,Medium,High'],
            'eta' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', 'in:Planned,In Progress,Done,Blocked'],
            'blocked_reason' => ['nullable', 'string', 'max:500'],
            // Draft only: "PDP for" and mentors chosen so far
            'owner_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'mentor_ids' => ['sometimes', 'array'],
            'mentor_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        // Blocked needs a reason when it becomes Blocked, and a given reason can't be
        // removed; a PDP blocked before reasons existed stays editable. Other statuses drop it.
        $status = $data['status'] ?? $pdp->status;
        $reason = array_key_exists('blocked_reason', $data) ? trim((string) $data['blocked_reason']) : (string) $pdp->blocked_reason;
        $hadReason = trim((string) $pdp->blocked_reason) !== '';
        if ($status === 'Blocked' && $reason === '' && ($pdp->status !== 'Blocked' || $hadReason)) {
            throw ValidationException::withMessages(['blocked_reason' => 'Describe why it is blocked']);
        }
        $data['blocked_reason'] = $status === 'Blocked' ? $reason : null;

        $people = array_intersect_key($data, array_flip(['owner_id', 'mentor_ids']));
        unset($data['owner_id'], $data['mentor_ids']);
        if ($people) {
            abort_unless($pdp->is_draft && (int) $pdp->user_id === (int) $request->user()->id, Response::HTTP_FORBIDDEN);
            $ownerId = array_key_exists('owner_id', $people)
                ? ($people['owner_id'] !== null ? (int) $people['owner_id'] : null)
                : ($pdp->draft_owner_id ? (int) $pdp->draft_owner_id : null);
            $data['draft_owner_id'] = $ownerId;
            $data['draft_mentor_ids'] = $this->cleanMentorIds($people['mentor_ids'] ?? ($pdp->draft_mentor_ids ?? []), $ownerId);
        }

        // Read again under a lock: an edit can't land after a close and undo it
        $pdp = DB::transaction(function () use ($pdp, $data) {
            $fresh = $pdp->lockOpen();
            $fresh->update($data);

            return $fresh;
        });

        return response()->json($this->withDraftPeople($pdp));
    }

    public function destroy(Request $request, Pdp $pdp)
    {
        // Read again under a lock: a draft published meanwhile (new owner, no longer a
        // draft) is not taken for a draft and erased
        $deleted = DB::transaction(function () use ($pdp, $request) {
            $fresh = Pdp::query()->lockForUpdate()->findOrFail($pdp->id);
            // Only owner can delete the PDP (curators may still edit it)
            abort_unless($fresh->user_id === $request->user()->id, Response::HTTP_FORBIDDEN);
            // A draft is only its creator's: it goes for good, no reason asked
            if ($fresh->is_draft) {
                $fresh->forceDelete();

                return null;
            }
            $data = $request->validate([
                'reason' => ['required', 'string', 'in:'.implode(',', array_keys(Pdp::DELETE_REASONS))],
                'comment' => ['nullable', 'string', 'max:'.Pdp::DELETE_COMMENT_MAX],
            ], [
                'reason.required' => 'Choose the reason',
                'reason.in' => 'Choose the reason',
                'comment.max' => 'Up to '.Pdp::DELETE_COMMENT_MAX.' characters',
            ]);
            $comment = trim((string) ($data['comment'] ?? ''));
            if ($data['reason'] === 'other' && $comment === '') {
                throw ValidationException::withMessages(['comment' => 'Describe the reason']);
            }
            // Hidden, not erased: skills, entries and files stay for a restore
            $fresh->forceFill([
                'deleted_by_id' => $request->user()->id,
                'delete_reason' => $data['reason'],
                'delete_comment' => $comment !== '' ? $comment : null,
            ])->save();
            $fresh->delete();

            return $fresh;
        });
        // Its mentors lose it from their lists: they are told why (a draft was only its creator's)
        if ($deleted) {
            app(NotificationService::class)->pdpChanged(
                $deleted,
                (int) $request->user()->id,
                'PDP deleted',
                ($request->user()->name ?: 'The owner')." deleted the PDP “{$deleted->title}”: ".(Pdp::DELETE_REASONS[$deleted->delete_reason] ?? 'Other'),
                null,
            );
        }

        return response()->noContent();
    }

    protected function authorizeAccess(Request $request, Pdp $pdp): void
    {
        if ($pdp->user_id === $request->user()->id) {
            return;
        }
        abort_unless($pdp->curators()->where('user_id', $request->user()->id)->exists(), Response::HTTP_FORBIDDEN);
    }

    public function removeCurator(Request $request, Pdp $pdp, User $user)
    {
        // Only owner can detach curators; a closed PDP keeps its mentors until reopened
        abort_unless($pdp->user_id === $request->user()->id, Response::HTTP_FORBIDDEN);
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed; reopen it to make changes');
        if ($pdp->is_draft) {
            DB::transaction(function () use ($pdp, $user) {
                $locked = Pdp::query()->lockForUpdate()->findOrFail($pdp->id);
                $locked->update(['draft_mentor_ids' => array_values(array_filter(
                    array_map('intval', $locked->draft_mentor_ids ?? []),
                    fn (int $id) => $id !== (int) $user->id
                ))]);
            });

            return response()->noContent();
        }
        // Prevent removing the owner even if somehow present
        if ($user->id === $pdp->user_id) {
            return response()->json(['message' => 'Cannot remove the owner from mentors'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $removed = DB::transaction(function () use ($pdp, $user) {
            $pdp->lockOpen();

            return $pdp->curators()->detach($user->id);
        });
        if ($removed) {
            app(NotificationService::class)->removedAsMentor($pdp, (int) $user->id, $request->user());
        }

        return response()->noContent();
    }

    // Export PDP (template without progress) for sharing
    public function export(Request $request, Pdp $pdp)
    {
        $this->authorizeAccess($request, $pdp);
        $skills = $pdp->skills()->orderBy('order_column')->orderBy('id')->get();
        $outSkills = [];
        foreach ($skills as $s) {
            $outSkills[] = [
                'skill' => $s->skill,
                'description' => $s->description,
                'why' => $s->why,
                'criteria' => $s->criteria,
                'priority' => $s->priority,
                'eta' => null, // template: no timeline/progress
                'status' => 'Planned', // template: reset status
                'order_column' => $s->order_column,
            ];
        }

        return response()->json([
            'version' => 1,
            'pdp' => [
                'title' => $pdp->title,
                'description' => $pdp->description,
                'priority' => $pdp->priority,
                'eta' => null, // template: no timeline/progress
                'status' => 'Planned', // template: reset status
            ],
            'skills' => $outSkills,
        ]);
    }

    // Import PDP (creates a copy for current user) from exported JSON
    public function import(Request $request)
    {
        $data = $request->validate([
            'version' => ['nullable', 'integer'],
            'pdp' => ['required', 'array'],
            'pdp.title' => ['required', 'string', 'max:255'],
            'pdp.description' => ['nullable', 'string', 'max:'.Pdp::DESCRIPTION_MAX],
            'pdp.priority' => ['required', 'in:Low,Medium,High'],
            'pdp.eta' => ['nullable', 'string', 'max:255'],
            'pdp.status' => ['required', 'in:Planned,In Progress,Done,Blocked'],
            'pdp.blocked_reason' => ['nullable', 'string', 'max:500'],
            'skills' => ['nullable', 'array', 'max:100'],
            'skills.*.skill' => ['required', 'string', 'max:255'],
            'skills.*.description' => ['nullable', 'string', 'max:20000'],
            'skills.*.why' => ['nullable', 'string', 'max:20000'],
            'skills.*.criteria' => ['nullable', 'string', 'max:20000'],
            'skills.*.priority' => ['required', 'in:Low,Medium,High'],
            'skills.*.eta' => ['nullable', 'string', 'max:255'],
            'skills.*.status' => ['required', 'in:Planned,In Progress,Done,Blocked'],
            'skills.*.blocked_reason' => ['nullable', 'string', 'max:500'],
            'skills.*.order_column' => ['nullable', 'integer', 'min:0'],
        ]);

        $pdpPayload = $data['pdp'];
        $new = Pdp::create([
            'user_id' => $request->user()->id,
            'title' => $pdpPayload['title'],
            'description' => $pdpPayload['description'] ?? null,
            'priority' => $pdpPayload['priority'],
            'eta' => $pdpPayload['eta'] ?? null,
            // Blocked only with its reason; an exported closed PDP comes back open
            // (it is closed with "Close PDP", which records who and when)
            ...BlockedStatus::normalize(
                $pdpPayload['status'] === 'Done' ? 'In Progress' : $pdpPayload['status'],
                $pdpPayload['blocked_reason'] ?? null,
            ),
        ]);

        $skills = $data['skills'] ?? [];
        $order = 0;
        foreach ($skills as $s) {
            PdpSkill::create([
                'pdp_id' => $new->id,
                'skill' => $s['skill'],
                'description' => $s['description'] ?? null,
                'why' => $s['why'] ?? null,
                'criteria' => $s['criteria'] ?? null,
                'priority' => $s['priority'],
                'eta' => $s['eta'] ?? null,
                ...BlockedStatus::normalize($s['status'], $s['blocked_reason'] ?? null),
                'order_column' => $s['order_column'] ?? $order,
            ]);
            $order++;
        }

        return response()->json($new->fresh()->loadCount('skills'), Response::HTTP_CREATED);
    }

    // Transfer PDP to another user (no progress and no done checkmarks)
    public function transfer(Request $request, Pdp $pdp)
    {
        // Only owner can share a copy; a draft is not shared before it is published
        abort_unless($pdp->user_id === $request->user()->id && ! $pdp->is_draft, Response::HTTP_FORBIDDEN);
        $payload = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetUserId = (int) $payload['user_id'];
        // If attempting to transfer to the same owner, just deny to avoid duplicates
        if ($targetUserId === (int) $pdp->user_id) {
            return response()->json(['message' => 'Cannot transfer to the same owner'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // The copy, its skills and the recipient's notification are saved together:
        // a failed step leaves nothing behind, so a retry can't make a second copy
        $sharer = $request->user();
        $new = DB::transaction(function () use ($pdp, $targetUserId, $sharer) {
            // Create new PDP under target user with reset timeline/status
            $new = Pdp::create([
                'user_id' => $targetUserId,
                'title' => (string) $pdp->title,
                'description' => $pdp->description,
                'priority' => (string) $pdp->priority,
                'eta' => null,
                'status' => 'Planned',
            ]);

            // Copy skills with reset eta/status and criteria checkmarks removed
            $skills = $pdp->skills()->orderBy('order_column')->orderBy('id')->get();
            foreach ($skills as $index => $s) {
                PdpSkill::create([
                    'pdp_id' => $new->id,
                    'skill' => (string) $s->skill,
                    'description' => $s->description,
                    'why' => $s->why,
                    'criteria' => $this->normalizeCriteriaForTransfer((string) ($s->criteria ?? '')),
                    'priority' => (string) $s->priority,
                    'eta' => null,
                    'status' => 'Planned',
                    'order_column' => $s->order_column ?? $index,
                ]);
            }

            // The recipient learns about the copy (it lands in their My PDPs)
            app(NotificationService::class)->send(
                $targetUserId,
                'A PDP was shared with you',
                ($sharer->name ?: 'Someone')." shared a copy of the PDP “{$new->title}” with you. It is in your My PDPs.",
                'info',
                "/pdps/{$new->id}"
            );

            return $new;
        });

        return response()->json($new->fresh()->loadCount('skills'), Response::HTTP_CREATED);
    }

    // List PDP templates (DB-backed only). No completion indicators.
    public function templates(Request $request)
    {
        $list = [];
        $db = PdpTemplate::query()->where('published', true)->orderByDesc('created_at')->get();
        foreach ($db as $tpl) {
            $list[] = $this->templateView($tpl);
        }

        return response()->json($list);
    }

    /** GET /pdps/templates/db-{id}: a published template's page, read-only */
    public function showTemplate(string $key)
    {
        $tpl = PdpTemplate::query()
            ->where('published', true)
            ->find((int) Str::after($key, 'db-'));
        abort_unless($tpl, Response::HTTP_NOT_FOUND);

        return Inertia::render('pdps/Template', ['template' => $this->templateView($tpl)]);
    }

    /** GET /pdps/templates/new — Create Skill Template (moderators) */
    public function createTemplatePage(Request $request)
    {
        abort_unless($request->user()?->is_moderator, Response::HTTP_FORBIDDEN);

        return Inertia::render('pdps/TemplateEditor', ['template' => null]);
    }

    /** GET /pdps/templates/db-{id}/edit — Edit Skill Template (moderators) */
    public function editTemplatePage(Request $request, string $key)
    {
        abort_unless($request->user()?->is_moderator, Response::HTTP_FORBIDDEN);
        $tpl = PdpTemplate::query()->find((int) Str::after($key, 'db-'));
        abort_unless($tpl, Response::HTTP_NOT_FOUND);
        $data = (array) $tpl->data;
        $p = (array) ($data['pdp'] ?? []);
        $skills = array_values((array) ($data['skills'] ?? []));

        return Inertia::render('pdps/TemplateEditor', ['template' => [
            'key' => 'db-'.$tpl->id,
            'title' => (string) ($p['title'] ?? $tpl->title ?? ''),
            'description' => (string) ($p['description'] ?? $tpl->description ?? ''),
            // The same fallback key as the copies in PDPs, so the link to them is kept
            'skills' => array_map(fn ($sk, $idx) => [
                'key' => (string) ($sk['key'] ?? ('idx-'.$idx)),
                'skill' => (string) ($sk['skill'] ?? ''),
                'description' => (string) ($sk['description'] ?? ''),
                'why' => (string) ($sk['why'] ?? ''),
                'criteria' => $sk['criteria'] ?? null,
            ], $skills, array_keys($skills)),
        ]]);
    }

    /** A published template as the catalogue and its page show it */
    private function templateView(PdpTemplate $tpl): array
    {
        $data = (array) $tpl->data;
        $p = (array) ($data['pdp'] ?? []);
        $skills = array_values((array) ($data['skills'] ?? []));

        return [
            'key' => 'db-'.$tpl->id,
            'title' => $p['title'] ?? ($tpl->title ?: 'Template'),
            'description' => $p['description'] ?? $tpl->description,
            'priority' => (string) ($p['priority'] ?? 'Medium'),
            'status' => (string) ($p['status'] ?? 'Planned'),
            'skills_count' => count($skills),
            // For "View skills" on the Create PDP page; keys match what store() copies
            'skills' => array_map(fn ($sk, $idx) => [
                'key' => (string) ($sk['key'] ?? ('idx-'.$idx)),
                'skill' => (string) ($sk['skill'] ?? ''),
                'description' => $sk['description'] ?? null,
                'why' => $sk['why'] ?? null,
                'criteria' => $sk['criteria'] ?? null,
            ], $skills, array_keys($skills)),
        ];
    }

    // Assign a template to current user: creates a new PDP with skills. Only DB-backed templates are supported.
    public function assignTemplate(Request $request, string $key)
    {
        abort_unless(Str::startsWith($key, 'db-'), Response::HTTP_NOT_FOUND);

        $id = (int) Str::after($key, 'db-');
        $record = PdpTemplate::query()->where('id', $id)->where('published', true)->first();
        abort_unless($record, Response::HTTP_NOT_FOUND);
        $tpl = (array) $record->data;
        $p = $tpl['pdp'] ?? [];

        $new = Pdp::create([
            'user_id' => $request->user()->id,
            'title' => (string) ($p['title'] ?? 'PDP Template'),
            // A template's description may be longer than a PDP's limit
            'description' => isset($p['description']) ? mb_substr((string) $p['description'], 0, Pdp::DESCRIPTION_MAX) : null,
            'priority' => (string) ($p['priority'] ?? 'Medium'),
            'eta' => $p['eta'] ?? null,
            ...BlockedStatus::normalize($p['status'] ?? null),
            'template_id' => $record->id,
        ]);

        $skills = $tpl['skills'] ?? [];
        $order = 0;
        foreach ($skills as $s) {
            // Ensure we have a stable template-skill key
            $templateKey = (string) ($s['key'] ?? ('idx-'.$order));
            PdpSkill::create([
                'pdp_id' => $new->id,
                'skill' => (string) $s['skill'],
                'description' => $s['description'] ?? null,
                'why' => $s['why'] ?? null,
                'criteria' => $s['criteria'] ?? null,
                'priority' => (string) ($s['priority'] ?? 'Medium'),
                'eta' => $s['eta'] ?? null,
                ...BlockedStatus::normalize($s['status'] ?? null),
                'order_column' => $s['order_column'] ?? $order,
                'template_skill_key' => $templateKey,
                'is_manual_override' => false,
            ]);
            $order++;
        }

        return response()->json($new->fresh()->loadCount('skills'), Response::HTTP_CREATED);
    }

    /**
     * GET /pdps/templates/{key}/targets.json — "Add to My PDP": the template's skills
     * and your active PDPs (published, not closed), each with the template's skills
     * it already has (they are not added again).
     */
    public function templateTargets(Request $request, string $key)
    {
        abort_unless(Str::startsWith($key, 'db-'), Response::HTTP_NOT_FOUND);
        $record = PdpTemplate::query()->where('published', true)->find((int) Str::after($key, 'db-'));
        abort_unless($record, Response::HTTP_NOT_FOUND);
        $template = $this->templateView($record);

        $pdps = Pdp::query()
            ->where('user_id', $request->user()->id)
            ->published()
            ->where('status', '!=', 'Done')
            ->withCount('skills')
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'status']);
        $keys = array_column($template['skills'], 'key');
        $present = $pdps->isEmpty() || ! $keys ? collect() : PdpSkill::query()
            ->whereIn('pdp_id', $pdps->pluck('id'))
            ->whereIn('template_skill_key', $keys)
            ->get(['pdp_id', 'template_skill_key'])
            ->groupBy('pdp_id');

        return response()->json([
            'template' => [
                'key' => $template['key'],
                'title' => $template['title'],
                'skills' => array_map(fn ($s) => [
                    'key' => $s['key'],
                    'skill' => $s['skill'],
                    'description' => $s['description'],
                ], $template['skills']),
            ],
            'pdps' => $pdps->map(fn (Pdp $p) => [
                'id' => (int) $p->id,
                'title' => (string) $p->title,
                'skills_count' => (int) $p->skills_count,
                'present' => $present->get($p->id, collect())->pluck('template_skill_key')->unique()->values(),
            ])->values(),
        ]);
    }

    /**
     * Assign a published template's skills into an existing PDP (compose PDP from skill templates).
     * - Allowed for PDP owner or curators.
     * - PDP must not be finalized (status = Done).
     * - Adds only skills that are missing by template stable key; skips duplicates.
     * - Does not change PDP's template_id (so PDP can be composed from multiple templates).
     */
    public function assignTemplateToPdp(Request $request, Pdp $pdp, string $key)
    {
        $this->authorizeAccess($request, $pdp);

        if ($pdp->isFinalized()) {
            return response()->json(['message' => 'PDP is finalized and cannot be modified'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        abort_unless(Str::startsWith($key, 'db-'), Response::HTTP_NOT_FOUND);
        $id = (int) Str::after($key, 'db-');
        $record = PdpTemplate::query()->where('id', $id)->where('published', true)->first();
        abort_unless($record, Response::HTTP_NOT_FOUND);

        // Optional subset of skill keys to assign
        $payload = $request->validate([
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string'],
        ]);
        $onlyKeys = isset($payload['keys']) && is_array($payload['keys']) ? array_flip($payload['keys']) : null;

        $tpl = (array) $record->data;
        $skills = (array) ($tpl['skills'] ?? []);

        // Under the PDP's lock: a closed PDP is refused, and two quick requests
        // can't both add the same skills
        $added = DB::transaction(function () use ($pdp, $skills, $onlyKeys) {
            $pdp->lockOpen();
            // Index existing PDP skills by template_skill_key to avoid duplicates
            $existingKeys = $pdp->skills()->whereNotNull('template_skill_key')->pluck('template_skill_key')->all();
            $existingKeys = array_flip($existingKeys); // faster lookup

            $added = [];
            $maxOrder = (int) ($pdp->skills()->max('order_column') ?? -1);

            foreach ($skills as $idx => $s) {
                $templateKey = (string) ($s['key'] ?? ('idx-'.$idx));
                if ($onlyKeys !== null && ! isset($onlyKeys[$templateKey])) {
                    continue; // skip not selected
                }
                if (isset($existingKeys[$templateKey])) {
                    continue; // skip duplicates
                }
                $maxOrder++;
                $created = PdpSkill::create([
                    'pdp_id' => $pdp->id,
                    'skill' => (string) $s['skill'],
                    'description' => $s['description'] ?? null,
                    'why' => $s['why'] ?? null,
                    'criteria' => $s['criteria'] ?? null,
                    'priority' => (string) ($s['priority'] ?? 'Medium'),
                    'eta' => $s['eta'] ?? null,
                    ...BlockedStatus::normalize($s['status'] ?? null),
                    // Added to an existing PDP: after its skills, in the template's order
                    'order_column' => $maxOrder,
                    'template_skill_key' => $templateKey,
                    'is_manual_override' => false,
                ]);
                $added[] = $created->id;
                // A key listed twice in the template is added once
                $existingKeys[$templateKey] = true;
            }

            return $added;
        });

        return response()->json([
            'pdp_id' => $pdp->id,
            'added_count' => count($added),
            'added_ids' => $added,
        ], Response::HTTP_CREATED);
    }

    // Create/store a new template in DB.
    public function createTemplate(Request $request)
    {
        // Only moderators can create templates
        abort_unless($request->user() && $request->user()->is_moderator, Response::HTTP_FORBIDDEN);
        // Accept the same shape as import/export JSON
        $data = $request->validate([
            'version' => ['nullable', 'integer'],
            'pdp' => ['required', 'array'],
            'pdp.title' => ['required', 'string', 'max:255'],
            'pdp.description' => ['nullable', 'string', 'max:1000'],
            'pdp.priority' => ['nullable', 'in:Low,Medium,High'],
            'pdp.eta' => ['nullable', 'string', 'max:255'],
            'pdp.status' => ['nullable', 'in:Planned,In Progress,Done,Blocked'],
            'skills' => ['nullable', 'array'],
            'skills.*.skill' => ['required', 'string', 'max:255'],
            'skills.*.description' => ['nullable', 'string', 'max:1000'],
            'skills.*.why' => ['nullable', 'string', 'max:1000'],
            'skills.*.criteria' => ['nullable', 'string'],
            'skills.*.priority' => ['nullable', 'in:Low,Medium,High'],
            'skills.*.eta' => ['nullable', 'string', 'max:255'],
            'skills.*.status' => ['nullable', 'in:Planned,In Progress,Done,Blocked'],
            'skills.*.order_column' => ['nullable', 'integer', 'min:0'],
        ]);

        // Normalize missing defaults for template (no timeline/progress by default)
        $p = $data['pdp'];
        $p['priority'] = $p['priority'] ?? 'Medium';
        $p['eta'] = $p['eta'] ?? null;
        $p['status'] = $p['status'] ?? 'Planned';
        $skills = [];
        $order = 0;
        foreach (($data['skills'] ?? []) as $idx => $s) {
            $skills[] = [
                'skill' => $s['skill'],
                'description' => $s['description'] ?? null,
                'why' => trim((string) ($s['why'] ?? '')) !== '' ? trim((string) $s['why']) : null,
                'criteria' => CriterionLinks::templateCriteria($s['criteria'] ?? null),
                'priority' => $s['priority'] ?? 'Medium',
                'eta' => null,
                'status' => 'Planned',
                'order_column' => $s['order_column'] ?? $order,
                // Stable key for future sync; UUID preferred, fallback to positional key
                'key' => (string) ($s['key'] ?? (Str::uuid()->toString())),
            ];
            $order++;
        }
        $payload = [
            'version' => (int) ($data['version'] ?? 1),
            'pdp' => $p,
            'skills' => $skills,
        ];

        $tpl = PdpTemplate::create([
            'user_id' => $request->user()->id,
            'title' => (string) ($p['title'] ?? 'Template'),
            'description' => $p['description'] ?? null,
            'data' => $payload,
            'published' => true,
        ]);

        return response()->json([
            'key' => 'db-'.$tpl->id,
            'id' => (int) $tpl->id,
            'title' => (string) ($p['title'] ?? 'Template'),
            'skills_count' => count($skills),
        ], Response::HTTP_CREATED);
    }

    // Update existing DB-backed template (owner only)
    public function updateTemplate(Request $request, string $key)
    {
        // Only moderators can update templates
        abort_unless($request->user() && $request->user()->is_moderator, Response::HTTP_FORBIDDEN);
        abort_unless(Str::startsWith($key, 'db-'), Response::HTTP_NOT_FOUND);
        $id = (int) Str::after($key, 'db-');
        $tpl = PdpTemplate::query()->where('id', $id)->first();
        abort_unless($tpl, Response::HTTP_NOT_FOUND);

        $data = $request->validate([
            'version' => ['nullable', 'integer'],
            'pdp' => ['required', 'array'],
            'pdp.title' => ['required', 'string', 'max:255'],
            'pdp.description' => ['nullable', 'string', 'max:1000'],
            'pdp.priority' => ['nullable', 'in:Low,Medium,High'],
            'pdp.eta' => ['nullable', 'string', 'max:255'],
            'pdp.status' => ['nullable', 'in:Planned,In Progress,Done,Blocked'],
            'skills' => ['nullable', 'array'],
            'skills.*.skill' => ['required', 'string', 'max:255'],
            'skills.*.description' => ['nullable', 'string', 'max:1000'],
            'skills.*.why' => ['nullable', 'string', 'max:1000'],
            'skills.*.criteria' => ['nullable', 'string'],
            'skills.*.priority' => ['nullable', 'in:Low,Medium,High'],
            'skills.*.eta' => ['nullable', 'string', 'max:255'],
            'skills.*.status' => ['nullable', 'in:Planned,In Progress,Done,Blocked'],
            'skills.*.order_column' => ['nullable', 'integer', 'min:0'],
            'skills.*.key' => ['nullable', 'string'],
        ]);

        // Normalize defaults similar to createTemplate
        $p = $data['pdp'];
        $p['priority'] = $p['priority'] ?? 'Medium';
        $p['eta'] = $p['eta'] ?? null;
        $p['status'] = $p['status'] ?? 'Planned';

        $skills = [];
        $order = 0;
        foreach (($data['skills'] ?? []) as $idx => $s) {
            $skills[] = [
                'skill' => $s['skill'],
                'description' => $s['description'] ?? null,
                'why' => trim((string) ($s['why'] ?? '')) !== '' ? trim((string) $s['why']) : null,
                'criteria' => CriterionLinks::templateCriteria($s['criteria'] ?? null),
                'priority' => $s['priority'] ?? 'Medium',
                'eta' => null,
                'status' => 'Planned',
                'order_column' => $s['order_column'] ?? $order,
                'key' => (string) ($s['key'] ?? (Str::uuid()->toString())),
            ];
            $order++;
        }

        $payload = [
            'version' => (int) ($data['version'] ?? ($tpl->data['version'] ?? 1)),
            'pdp' => $p,
            'skills' => $skills,
        ];

        $tpl->update([
            'title' => (string) ($p['title'] ?? $tpl->title),
            'description' => $p['description'] ?? null,
            'data' => $payload,
        ]);

        // PDPs already made from the template keep their skills as they are: the
        // changes apply to PDPs created (and skills added) afterwards

        return response()->json([
            'key' => 'db-'.$tpl->id,
            'id' => (int) $tpl->id,
            'title' => (string) $tpl->title,
            'skills_count' => count($skills),
        ]);
    }

    // Delete a template (moderators). PDPs keep the skills added from it
    public function deleteTemplate(Request $request, string $key)
    {
        // Only moderators can delete templates
        abort_unless($request->user() && $request->user()->is_moderator, Response::HTTP_FORBIDDEN);
        abort_unless(Str::startsWith($key, 'db-'), Response::HTTP_NOT_FOUND);
        $id = (int) Str::after($key, 'db-');
        $tpl = PdpTemplate::query()->where('id', $id)->first();
        abort_unless($tpl, Response::HTTP_NOT_FOUND);

        // Skills already added to PDPs from this template stay there, with their
        // progress, as ordinary skills: their link to the template goes (a key no
        // other template has), so nothing takes them for another template's skill
        $keys = [];
        foreach (array_values((array) (((array) $tpl->data)['skills'] ?? [])) as $idx => $s) {
            $keys[] = (string) ($s['key'] ?? ('idx-'.$idx));
        }
        $elsewhere = [];
        foreach (PdpTemplate::query()->where('id', '!=', $tpl->id)->get(['id', 'data']) as $other) {
            foreach (array_values((array) (((array) $other->data)['skills'] ?? [])) as $idx => $s) {
                $elsewhere[(string) ($s['key'] ?? ('idx-'.$idx))] = true;
            }
        }
        $orphaned = array_values(array_filter(array_unique($keys), fn ($k) => ! isset($elsewhere[$k])));
        if ($orphaned) {
            PdpSkill::query()->whereIn('template_skill_key', $orphaned)->update(['template_skill_key' => null]);
        }

        // Detach pdps from this template
        // Deleted PDPs too: one restored later must not point to a removed template
        Pdp::withTrashed()->where('template_id', $tpl->id)->update(['template_id' => null]);

        // Finally, delete the template
        $tpl->delete();

        return response()->noContent();
    }

    // Built-in templates catalog definition (minimal, can be extended or moved to DB later)
    private function templatesCatalog(): array
    {
        // Criteria are stored as JSON string in the same format used in the app.
        $json = static fn (array $items) => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'junior_backend' => [
                'pdp' => [
                    'title' => 'Junior Backend Developer PDP',
                    'description' => 'Starter plan for a junior backend developer focusing on PHP and Laravel basics.',
                    'priority' => 'Medium',
                    'eta' => null,
                    'status' => 'Planned',
                ],
                'skills' => [
                    [
                        'skill' => 'PHP Fundamentals',
                        'description' => 'Syntax, OOP, Composer, PSR standards',
                        'criteria' => $json([
                            ['text' => 'Understand basic syntax and types'],
                            ['text' => 'OOP pillars: encapsulation, inheritance, polymorphism'],
                            ['text' => 'Use Composer and autoloading'],
                        ]),
                        'priority' => 'High',
                        'eta' => null,
                        'status' => 'Planned',
                        'order_column' => 0,
                    ],
                    [
                        'skill' => 'Laravel Basics',
                        'description' => 'Routing, Controllers, Eloquent, Migrations',
                        'criteria' => $json([
                            ['text' => 'Build a simple CRUD with Eloquent'],
                            ['text' => 'Understand service container and facades'],
                            ['text' => 'Create and run database migrations'],
                        ]),
                        'priority' => 'High',
                        'eta' => null,
                        'status' => 'Planned',
                        'order_column' => 1,
                    ],
                ],
            ],
            'qa_engineer' => [
                'pdp' => [
                    'title' => 'QA Engineer PDP',
                    'description' => 'Template for manual and automated testing skills.',
                    'priority' => 'Medium',
                    'eta' => null,
                    'status' => 'Planned',
                ],
                'skills' => [
                    [
                        'skill' => 'Test Case Design',
                        'description' => 'Equivalence partitioning, boundary values',
                        'criteria' => $json([
                            ['text' => 'Write clear, reproducible test cases'],
                            ['text' => 'Apply boundary value analysis'],
                        ]),
                        'priority' => 'Medium',
                        'eta' => null,
                        'status' => 'Planned',
                        'order_column' => 0,
                    ],
                    [
                        'skill' => 'Automation Basics',
                        'description' => 'Selenium or Playwright basics',
                        'criteria' => $json([
                            ['text' => 'Set up basic UI test project'],
                            ['text' => 'Create smoke test for login flow'],
                        ]),
                        'priority' => 'Low',
                        'eta' => null,
                        'status' => 'Planned',
                        'order_column' => 1,
                    ],
                ],
            ],
        ];
    }
}
