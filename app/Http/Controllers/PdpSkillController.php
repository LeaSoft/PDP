<?php

namespace App\Http\Controllers;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Services\PdpSkillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Response;
use App\Services\NotificationService;

class PdpSkillController extends Controller
{
    public function __construct(private PdpSkillService $service) {}

    protected function authorizePdp(Request $request, Pdp $pdp): void
    {
        if ($pdp->user_id === $request->user()->id) return;
        abort_unless($pdp->curators()->where('user_id', $request->user()->id)->exists(), Response::HTTP_FORBIDDEN);
    }

    /** A closed PDP is read-only: reopen it to change skills, criteria or progress */
    private function abortIfClosed(Pdp $pdp): void
    {
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed; reopen it to make changes');
    }

    /** Runs a write under the PDP's row lock, refused if it was closed meanwhile */
    private function whileOpen(Pdp $pdp, \Closure $write): mixed
    {
        return DB::transaction(function () use ($pdp, $write) {
            $pdp->lockOpen();

            return $write();
        });
    }

    /** A PDP has one skill per name (trimmed, case ignored); the skill itself may keep its name. */
    private function uniqueName(Pdp $pdp, ?PdpSkill $self = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($pdp, $self) {
            if (! is_string($value)) {
                return;
            }
            $name = mb_strtolower(trim($value));
            // A skill keeps its name even when another one repeats it (e.g. from a template)
            if ($self && mb_strtolower(trim((string) $self->skill)) === $name) {
                return;
            }
            $taken = $pdp->skills()
                ->when($self, fn ($q) => $q->whereKeyNot($self->id))
                ->pluck('skill')
                ->contains(fn ($s) => mb_strtolower(trim((string) $s)) === $name);
            if ($taken) {
                $fail('This PDP already has a skill with this name');
            }
        };
    }

    public function index(Request $request, Pdp $pdp)
    {
        $this->authorizePdp($request, $pdp);
        $skills = $this->service->getSkills($pdp);

        // Progress entries per criterion: all of them ("· 2 entries") and those
        // waiting for a mentor's approval; { "<index>": count }
        $rows = DB::table('pdp_skill_criterion_progress')
            ->whereIn('pdp_skill_id', $skills->pluck('id'))
            ->groupBy('pdp_skill_id', 'criterion_index')
            ->selectRaw("pdp_skill_id, criterion_index, COUNT(*) as n, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as p")
            ->get();
        $pending = [];
        $entries = [];
        $criteriaCount = $skills->mapWithKeys(fn ($s) => [$s->id => count($this->service->parseCriteriaItems((string) ($s->criteria ?? '')))]);
        foreach ($rows as $row) {
            $skillId = (int) $row->pdp_skill_id;
            $index = (string) $row->criterion_index;
            // Entries of a criterion that was removed are not shown
            if ((int) $index >= ($criteriaCount[$skillId] ?? 0)) {
                continue;
            }
            $entries[$skillId][$index] = (int) $row->n;
            if ((int) $row->p > 0) {
                $pending[$skillId][$index] = (int) $row->p;
            }
        }
        foreach ($skills as $skill) {
            $skill->setAttribute('pending', (object) ($pending[$skill->id] ?? []));
            $skill->setAttribute('entries', (object) ($entries[$skill->id] ?? []));
        }

        return response()->json($skills);
    }

    public function store(Request $request, Pdp $pdp)
    {
        $this->authorizePdp($request, $pdp);
        $this->abortIfClosed($pdp);
        $data = $request->validate([
            'skill' => ['bail','required','string','max:255', $this->uniqueName($pdp)],
            'description' => ['nullable','string','max:20000'],
            'why' => ['nullable','string','max:1000'],
            'criteria' => ['nullable','string','max:20000'],
            'priority' => ['required','in:Low,Medium,High'],
            'eta' => ['nullable','string','max:255'],
            'status' => ['required','in:Planned,In Progress,Done,Blocked'],
            'blocked_reason' => ['nullable','string','max:500'],
            'order_column' => ['nullable','integer','min:0'],
        ]);
        $skill = $this->whileOpen($pdp, fn () => $this->service->createSkill($pdp, $data));
        return response()->json($skill, Response::HTTP_CREATED);
    }

    public function update(Request $request, Pdp $pdp, PdpSkill $skill)
    {
        $this->authorizePdp($request, $pdp);
        $this->abortIfClosed($pdp);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        $data = $request->validate([
            'skill' => ['bail','sometimes','required','string','max:255', $this->uniqueName($pdp, $skill)],
            'description' => ['nullable','string','max:20000'],
            'why' => ['nullable','string','max:1000'],
            'criteria' => ['nullable','string','max:20000'],
            // The criteria the form was opened with (see PdpSkillService::updateSkill)
            'criteria_base' => ['nullable','string','max:20000'],
            'priority' => ['sometimes','required','in:Low,Medium,High'],
            'eta' => ['nullable','string','max:255'],
            'status' => ['sometimes','required','in:Planned,In Progress,Done,Blocked'],
            'blocked_reason' => ['nullable','string','max:500'],
            'order_column' => ['nullable','integer','min:0'],
        ]);
        $base = array_key_exists('criteria_base', $data) ? (string) $data['criteria_base'] : null;
        unset($data['criteria_base']);
        $skill = $this->whileOpen($pdp, fn () => $this->service->updateSkill($skill, $data, $base));
        return response()->json($skill);
    }

    public function updateCriterionComment(Request $request, Pdp $pdp, PdpSkill $skill, int $index)
    {
        $this->authorizePdp($request, $pdp);
        $this->abortIfClosed($pdp);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);

        $payload = $request->validate([
            'comment' => ['nullable','string'],
        ]);

        $skill = $this->whileOpen($pdp, fn () => $this->service->updateCriterionComment($skill, $index, $payload['comment'] ?? null));
        return response()->json($skill);
    }

    public function updateCriterionDone(Request $request, Pdp $pdp, PdpSkill $skill, int $index)
    {
        $this->authorizePdp($request, $pdp);
        $this->abortIfClosed($pdp);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);

        $payload = $request->validate([
            'done' => ['required','boolean'],
        ]);

        $skill = $this->whileOpen($pdp, fn () => $this->service->updateCriterionDone($skill, $index, (bool)$payload['done']));
        return response()->json($skill);
    }

    public function destroy(Request $request, Pdp $pdp, PdpSkill $skill)
    {
        $this->authorizePdp($request, $pdp);
        $this->abortIfClosed($pdp);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        $this->whileOpen($pdp, fn () => $this->service->deleteSkill($skill));
        return response()->noContent();
    }

    // Progress: list entries for a criterion
    public function listProgress(Request $request, Pdp $pdp, PdpSkill $skill, int $index)
    {
        $this->authorizePdp($request, $pdp);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);

        $data = $this->service->listProgress($skill, $index);
        return response()->json($data);
    }

    // Progress: add entry
    public function addProgress(Request $request, Pdp $pdp, PdpSkill $skill, int $index)
    {
        // Only PDP owner can add progress entries; not on a draft
        abort_unless($pdp->user_id === $request->user()->id && ! $pdp->is_draft, Response::HTTP_FORBIDDEN);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        $this->abortIfClosed($pdp);
        $data = $request->validate([
            'note' => ['required','string'],
        ]);

        $entry = $this->whileOpen($pdp, fn () => $this->service->addProgress($skill, $index, $request->user()->id, $data['note']));
        app(NotificationService::class)->entryForMentors($pdp, $skill, $index, (int) $entry->id, $request->user(), resubmitted: false);

        return response()->json($entry->load('user:id,name,email'), Response::HTTP_CREATED);
    }

    public function deleteProgress(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry)
    {
        // Only the PDP owner, only their own entry, on an open PDP, and only while it is
        // not approved: an approved entry is part of the annex and stays
        $me = (int) $request->user()->id;
        abort_unless((int) $pdp->user_id === $me && ! $pdp->is_draft, Response::HTTP_FORBIDDEN);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        abort_unless((int) $entry->user_id === $me, Response::HTTP_FORBIDDEN);
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed');
        // (approval is checked again under a lock in the service: the mentor may approve meanwhile)

        $this->service->deleteProgress($skill, $index, $entry);
        return response()->noContent();
    }

    public function approveProgress(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry)
    {
        // Only curators can approve progress, owner cannot
        abort_if($pdp->user_id === $request->user()->id, Response::HTTP_FORBIDDEN);
        abort_unless($pdp->curators()->where('user_id', $request->user()->id)->exists(), Response::HTTP_FORBIDDEN);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        // A closed PDP is read-only; only an entry waiting for approval can be approved
        abort_if($pdp->isFinalized(), Response::HTTP_FORBIDDEN, 'The PDP is closed');
        abort_unless($entry->status === 'pending', Response::HTTP_UNPROCESSABLE_ENTITY, 'The entry is not waiting for approval');

        $entry = $this->service->approveProgress($skill, $index, $entry);
        // Notify PDP owner about approval
        $userId = $pdp->user_id;

        if ($userId) {
            app(NotificationService::class)->send(
                $userId,
                'Progress confirmed',
                ($request->user()->name ?: 'The mentor')." approved your progress entry in “{$skill->skill}”",
                'success',
                "/pdps/{$pdp->id}?skill={$skill->id}&criterion={$index}&entry={$entry->id}"
            );
        }

        return response()->json($entry);
    }

    public function commentProgress(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry)
    {
        // Only curators can leave comments; owner cannot
        abort_if($pdp->user_id === $request->user()->id, Response::HTTP_FORBIDDEN);
        abort_unless($pdp->curators()->where('user_id', $request->user()->id)->exists(), Response::HTTP_FORBIDDEN);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        // Only an entry waiting for approval is returned, and with a reason, on an open PDP
        abort_if($pdp->isFinalized(), Response::HTTP_FORBIDDEN, 'The PDP is closed');
        abort_unless($entry->status === 'pending', Response::HTTP_UNPROCESSABLE_ENTITY, 'The entry is not waiting for approval');

        $data = $request->validate([
            'comment' => ['required','string','max:1000'],
        ], ['comment.required' => 'Write what should be changed', 'comment.max' => 'Up to 1000 characters']);

        $entry = $this->service->setProgressCuratorComment($skill, $index, $entry, $data['comment'] ?? null, (int) $request->user()->id);

        // Send notification to PDP owner
        $userId = $pdp->user_id;

        if ($userId) {
            app(NotificationService::class)->send(
                $userId,
                'Your entry was returned',
                ($request->user()->name ?: 'The mentor')." returned your progress entry in “{$skill->skill}” for changes",
                'comment',
                "/pdps/{$pdp->id}?skill={$skill->id}&criterion={$index}&entry={$entry->id}"
            );
        }

        return response()->json($entry);
    }

    public function updateProgressNote(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry)
    {
        // Only the PDP owner, their own entry, on an open PDP (as for deleting it)
        $me = (int) $request->user()->id;
        abort_unless((int) $pdp->user_id === $me && ! $pdp->is_draft, Response::HTTP_FORBIDDEN);
        abort_unless($skill->pdp_id === $pdp->id, Response::HTTP_FORBIDDEN);
        abort_unless((int) $entry->user_id === $me, Response::HTTP_FORBIDDEN);
        abort_if($pdp->isFinalized(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed');

        $data = $request->validate([
            'note' => ['required','string'],
        ]);

        // A returned entry goes back to the mentors (pending again): they are told; editing a waiting one is not news
        $wasReturned = $entry->status === 'rejected';
        $entry = $this->service->updateProgressNote($skill, $index, $entry, $data['note']);
        if ($wasReturned && $entry->status === 'pending') {
            app(NotificationService::class)->entryForMentors($pdp, $skill, $index, (int) $entry->id, $request->user(), resubmitted: true);
        }

        return response()->json($entry);
    }

    // Annex: document-like data with only approved progress entries
    public function annex(Request $request, Pdp $pdp)
    {
        $this->authorizePdp($request, $pdp);
        // ?all=1: every entry with its status (the tab); otherwise the approved ones (the document)
        $data = $this->service->buildAnnex($pdp, $request->boolean('all'));
        return response()->json($data);
    }

    public function pendingApprovals(Request $request)
    {
        $userId = $request->user()->id;
        $out = $this->service->pendingApprovals($userId);
        return response()->json($out);
    }

    public function summary(Request $request, Pdp $pdp)
    {
        $this->authorizePdp($request, $pdp);
        $data = $this->service->buildSummary($pdp);
        return response()->json($data);
    }

}
