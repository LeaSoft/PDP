<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Services\NotificationService;
use App\Services\PdpSkillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reminds a mentor of entries that have waited for their approval for more than STALE_DAYS
 * (the "waiting long" mark on Dashboard → My Mentees uses the same days). At most one
 * reminder per mentor in STALE_DAYS, so it comes about once a week while entries wait.
 */
class RemindWaitingApprovals extends Command
{
    public const STALE_DAYS = 7;

    protected $signature = 'pdp:remind-waiting-approvals';

    protected $description = 'Remind mentors of progress entries waiting for their approval for more than a week';

    public function handle(NotificationService $notifications, PdpSkillService $skills): int
    {
        $cutoff = now()->subDays(self::STALE_DAYS);

        // Waiting entries of published, open PDPs, with every mentor of the PDP but its owner
        $rows = DB::table('pdp_skill_criterion_progress as p')
            ->join('pdp_skills as s', 's.id', '=', 'p.pdp_skill_id')
            ->join('pdps as d', 'd.id', '=', 's.pdp_id')
            ->join('pdp_curators as c', 'c.pdp_id', '=', 'd.id')
            ->where('p.status', 'pending')
            ->where('p.created_at', '<', $cutoff)
            ->whereNull('d.deleted_at')
            ->where('d.is_draft', false)
            ->where('d.status', '!=', 'Done')
            ->whereColumn('c.user_id', '!=', 'd.user_id')
            ->get(['c.user_id as mentor_id', 'p.id', 'p.criterion_index', 's.criteria']);

        // Entries of a removed criterion don't count (as on the Dashboard)
        $byMentor = $rows
            ->filter(fn ($r) => (int) $r->criterion_index < count($skills->parseCriteriaItems((string) $r->criteria)))
            ->groupBy('mentor_id')
            ->map(fn ($g) => $g->pluck('id')->unique()->count());

        // A week minus half a day: next week's run, a few seconds earlier than this one, still reminds
        $remindedSince = now()->subDays(self::STALE_DAYS)->addHours(12);
        $sent = 0;
        foreach ($byMentor as $mentorId => $count) {
            $remindedLately = Notification::query()
                ->where('user_id', $mentorId)
                ->where('type', 'reminder')
                ->where('created_at', '>', $remindedSince)
                ->exists();
            if ($remindedLately) {
                continue;
            }
            $what = $count === 1 ? '1 progress entry has' : "{$count} progress entries have";
            $notifications->send(
                (int) $mentorId,
                'Entries waiting for you',
                "{$what} been waiting for your approval for more than ".self::STALE_DAYS.' days',
                'reminder',
                '/dashboard?tab=mentees',
            );
            $sent++;
        }

        $this->info("Reminded {$sent} mentor(s).");

        return self::SUCCESS;
    }
}
