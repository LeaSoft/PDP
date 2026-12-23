<?php

namespace App\Services;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Repositories\PdpSkillCriterionProgressRepository;
use App\Repositories\PdpSkillRepository;
use App\Support\CriterionLinks;
use App\Support\ProgressFiles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PdpSkillService
{
    private PdpSkillRepository $skillRepo;
    private PdpSkillCriterionProgressRepository $progressRepo;

    public function __construct(
        PdpSkillRepository $skillRepo,
        PdpSkillCriterionProgressRepository $progressRepo
    ) {
        $this->skillRepo = $skillRepo;
        $this->progressRepo = $progressRepo;
    }

    // Public API

    public function getSkills(Pdp $pdp): Collection
    {
        return $this->skillRepo->getByPdp($pdp);
    }

    public function createSkill(Pdp $pdp, array $data): PdpSkill
    {
        $data = $this->withBlockedReason($this->cleanSkillData($data));
        if (array_key_exists('criteria', $data)) {
            [$data['criteria']] = $this->cleanCriteria($data['criteria']);
            // "Becomes Done when all win criteria are done", from the start too
            $items = $this->parseCriteriaItemsWithDone((string) $data['criteria']);
            if ($items && ($data['status'] ?? null) !== 'Blocked'
                && ! in_array(false, array_map(fn ($it) => ! empty($it['done']), $items), true)) {
                $data['status'] = 'Done';
            }
        }
        return $this->skillRepo->createForPdp($pdp, $data);
    }

    /**
     * Criteria changed in the form (added, removed, ticked) and the status was left
     * as it was: all done → Done; a Done skill with an open criterion → In Progress.
     * A status picked in the form, Blocked, and an unchanged list are kept.
     */
    private function statusFromCriteria(PdpSkill $skill, array $data): array
    {
        if (($data['status'] ?? $skill->status) !== $skill->status || $skill->status === 'Blocked') {
            return $data;
        }
        $state = fn (string $raw) => array_map(fn ($it) => [$it['text'], ! empty($it['done'])], $this->parseCriteriaItemsWithDone($raw));
        $before = $state((string) $skill->criteria);
        $after = $state((string) $data['criteria']);
        if ($after === $before || ! $after) {
            return $data;
        }
        $allDone = ! in_array(false, array_column($after, 1), true);
        if ($allDone) {
            $data['status'] = 'Done';
        } elseif ($skill->status === 'Done') {
            $data['status'] = 'In Progress';
        }

        return $data;
    }

    /** What a criterion takes from a template: its text and links. */
    private function templatePart(string $raw): array
    {
        return array_map(fn ($it) => [$it['text'], $it['links'] ?? []], $this->parseCriteriaItems($raw));
    }

    /**
     * "Why is it blocked?": needed when the skill becomes Blocked, and a given reason
     * can't be removed; a skill blocked before reasons existed stays editable (as for
     * PDPs). Any other status drops the reason. For an edit, $skill is the
     * stored row read under the lock.
     */
    private function withBlockedReason(array $data, ?PdpSkill $skill = null): array
    {
        $status = $data['status'] ?? $skill?->status;
        $reason = array_key_exists('blocked_reason', $data)
            ? trim((string) $data['blocked_reason'])
            : trim((string) $skill?->blocked_reason);
        $hadReason = trim((string) $skill?->blocked_reason) !== '';
        if ($status === 'Blocked' && $reason === '' && ($skill?->status !== 'Blocked' || $hadReason)) {
            throw ValidationException::withMessages(['blocked_reason' => 'Describe why it is blocked']);
        }
        $data['blocked_reason'] = $status === 'Blocked' && $reason !== '' ? $reason : null;

        return $data;
    }

    /** Trimmed name; an empty "Why it matters" is stored as null. */
    private function cleanSkillData(array $data): array
    {
        if (array_key_exists('skill', $data)) {
            $data['skill'] = trim((string) $data['skill']);
        }
        if (array_key_exists('why', $data)) {
            $why = trim((string) $data['why']);
            $data['why'] = $why !== '' ? $why : null;
        }
        return $data;
    }

    /**
     * Criteria from the skill form: [{text, done?, comment?, links?, from?}].
     * `from` is the criterion's index before the edit (null for a new one); it is
     * not stored, but says where its progress entries go. Returns the JSON to
     * store and, when the form sent `from`, the map old index → new index.
     *
     * @return array{0: ?string, 1: ?array<int,int>}
     */
    private function cleanCriteria(?string $raw): array
    {
        $parsed = json_decode((string) $raw, true);
        if (! is_array($parsed) || ! array_is_list($parsed)) {
            return [$raw, null];
        }
        $items = [];
        // An empty list removes every criterion: all their entries go too
        $map = $parsed === [] ? [] : null;
        foreach ($parsed as $it) {
            if (is_array($it) && array_key_exists('from', $it)) {
                $map ??= [];
            }
            $text = trim((string) (is_array($it) ? ($it['text'] ?? '') : (is_string($it) ? $it : '')));
            if ($text === '') {
                continue;
            }
            $item = ['text' => $text];
            if (is_array($it)) {
                $comment = trim((string) ($it['comment'] ?? ''));
                if ($comment !== '') {
                    $item['comment'] = $comment;
                }
                $item['done'] = ! empty($it['done']);
                $item = CriterionLinks::attach($item, $it['links'] ?? null);
                if (isset($it['from']) && is_int($it['from']) && $it['from'] >= 0) {
                    $map ??= [];
                    // The first criterion that claims an old index gets its entries
                    if (! array_key_exists($it['from'], $map)) {
                        $map[$it['from']] = count($items);
                    }
                }
            }
            $items[] = $item;
        }
        $json = $items ? json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

        return [$json, $map];
    }

    /** Progress entries follow their criterion; entries of a removed criterion are deleted. */
    private function moveProgress(PdpSkill $skill, array $map): void
    {
        $rows = PdpSkillCriterionProgress::query()->where('pdp_skill_id', $skill->id)->get(['id', 'criterion_index']);
        foreach ($rows as $row) {
            $old = (int) $row->criterion_index;
            if (! array_key_exists($old, $map)) {
                $paths = ProgressFiles::paths('entry', $row->id);
                PdpSkillCriterionProgress::query()->whereKey($row->id)->delete();
                ProgressFiles::remove($paths);
            } elseif ($map[$old] !== $old) {
                PdpSkillCriterionProgress::query()->whereKey($row->id)->update(['criterion_index' => $map[$old]]);
            }
        }
    }

    /**
     * @param  ?string  $criteriaBase  the criteria the form was opened with: when they
     *                                  changed since (another tab, a template sync), the
     *                                  `from` indexes no longer fit and the save is refused
     */
    public function updateSkill(PdpSkill $skill, array $data, ?string $criteriaBase = null): PdpSkill
    {
        $data = $this->cleanSkillData($data);

        return DB::transaction(function () use ($skill, $data, $criteriaBase) {
            // The stored row, locked: ticks and progress may change meanwhile
            $skill->setRawAttributes(PdpSkill::query()->lockForUpdate()->findOrFail($skill->id)->getAttributes(), true);
            $data = $this->withBlockedReason($data, $skill);

            $map = null;
            if (array_key_exists('criteria', $data)) {
                [$data['criteria'], $map] = $this->cleanCriteria($data['criteria']);
                if ($map !== null) {
                    if ($criteriaBase !== null && $this->texts($criteriaBase) !== $this->texts((string) $skill->criteria)) {
                        abort(409, 'The win criteria were changed meanwhile. Close the window and open the skill again.');
                    }
                    $data['criteria'] = $this->keepProgressState((string) $skill->criteria, $data['criteria'], $map);
                }
                $data = $this->statusFromCriteria($skill, $data);
            }
            // Manual override rules:
            // Mark as overridden ONLY when user changes structural/template fields
            // (skill name, description, why it matters, or criteria text/links).
            // Changing status/priority/eta/order should NOT block future template syncs.
            if (!empty($skill->template_skill_key)) {
                $shouldOverride = false;
                foreach (['skill','description','why','criteria'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $newVal = $data[$field];
                        // Criteria: only their texts and links come from the template, not ticks or comments
                        $changed = match ($field) {
                            'criteria' => $this->templatePart((string) $skill->criteria) !== $this->templatePart((string) $newVal),
                            // Compared as the form sends them: trimmed, empty = none
                            'skill', 'why' => trim((string) $skill->$field) !== trim((string) $newVal),
                            default => $skill->$field !== $newVal,
                        };
                        if ($changed) {
                            $shouldOverride = true;
                            break;
                        }
                    }
                }
                if ($shouldOverride) {
                    $data['is_manual_override'] = true;
                }
            }
            if ($map !== null) {
                $this->moveProgress($skill, $map);
            }
            return $this->skillRepo->update($skill, $data);
        });
    }

    /** Criterion texts, in order. */
    private function texts(string $raw): array
    {
        return array_column($this->parseCriteriaItems($raw), 'text');
    }

    /**
     * Ticks and comments are not edited in the form: a kept criterion takes them
     * from the stored one (a mentor may have ticked it while the form was open);
     * a new criterion starts open.
     *
     * @param  array<int,int>  $map  old index → new index
     */
    private function keepProgressState(string $stored, ?string $json, array $map): ?string
    {
        if ($json === null) {
            return null;
        }
        $old = $this->parseCriteriaItemsWithDone($stored);
        $fromOf = array_flip($map);
        $items = json_decode($json, true);
        foreach ($items as $j => &$it) {
            $prev = isset($fromOf[$j]) ? ($old[$fromOf[$j]] ?? null) : null;
            $it['done'] = (bool) ($prev['done'] ?? false);
            unset($it['comment']);
            if (! empty($prev['comment'])) {
                $it['comment'] = $prev['comment'];
            }
        }
        unset($it);

        return json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function deleteSkill(PdpSkill $skill): void
    {
        $this->skillRepo->delete($skill);
    }

    public function updateCriterionComment(PdpSkill $skill, int $index, ?string $comment): PdpSkill
    {
        $items = $this->parseCriteriaItemsWithDone((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);
        $items[$index]['comment'] = ($comment !== null && $comment !== '') ? $comment : null;
        $skill->criteria = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Editing a criterion comment is considered progress, not a structural change,
        // therefore do NOT mark as manual override.
        $skill->save();
        return $skill->refresh();
    }

    public function updateCriterionDone(PdpSkill $skill, int $index, bool $done): PdpSkill
    {
        $items = $this->parseCriteriaItemsWithDone((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);
        $items[$index]['done'] = (bool)$done;

        // Auto-update status from the criteria (only if there is at least one criterion):
        // all ticked → Done; an untick brings a Done skill back → In Progress. Blocked stays
        // until someone unblocks it, and a tick never takes a Done skill back.
        if (!empty($items) && $skill->status !== 'Blocked') {
            $allDone = ! in_array(false, array_map(fn ($it) => ! empty($it['done']), $items), true);
            if ($allDone) {
                $skill->status = 'Done';
            } elseif (! $done || $skill->status !== 'Done') {
                $skill->status = 'In Progress';
            }
        }

        $skill->criteria = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Toggling done is progress, not a structural change → do NOT set manual override.
        $skill->save();
        return $skill->refresh();
    }

    public function listProgress(PdpSkill $skill, int $index): array
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        $entries = $this->progressRepo->listBySkillAndIndexWithUser($skill->id, $index);

        return [
            'criterion' => $items[$index] ?? null,
            'entries' => $entries,
        ];
    }

    public function addProgress(PdpSkill $skill, int $index, int $userId, string $note): PdpSkillCriterionProgress
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        return $this->progressRepo->create($skill->id, $index, $userId, $note);
    }

    public function deleteProgress(PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry): void
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        if ($entry->pdp_skill_id !== $skill->id || $entry->criterion_index !== $index) {
            abort(403, 'Entry does not belong to the specified criterion');
        }
        // Read again under a lock: an approval that lands meanwhile keeps the entry
        DB::transaction(function () use ($entry) {
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            if (! $locked) {
                return;
            }
            if ($locked->status === 'approved' || $locked->approved) {
                abort(422, 'An approved entry can’t be deleted');
            }
            $this->progressRepo->delete($locked);
        });
    }

    public function approveProgress(PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry): PdpSkillCriterionProgress
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        if ($entry->pdp_skill_id !== $skill->id || $entry->criterion_index !== $index) {
            abort(403, 'Entry does not belong to the specified criterion');
        }

        // An approved entry closes its criterion: the checkbox is ticked
        return DB::transaction(function () use ($skill, $index, $entry) {
            // Read again under a lock: the owner may have deleted it or it may be approved already
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            abort_unless($locked, 404, 'The entry was deleted');
            abort_unless($locked->status === 'pending', 422, 'The entry is not waiting for approval');
            $approved = $this->progressRepo->approve($locked);
            $this->tickCriterionOnApproval($skill->fresh() ?? $skill, $index);

            return $approved;
        });
    }

    /**
     * Ticks a criterion after an approval. The skill status only moves forward:
     * Planned → In Progress, and Done once every criterion is ticked. It is never
     * lowered, and Blocked or Done chosen by hand stays as it is.
     */
    private function tickCriterionOnApproval(PdpSkill $skill, int $index): void
    {
        $items = $this->parseCriteriaItemsWithDone((string) ($skill->criteria ?? ''));
        if (! isset($items[$index])) {
            return;
        }
        if (empty($items[$index]['done'])) {
            $items[$index]['done'] = true;
            $skill->criteria = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $allDone = ! in_array(false, array_map(fn ($it) => ! empty($it['done']), $items), true);
        if ($skill->status !== 'Blocked' && $skill->status !== 'Done') {
            $skill->status = $allDone ? 'Done' : 'In Progress';
        }
        $skill->save();
    }

    public function setProgressCuratorComment(PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry, ?string $comment, ?int $byUserId = null): PdpSkillCriterionProgress
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        if ($entry->pdp_skill_id !== $skill->id || $entry->criterion_index !== $index) {
            abort(403, 'Entry does not belong to the specified criterion');
        }

        // Read again under a lock: another mentor may approve or return it meanwhile
        return DB::transaction(function () use ($entry, $comment, $byUserId) {
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            abort_unless($locked, 404, 'The entry was deleted');
            abort_unless($locked->status === 'pending', 422, 'The entry is not waiting for approval');

            return $this->progressRepo->setCuratorComment($locked, $comment, $byUserId);
        });
    }

    public function updateProgressNote(PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry, string $note): PdpSkillCriterionProgress
    {
        $items = $this->parseCriteriaItems((string)($skill->criteria ?? ''));
        $this->assertIndex($index, $items);

        if ($entry->pdp_skill_id !== $skill->id || $entry->criterion_index !== $index) {
            abort(403, 'Entry does not belong to the specified criterion');
        }
        if ($entry->approved) {
            abort(422, 'Approved entry cannot be edited');
        }

        return $this->progressRepo->updateNote($entry, $note);
    }

    /**
     * The annex: skills, their criteria and the approved entries (the document).
     * With $allEntries the Progress & Annex tab gets every entry with its status,
     * who returned it and why, plus the criterion links and its done state.
     */
    public function buildAnnex(Pdp $pdp, bool $allEntries = false): array
    {
        $skills = $this->skillRepo->getSkillsOrderedForAnnex($pdp);
        // One query for the whole PDP, grouped by skill and criterion
        $entries = $this->progressRepo->entriesForSkills($skills->pluck('id')->all(), ! $allEntries)
            ->groupBy(fn ($e) => $e->pdp_skill_id.':'.$e->criterion_index);
        $out = [];
        foreach ($skills as $s) {
            $items = $this->parseCriteriaItems((string)($s->criteria ?? ''));
            $criteria = [];
            foreach ($items as $i => $item) {
                $criteria[] = [
                    'index' => $i,
                    'text' => $item['text'] ?? '',
                    'comment' => $item['comment'] ?? null,
                    'done' => (bool) ($item['done'] ?? false),
                    'links' => $item['links'] ?? [],
                    'entries' => ($entries->get($s->id.':'.$i) ?? collect())->values(),
                ];
            }
            $out[] = [
                'id' => $s->id,
                'skill' => $s->skill,
                'description' => $s->description,
                'why' => $s->why,
                'criteria' => $criteria,
                'priority' => $s->priority,
                'eta' => $s->eta,
                'status' => $s->status,
            ];
        }

        return [
            'pdp' => $pdp->only(['id','title','description','priority','eta','status']),
            'skills' => $out,
        ];
    }

    /** Files of the listed entries, by entry id (the mentor sees them before deciding) */
    private function filesOf($rows): \Illuminate\Support\Collection
    {
        $ids = collect($rows)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $ids
            ? \App\Models\PdpProgressFile::query()->whereIn('progress_id', $ids)->orderBy('id')->get()->groupBy('progress_id')
            : collect();
    }

    public function pendingApprovals(int $curatorUserId): array
    {
        $rows = $this->progressRepo->pendingApprovalsForCurator($curatorUserId);
        $files = $this->filesOf($rows);

        $out = [];
        foreach ($rows as $row) {
            $items = $this->parseCriteriaItems((string)($row->criteria ?? ''));
            $idx = (int)$row->criterion_index;
            // A removed criterion: nothing to approve (the counts leave it out too)
            if ($idx < 0 || $idx >= count($items)) {
                continue;
            }
            $criterionText = (string)($items[$idx]['text'] ?? '');

            $out[] = [
                'id' => (int)$row->id,
                'pdp' => [
                    'id' => (int)$row->pdp_id,
                    'title' => (string)$row->pdp_title,
                ],
                'skill' => [
                    'id' => (int)$row->skill_id,
                    'name' => (string)$row->skill,
                ],
                'criterion' => [
                    'index' => $idx,
                    'text' => $criterionText,
                ],
                'note' => (string)$row->note,
                'files' => $files->get((int) $row->id, collect())->values(),
                // Stored in UTC: sent with the zone, or the browser reads it as local time
                'created_at' => $row->created_at ? Carbon::parse((string) $row->created_at, 'UTC')->toIso8601String() : null,
                'owner' => [
                    'id' => (int)($row->owner_id ?? 0),
                    'name' => $row->owner_name,
                    'email' => $row->owner_email,
                ],
            ];
        }

        return $out;
    }

    public function pendingApprovalsForMentee(int $curatorUserId, int $menteeUserId): array
    {
        $rows = $this->progressRepo->pendingApprovalsForCuratorAndMentee($curatorUserId, $menteeUserId);
        $files = $this->filesOf($rows);

        $out = [];
        foreach ($rows as $row) {
            $items = $this->parseCriteriaItems((string)($row->criteria ?? ''));
            $idx = (int)$row->criterion_index;
            // A removed criterion: nothing to approve (the counts leave it out too)
            if ($idx < 0 || $idx >= count($items)) {
                continue;
            }
            $criterionText = (string)($items[$idx]['text'] ?? '');

            $out[] = [
                'id' => (int)$row->id,
                'pdp' => [
                    'id' => (int)$row->pdp_id,
                    'title' => (string)$row->pdp_title,
                ],
                'skill' => [
                    'id' => (int)$row->skill_id,
                    'name' => (string)$row->skill,
                ],
                'criterion' => [
                    'index' => $idx,
                    'text' => $criterionText,
                ],
                'note' => (string)$row->note,
                'files' => $files->get((int) $row->id, collect())->values(),
                // Stored in UTC: sent with the zone, or the browser reads it as local time
                'created_at' => $row->created_at ? Carbon::parse((string) $row->created_at, 'UTC')->toIso8601String() : null,
                'owner' => [
                    'id' => (int)($row->owner_id ?? 0),
                    'name' => $row->owner_name,
                    'email' => $row->owner_email,
                ],
            ];
        }

        return $out;
    }

    public function buildSummary(Pdp $pdp): array
    {
        $skills = $this->skillRepo->getSkillsForSummary($pdp);
        $totalCriteria = 0;
        $doneAware = false;
        $doneCount = 0;
        $skillsOut = [];
        $skillCriteriaCounts = [];
        foreach ($skills as $s) {
            $items = $this->parseCriteriaItems((string)($s->criteria ?? ''));
            $skillTotal = count($items);
            $totalCriteria += $skillTotal;
            $skillCriteriaCounts[(int)$s->id] = (int)$skillTotal;

            $skillDoneAware = false;
            $skillDoneCount = 0;
            foreach ($items as $it) {
                if (array_key_exists('done', $it)) {
                    $doneAware = true;
                    $skillDoneAware = true;
                    if (!empty($it['done'])) { $skillDoneCount++; }
                }
            }

            if ($skillDoneAware) {
                $skillApproved = $skillDoneCount;
            } else {
                $skillApproved = $this->progressRepo->distinctApprovedCountBySkill((int)$s->id);
            }

            if ($skillDoneAware) { $doneCount += $skillDoneCount; }

            $skillsOut[] = [
                'id' => (int)$s->id,
                'skill' => (string)$s->skill,
                'totalCriteria' => (int)$skillTotal,
                'approvedCount' => (int)$skillApproved,
                'pendingCount' => max(0, (int)$skillTotal - (int)$skillApproved),
            ];
        }

        $approvedDistinct = $this->progressRepo->approvedDistinctCountByPdp((int)$pdp->id);

        if ($doneAware) {
            $approvedCount = (int)$doneCount;
        } else {
            $approvedCount = (int)$approvedDistinct;
        }
        $pendingCount = max(0, (int)$totalCriteria - $approvedCount);

        $tz = new \DateTimeZone(config('app.timezone', 'UTC'));
        $today = new \DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $start = (clone $today)->modify('-29 days');
        $endExclusive = (clone $today)->modify('+1 day');

        $rows = $this->progressRepo->approvedByPdpBetweenDates((int)$pdp->id, $start->format('Y-m-d 00:00:00'), $endExclusive->format('Y-m-d 00:00:00'));

        $map = [];
        foreach ($rows as $r) {
            $map[(string)$r->d] = (int)$r->c;
        }

        $wins = [];
        $cursor = clone $start;
        for ($i = 0; $i < 30; $i++) {
            $key = $cursor->format('Y-m-d');
            $wins[] = ['date' => $key, 'count' => $map[$key] ?? 0];
            $cursor->modify('+1 day');
        }


        return [
            'totalCriteria' => (int)$totalCriteria,
            'approvedCount' => $approvedCount,
            'pendingCount' => $pendingCount,
            'wins' => $wins,
            'skills' => $skillsOut,
        ];
    }

    // Parsing helpers
    public function parseCriteriaItems(string $raw): array
    {
        $items = [];
        try {
            $parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($parsed)) {
                foreach ($parsed as $it) {
                    if (is_string($it)) {
                        $items[] = ['text' => trim($it)];
                    } elseif (is_array($it)) {
                        $text = isset($it['text']) ? trim((string)$it['text']) : '';
                        if ($text !== '') {
                            $comment = isset($it['comment']) && trim((string)$it['comment']) !== '' ? (string)$it['comment'] : null;
                            $done = isset($it['done']) ? (bool)$it['done'] : null;
                            $row = ['text' => $text, 'comment' => $comment];
                            if ($done !== null) { $row['done'] = $done; }
                            $items[] = CriterionLinks::attach($row, $it['links'] ?? null);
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
                $items[] = ['text' => $t];
            }
        }
        return $items;
    }

    private function parseCriteriaItemsWithDone(string $raw): array
    {
        $items = [];
        try {
            $parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($parsed)) {
                foreach ($parsed as $it) {
                    if (is_string($it)) {
                        $items[] = ['text' => trim($it), 'done' => false];
                    } elseif (is_array($it)) {
                        $text = isset($it['text']) ? trim((string)$it['text']) : '';
                        if ($text !== '') {
                            $comment = isset($it['comment']) && trim((string)$it['comment']) !== '' ? (string)$it['comment'] : null;
                            $done = isset($it['done']) ? (bool)$it['done'] : false;
                            // Links stay with the criterion when its progress changes
                            $items[] = CriterionLinks::attach(['text' => $text, 'comment' => $comment, 'done' => $done], $it['links'] ?? null);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // legacy format or invalid JSON
        }
        if (empty($items)) {
            $parts = array_filter(array_map('trim', preg_split('/[\n,;]+/', $raw) ?: []));
            foreach ($parts as $t) {
                $items[] = ['text' => $t, 'done' => false];
            }
        }
        return $items;
    }

    private function assertIndex(int $index, array $items): void
    {
        if ($index < 0 || $index >= count($items)) {
            abort(422, 'Invalid criterion index');
        }
    }
}
