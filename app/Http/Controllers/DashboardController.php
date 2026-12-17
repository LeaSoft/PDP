<?php

namespace App\Http\Controllers;

use App\Models\Pdp;
use App\Models\PdpSkillCriterionProgress;
use App\Services\PdpSkillService;
use App\Services\ProfessionalLevelService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Dashboard tabs: "My growth" (your own PDPs, focus skills, your progress entries)
 * and "My Mentees" (the PDPs you mentor, what waits for your approval).
 */
class DashboardController extends Controller
{
    /** How many of your latest progress entries "My progress entries" shows */
    private const MY_ENTRIES = 8;

    public function __construct(private PdpSkillService $skills) {}

    /** GET /dashboard/growth.json */
    public function growth(Request $request)
    {
        $me = (int) $request->user()->id;
        $pdps = Pdp::query()
            ->where('user_id', $me)
            ->published()
            ->with(['skills:id,pdp_id,skill,criteria,priority,eta,status,order_column', 'curators:id,name,email'])
            ->orderByRaw("CASE WHEN status = 'Done' THEN 1 ELSE 0 END")
            ->orderByDesc('updated_at')
            ->get();
        $approved = $this->approvedCriteria($pdps);

        $out = $pdps->map(function (Pdp $pdp) use ($approved) {
            $skills = $pdp->skills->sortBy([['order_column', 'asc'], ['id', 'asc']])->values()
                ->map(function ($s) use ($approved) {
                    [$total, $closed] = $this->criteriaOf($s, $approved);

                    return [
                        'id' => (int) $s->id,
                        'skill' => (string) $s->skill,
                        'status' => (string) $s->status,
                        'priority' => (string) $s->priority,
                        'eta' => $s->eta,
                        'total' => $total,
                        'closed' => $closed,
                    ];
                });

            return [
                'id' => (int) $pdp->id,
                'title' => (string) $pdp->title,
                'status' => (string) $pdp->status,
                'eta' => $pdp->eta,
                'mentors' => $pdp->curators->map(fn ($u) => $u->name ?: $u->email)->values(),
                'total' => (int) $skills->sum('total'),
                'closed' => (int) $skills->sum('closed'),
                'skills' => $skills,
            ];
        });

        // Your progress entries on your PDPs, as the PDP page shows them: not those
        // of a removed criterion; on a closed PDP nothing waits or needs changes
        $criteria = $pdps->flatMap(fn (Pdp $p) => $p->skills->map(fn ($s) => [
            'id' => (int) $s->id,
            'count' => count($this->skills->parseCriteriaItems((string) ($s->criteria ?? ''))),
            'open' => ! $p->isFinalized(),
        ]))->keyBy('id');
        $mine = $criteria->isEmpty() ? collect() : PdpSkillCriterionProgress::query()
            ->whereIn('pdp_skill_id', $criteria->keys()->all())
            ->where('user_id', $me)
            ->with(['skill:id,pdp_id,skill,criteria', 'returnedBy:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn ($e) => (int) $e->criterion_index < ($criteria[$e->pdp_skill_id]['count'] ?? 0));
        $active = fn ($e, string $status) => $e->status === $status && ($criteria[$e->pdp_skill_id]['open'] ?? false);
        $returned = $mine->filter(fn ($e) => $active($e, 'rejected'))->count();
        $waiting = $mine->filter(fn ($e) => $active($e, 'pending'))->count();
        $mentorsByPdp = $pdps->mapWithKeys(fn (Pdp $p) => [$p->id => $p->curators->map(fn ($u) => $u->name ?: $u->email)->values()]);

        // Returned ones on an open PDP first (they need you), then the newest;
        // attachments are counted only for the entries shown
        $latest = (new EloquentCollection($mine
            ->sortBy(fn ($e) => $active($e, 'rejected') ? 0 : 1)
            ->take(self::MY_ENTRIES)
            ->values()
            ->all()))
            ->loadCount('files')
            ->map(function (PdpSkillCriterionProgress $e) use ($active, $mentorsByPdp) {
                $items = $this->skills->parseCriteriaItems((string) ($e->skill?->criteria ?? ''));

                return [
                    'id' => (int) $e->id,
                    'note' => (string) $e->note,
                    'status' => (string) $e->status,
                    // A closed PDP is read-only: no "Needs changes" there
                    'closed' => ! $active($e, $e->status) && $e->status !== 'approved',
                    'comment' => $e->status === 'rejected' ? $e->curator_comment : null,
                    'returned_by' => $e->returnedBy?->name,
                    'returned_at' => $e->returned_at?->toIso8601String(),
                    'created_at' => $e->created_at?->toIso8601String(),
                    'pdp_id' => (int) $e->skill?->pdp_id,
                    'skill_id' => (int) $e->pdp_skill_id,
                    'skill' => (string) ($e->skill?->skill ?? ''),
                    'criterion_index' => (int) $e->criterion_index,
                    'criterion' => $items[(int) $e->criterion_index]['text'] ?? null,
                    'mentors' => $mentorsByPdp[(int) $e->skill?->pdp_id] ?? [],
                    'files' => (int) $e->files_count,
                ];
            });

        return response()->json([
            'pdps' => $out,
            'entries' => $latest,
            'returned' => $returned,
            'waiting' => $waiting,
        ]);
    }

    /** GET /dashboard/mentees.json — the PDPs you mentor, one row each. */
    public function mentees(Request $request, ProfessionalLevelService $levels)
    {
        $me = (int) $request->user()->id;
        $pdps = Pdp::query()
            ->whereHas('curators', fn ($q) => $q->where('users.id', $me))
            ->where('user_id', '!=', $me)
            ->published()
            ->with(['user:id,name,email,pro_level_key,level_adjustment', 'skills:id,pdp_id,skill,criteria'])
            ->orderBy('title')
            ->get();
        $approved = $this->approvedCriteria($pdps);
        $titles = $levels->currentTitlesFor($pdps->pluck('user')->filter()->unique('id'));

        $skillIds = $pdps->flatMap(fn (Pdp $p) => $p->skills->pluck('id'))->all();
        $entries = $skillIds ? PdpSkillCriterionProgress::query()
            ->whereIn('pdp_skill_id', $skillIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'pdp_skill_id', 'criterion_index', 'user_id', 'status', 'created_at'])
            ->groupBy('pdp_skill_id') : collect();

        $out = $pdps->map(function (Pdp $pdp) use ($approved, $titles, $entries) {
            $total = 0;
            $closed = 0;
            $waiting = 0;
            $oldest = null;
            $first = null;
            $last = null;
            foreach ($pdp->skills as $s) {
                [$t, $c] = $this->criteriaOf($s, $approved);
                $total += $t;
                $closed += $c;
                foreach ($entries->get($s->id, collect()) as $e) {
                    // Entries of a removed criterion don't count
                    if ((int) $e->criterion_index >= $t) {
                        continue;
                    }
                    if ((int) $e->user_id === (int) $pdp->user_id && (! $last || $e->created_at > $last)) {
                        $last = $e->created_at;
                    }
                    // A closed PDP is read-only: nothing there waits for approval
                    if ($e->status !== 'pending' || $pdp->isFinalized()) {
                        continue;
                    }
                    $waiting++;
                    if (! $oldest || $e->created_at < $oldest) {
                        $oldest = $e->created_at;
                        $first = ['skill_id' => (int) $s->id, 'skill' => (string) $s->skill, 'criterion_index' => (int) $e->criterion_index];
                    }
                }
            }

            return [
                'id' => (int) $pdp->id,
                'title' => (string) $pdp->title,
                'status' => (string) $pdp->status,
                'eta' => $pdp->eta,
                'owner' => $pdp->user ? [
                    'id' => (int) $pdp->user->id,
                    'name' => $pdp->user->name ?: $pdp->user->email,
                    'email' => $pdp->user->email,
                    'level' => $titles[$pdp->user->id] ?? null,
                ] : null,
                'total' => $total,
                'closed' => $closed,
                'waiting' => $waiting,
                'oldest_waiting_at' => $oldest?->toIso8601String(),
                'first_waiting' => $first,
                'last_entry_at' => $last?->toIso8601String(),
            ];
        });

        return response()->json(['pdps' => $out->values()]);
    }

    /**
     * Criteria with an approved entry, by skill: "<skill id>:<index>" => true. Used
     * only for skills whose criteria carry no done flags (older data).
     *
     * @param  Collection<int, Pdp>  $pdps
     */
    private function approvedCriteria(Collection $pdps): array
    {
        $ids = $pdps->flatMap(fn (Pdp $p) => $p->skills->pluck('id'))->all();
        if (! $ids) {
            return [];
        }

        return PdpSkillCriterionProgress::query()
            ->whereIn('pdp_skill_id', $ids)
            ->where('approved', true)
            ->get(['pdp_skill_id', 'criterion_index'])
            ->mapWithKeys(fn ($e) => [$e->pdp_skill_id.':'.$e->criterion_index => true])
            ->all();
    }

    /**
     * [criteria, closed] of a skill, as the PDP page counts them: by the done flags,
     * or (no flags at all) by the criteria with an approved entry.
     *
     * @return array{0: int, 1: int}
     */
    private function criteriaOf($skill, array $approved): array
    {
        $items = $this->skills->parseCriteriaItems((string) ($skill->criteria ?? ''));
        $aware = false;
        $done = 0;
        foreach ($items as $it) {
            if (array_key_exists('done', $it)) {
                $aware = true;
                $done += ! empty($it['done']) ? 1 : 0;
            }
        }
        if (! $aware) {
            foreach (array_keys($items) as $i) {
                $done += isset($approved[$skill->id.':'.$i]) ? 1 : 0;
            }
        }

        return [count($items), $done];
    }
}
