<?php

namespace App\Services;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * What a PDP List card shows besides the PDP itself: criteria closed of all, the
 * entries returned and waiting for approval, the mentors and the owner's level.
 * Counted as the PDP page counts them: a criterion is closed by its done flag (or,
 * when a skill has no flags at all, by an approved entry); entries of a removed
 * criterion don't count, and on a closed PDP nothing waits or needs changes.
 */
class PdpListStats
{
    public function __construct(
        private PdpSkillService $skills,
        private ProfessionalLevelService $levels,
    ) {}

    /**
     * Sets criteria_total, criteria_closed, returned_count, waiting_count,
     * mentor_names and owner_level on each PDP.
     *
     * @param  Collection<int, Pdp>  $pdps
     * @param  bool  $ownerLevel  false: your own PDPs, no level needed
     */
    public function attach(Collection $pdps, bool $ownerLevel = true): void
    {
        if ($pdps->isEmpty()) {
            return;
        }
        $ids = $pdps->pluck('id')->all();

        $skillsByPdp = PdpSkill::query()
            ->whereIn('pdp_id', $ids)
            ->get(['id', 'pdp_id', 'criteria'])
            ->groupBy('pdp_id');
        $skillIds = $skillsByPdp->flatten()->pluck('id')->all();
        $entries = $skillIds ? PdpSkillCriterionProgress::query()
            ->whereIn('pdp_skill_id', $skillIds)
            ->whereIn('status', ['pending', 'rejected', 'approved'])
            ->get(['pdp_skill_id', 'criterion_index', 'status', 'approved'])
            ->groupBy('pdp_skill_id') : collect();

        // On the given models; the relation itself stays out of the JSON
        $list = new EloquentCollection($pdps->all());
        $list->loadMissing('curators:id,name,email');

        $titles = $ownerLevel ? $this->levels->currentTitlesFor(User::query()
            ->whereIn('id', $pdps->pluck('user_id')->filter()->unique()->all())
            ->get(['id', 'pro_level_key', 'level_adjustment'])) : [];

        foreach ($pdps as $pdp) {
            $total = 0;
            $closed = 0;
            $returned = 0;
            $waiting = 0;
            $open = ! $pdp->isFinalized();
            foreach ($skillsByPdp->get($pdp->id, collect()) as $s) {
                $items = $this->skills->parseCriteriaItems((string) ($s->criteria ?? ''));
                $count = count($items);
                $total += $count;
                $flags = false;
                foreach ($items as $it) {
                    if (array_key_exists('done', $it)) {
                        $flags = true;
                        $closed += ! empty($it['done']) ? 1 : 0;
                    }
                }
                $approved = [];
                foreach ($entries->get($s->id, collect()) as $e) {
                    $i = (int) $e->criterion_index;
                    if ($i >= $count) {
                        continue;
                    }
                    if ($e->approved) {
                        $approved[$i] = true;
                    }
                    if ($open && $e->status === 'pending') {
                        $waiting++;
                    } elseif ($open && $e->status === 'rejected') {
                        $returned++;
                    }
                }
                if (! $flags) {
                    $closed += count($approved);
                }
            }
            $pdp->setAttribute('criteria_total', $total);
            $pdp->setAttribute('criteria_closed', min($closed, $total));
            $pdp->setAttribute('returned_count', $returned);
            $pdp->setAttribute('waiting_count', $waiting);
            $pdp->setAttribute('mentor_names', $pdp->curators
                ->map(fn ($u) => $u->name ?: $u->email)
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all());
            $pdp->unsetRelation('curators');
            $pdp->setAttribute('owner_level', $titles[$pdp->user_id] ?? null);
        }
    }
}
