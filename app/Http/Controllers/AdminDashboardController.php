<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    /**
     * Global Overview Dashboard metrics (Super Admin only)
     */
    public function index(Request $request)
    {
        $now = now();
        $days7Ago = $now->copy()->subDays(7);

        // Users
        $totalUsers = DB::table('users')->count();
        $activeUsersLast7 = DB::table('pdp_skill_criterion_progress as p')
            ->join('pdp_skills as s', 's.id', '=', 'p.pdp_skill_id')
            ->join('pdps as d', 'd.id', '=', 's.pdp_id')
            ->whereNull('d.deleted_at')
            ->where('p.created_at', '>=', $days7Ago)
            ->distinct('p.user_id')
            ->count('p.user_id');

        // PDPs
        // Deleted PDPs (Admin panel → Deleted) are not counted anywhere here
        // Every PDP, drafts included, as in Admin panel → PDPs → All
        $totalPdps = DB::table('pdps')->whereNull('deleted_at')->count();
        // Consider PDP "active" when not finalized (status != 'Done')
        $activePdps = DB::table('pdps')->where('is_draft', false)->whereNull('deleted_at')->where('status', '!=', 'Done')->count();
        // Closed with "Close PDP" (status Done)
        $completedPdps = DB::table('pdps')->where('is_draft', false)->whereNull('deleted_at')->where('status', 'Done')->count();
        // Admin panel → Deleted (a deleted draft is gone for good, so it is not here)
        $deletedPdps = DB::table('pdps')->where('is_draft', false)->whereNotNull('deleted_at')->count();

        // Entries (progress entries)
        $pendingOnLivePdps = fn () => DB::table('pdp_skill_criterion_progress as p')
            ->join('pdp_skills as s', 's.id', '=', 'p.pdp_skill_id')
            ->join('pdps as d', 'd.id', '=', 's.pdp_id')
            ->whereNull('d.deleted_at')
            ->where('p.status', '=', 'pending');
        $totalPendingEntries = $pendingOnLivePdps()->count();

        $pendingEntriesOver7Days = $pendingOnLivePdps()
            ->where('p.created_at', '<', $days7Ago)
            ->count();

        // Curators
        $totalCurators = DB::table('pdp_curators as c')
            ->join('pdps as d', 'd.id', '=', 'c.pdp_id')
            ->whereNull('d.deleted_at')
            ->distinct('c.user_id')
            ->count('c.user_id');

        $threshold = (int) (env('ADMIN_OVERLOADED_THRESHOLD', 20));
        // Important: when using groupBy() + count() Laravel wraps the query as a subselect "select * from (...) as temp"
        // which can trigger MySQL error "Duplicate column name 'id'" due to multiple joined id columns.
        // To avoid that, select only the grouping key and count rows in PHP.
        $overloadedCurators = DB::table('pdp_skill_criterion_progress as p')
            ->join('pdp_skills as s', 's.id', '=', 'p.pdp_skill_id')
            ->join('pdps as d', 'd.id', '=', 's.pdp_id')
            ->join('pdp_curators as c', 'c.pdp_id', '=', 'd.id')
            ->whereNull('d.deleted_at')
            ->where('p.status', '=', 'pending')
            ->select('c.user_id')
            ->groupBy('c.user_id')
            ->havingRaw('COUNT(*) > ?', [$threshold])
            ->get()
            ->count();

        return response()->json([
            'users' => [
                'total' => (int) $totalUsers,
                'active_last_7_days' => (int) $activeUsersLast7,
            ],
            'pdps' => [
                'total' => (int) $totalPdps,
                'active' => (int) $activePdps,
                'completed' => (int) $completedPdps,
                'deleted' => (int) $deletedPdps,
            ],
            'entries' => [
                'pending' => (int) $totalPendingEntries,
                'pending_over_7_days' => (int) $pendingEntriesOver7Days,
            ],
            'curators' => [
                'total' => (int) $totalCurators,
                'overloaded' => (int) $overloadedCurators,
            ],
        ]);
    }
}
