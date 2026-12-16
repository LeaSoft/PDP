<?php

namespace App\Repositories;

use App\Models\PdpSkillCriterionProgress;
use Illuminate\Support\Collection as SupportCollection;

class PdpSkillCriterionProgressRepository
{
    public function listBySkillAndIndexWithUser(int $skillId, int $index)
    {
        return PdpSkillCriterionProgress::query()
            ->where('pdp_skill_id', $skillId)
            ->where('criterion_index', $index)
            ->with(['user:id,name,email', 'returnedBy:id,name', 'files'])
            ->orderBy('created_at')
            ->get();
    }

    /** Entries of these skills, oldest first; only approved ones for the annex document. */
    public function entriesForSkills(array $skillIds, bool $approvedOnly)
    {
        if (! $skillIds) {
            return collect();
        }

        return PdpSkillCriterionProgress::query()
            ->whereIn('pdp_skill_id', $skillIds)
            ->when($approvedOnly, fn ($q) => $q->where('approved', true))
            ->with(['user:id,name,email', 'returnedBy:id,name', 'files'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function create(int $skillId, int $index, int $userId, string $note): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skillId,
            'criterion_index' => $index,
            'user_id' => $userId,
            'note' => $note,
            'approved' => false,
        ]);
    }

    public function delete(PdpSkillCriterionProgress $entry): void
    {
        $entry->delete();
    }

    public function approve(PdpSkillCriterionProgress $entry): PdpSkillCriterionProgress
    {
        $entry->approved = true;
        $entry->status = 'approved';
        $entry->save();
        return $entry->fresh()->load(['user:id,name,email', 'returnedBy:id,name']);
    }

    public function setCuratorComment(PdpSkillCriterionProgress $entry, ?string $comment, ?int $byUserId = null): PdpSkillCriterionProgress
    {
        $entry->curator_comment = ($comment !== null && $comment !== '') ? $comment : null;
        // A comment returns the entry to the owner: who and when are shown with it
        if ($comment !== null && $comment !== '') {
            $entry->status = 'rejected';
            $entry->approved = false;
            $entry->returned_by = $byUserId;
            $entry->returned_at = now();
        }
        $entry->save();
        return $entry->fresh()->load(['user:id,name,email', 'returnedBy:id,name']);
    }

    public function updateNote(PdpSkillCriterionProgress $entry, string $note): PdpSkillCriterionProgress
    {
        $entry->note = $note;
        // Reset status to pending when user updates their note
        if ($entry->status === 'rejected') {
            $entry->status = 'pending';
        }
        $entry->save();
        return $entry->fresh()->load(['user:id,name,email', 'returnedBy:id,name']);
    }

    public function distinctApprovedCountBySkill(int $skillId): int
    {
        return (int) PdpSkillCriterionProgress::query()
            ->where('pdp_skill_id', $skillId)
            ->where('approved', true)
            ->distinct()
            ->get(['criterion_index'])
            ->count();
    }

    public function approvedDistinctCountByPdp(int $pdpId): int
    {
        return (int) PdpSkillCriterionProgress::query()
            ->join('pdp_skills', 'pdp_skills.id', '=', 'pdp_skill_criterion_progress.pdp_skill_id')
            ->where('pdp_skills.pdp_id', $pdpId)
            ->where('pdp_skill_criterion_progress.approved', true)
            ->distinct()
            ->get(['pdp_skill_criterion_progress.pdp_skill_id', 'pdp_skill_criterion_progress.criterion_index'])
            ->count();
    }

    public function approvedByPdpBetweenDates(int $pdpId, string $startInclusive, string $endExclusive)
    {
        return PdpSkillCriterionProgress::query()
            ->join('pdp_skills', 'pdp_skills.id', '=', 'pdp_skill_criterion_progress.pdp_skill_id')
            ->where('pdp_skills.pdp_id', $pdpId)
            ->where('pdp_skill_criterion_progress.approved', true)
            ->whereBetween('pdp_skill_criterion_progress.updated_at', [
                $startInclusive,
                $endExclusive,
            ])
            ->selectRaw('date(pdp_skill_criterion_progress.updated_at) as d, count(*) as c')
            ->groupBy('d')
            ->orderBy('d')
            ->get();
    }

    public function pendingApprovalsForCurator(int $curatorUserId)
    {
        return PdpSkillCriterionProgress::query()
            ->where('pdp_skill_criterion_progress.status', '=', 'pending')
            ->join('pdp_skills', 'pdp_skills.id', '=', 'pdp_skill_criterion_progress.pdp_skill_id')
            ->join('pdps', 'pdps.id', '=', 'pdp_skills.pdp_id')
            ->join('pdp_curators', function ($j) use ($curatorUserId) {
                $j->on('pdp_curators.pdp_id', '=', 'pdps.id')
                  ->where('pdp_curators.user_id', '=', $curatorUserId);
            })
            // A closed PDP is read-only: nothing there to approve or return (a deleted one is gone)
            ->where('pdps.status', '!=', 'Done')
            ->whereNull('pdps.deleted_at')
            ->leftJoin('users', 'users.id', '=', 'pdps.user_id')
            ->select([
                'pdp_skill_criterion_progress.id as id',
                'pdp_skill_criterion_progress.pdp_skill_id as skill_id',
                'pdp_skill_criterion_progress.criterion_index as criterion_index',
                'pdp_skill_criterion_progress.user_id as author_id',
                'pdp_skill_criterion_progress.note as note',
                'pdp_skill_criterion_progress.status as status',
                'pdp_skill_criterion_progress.curator_comment as curator_comment',
                'pdp_skill_criterion_progress.created_at as created_at',
                'pdp_skills.pdp_id as pdp_id',
                'pdp_skills.skill as skill',
                'pdp_skills.criteria as criteria',
                'pdps.title as pdp_title',
                'users.id as owner_id',
                'users.name as owner_name',
                'users.email as owner_email',
            ])
            ->orderBy('pdp_skill_criterion_progress.created_at')
            // No cap: the list must hold every entry the badge counts
            ->get();
    }

    public function pendingApprovalsForCuratorAndMentee(int $curatorUserId, int $menteeUserId)
    {
        return PdpSkillCriterionProgress::query()
            ->where('pdp_skill_criterion_progress.status', '=', 'pending')
            ->join('pdp_skills', 'pdp_skills.id', '=', 'pdp_skill_criterion_progress.pdp_skill_id')
            ->join('pdps', 'pdps.id', '=', 'pdp_skills.pdp_id')
            ->join('pdp_curators', function ($j) use ($curatorUserId) {
                $j->on('pdp_curators.pdp_id', '=', 'pdps.id')
                  ->where('pdp_curators.user_id', '=', $curatorUserId);
            })
            // A closed PDP is read-only: nothing there to approve or return (a deleted one is gone)
            ->where('pdps.status', '!=', 'Done')
            ->whereNull('pdps.deleted_at')
            ->leftJoin('users', 'users.id', '=', 'pdps.user_id')
            ->where('pdps.user_id', '=', $menteeUserId)
            ->select([
                'pdp_skill_criterion_progress.id as id',
                'pdp_skill_criterion_progress.pdp_skill_id as skill_id',
                'pdp_skill_criterion_progress.criterion_index as criterion_index',
                'pdp_skill_criterion_progress.user_id as author_id',
                'pdp_skill_criterion_progress.note as note',
                'pdp_skill_criterion_progress.status as status',
                'pdp_skill_criterion_progress.curator_comment as curator_comment',
                'pdp_skill_criterion_progress.created_at as created_at',
                'pdp_skills.pdp_id as pdp_id',
                'pdp_skills.skill as skill',
                'pdp_skills.criteria as criteria',
                'pdps.title as pdp_title',
                'users.id as owner_id',
                'users.name as owner_name',
                'users.email as owner_email',
            ])
            ->orderBy('pdp_skill_criterion_progress.created_at')
            ->limit(100)
            ->get();
    }
}
