<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminEntriesController extends Controller
{
    /**
     * GET /admin/entries.json — list progress entries with filters & pagination
     * Filters: status (pending/approved/rejected), older_than (days), curator_id (optional)
     * Returns: entry_id, user_name, pdp_title, skill_name, status, days_pending
     * (waiting entries only), mentor_names (the one who returned it, else the PDP's mentors)
     */
    public function index(Request $request)
    {
        $status = $request->string('status')->lower()->value();
        $olderThan = (int) $request->query('older_than', 0);
        $curatorId = (int) $request->query('curator_id', 0);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(10, (int) $request->query('per_page', 20)));
        $sortBy = $request->query('sort_by', 'created_at');
        $sortDir = strtolower($request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSort = ['created_at', 'status', 'days_pending', 'user_name', 'pdp_title'];
        if (! in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'created_at';
        }

        $query = DB::table('pdp_skill_criterion_progress as p')
            ->select([
                'p.id as entry_id',
                DB::raw("COALESCE(u.name, 'Deleted user') as user_name"),
                'd.id as pdp_id',
                'd.title as pdp_title',
                's.skill as skill_name',
                'p.status',
                'p.created_at',
                'rb.name as returned_by_name',
            ])
            ->join('pdp_skills as s', 's.id', '=', 'p.pdp_skill_id')
            ->join('pdps as d', 'd.id', '=', 's.pdp_id')
            ->whereNull('d.deleted_at')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('users as rb', 'rb.id', '=', 'p.returned_by');

        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('p.status', '=', $status);
        }
        if ($olderThan > 0) {
            $query->where('p.created_at', '<', now()->subDays($olderThan));
        }
        if ($curatorId > 0) {
            $query->whereExists(fn ($q) => $q->from('pdp_curators as c')
                ->whereColumn('c.pdp_id', 'd.id')
                ->where('c.user_id', $curatorId));
        }

        // Sorting. Days pending: waiting entries first, the longest waiting on top
        // for "desc"; the rest have no days pending and come after, newest first.
        if ($sortBy === 'days_pending') {
            $oldest = $sortDir === 'desc' ? 'asc' : 'desc';
            $query->orderByRaw("CASE WHEN p.status = 'pending' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN p.status = 'pending' THEN p.created_at END {$oldest}")
                ->orderBy('p.created_at', 'desc')
                ->orderBy('p.id', 'desc');
        } elseif ($sortBy === 'user_name') {
            $query->orderBy(DB::raw("COALESCE(u.name, 'Deleted user')"), $sortDir);
        } elseif ($sortBy === 'pdp_title') {
            $query->orderBy('d.title', $sortDir);
        } else {
            $query->orderBy($sortBy === 'status' ? 'p.status' : 'p.created_at', $sortDir);
        }
        if ($sortBy !== 'days_pending') {
            $query->orderBy('p.id', $sortDir);
        }

        $total = (clone $query)->count('p.id');
        $found = $query->forPage($page, $perPage)->get();

        // Every mentor of each PDP on the page (not just the first one)
        $mentors = DB::table('pdp_curators as c')
            ->join('users as cu', 'cu.id', '=', 'c.user_id')
            ->whereIn('c.pdp_id', $found->pluck('pdp_id')->unique()->all())
            ->orderBy('cu.name')
            ->get(['c.pdp_id', 'cu.name'])
            ->groupBy('pdp_id')
            ->map(fn ($g) => $g->pluck('name')->all());

        $rows = $found->map(fn ($r) => [
            'entry_id' => (int) $r->entry_id,
            'user_name' => $r->user_name,
            'pdp_title' => $r->pdp_title,
            'skill_name' => $r->skill_name,
            'status' => $r->status,
            'days_pending' => $r->status === 'pending' && $r->created_at
                ? (int) Carbon::parse($r->created_at)->diffInDays(now())
                : null,
            // Returned: the mentor who returned it; otherwise the PDP's mentors
            // (with the mentor filter on, the PDP's mentors, so the filtered one is there)
            'mentor_names' => $r->status === 'rejected' && $r->returned_by_name && $curatorId === 0
                ? [$r->returned_by_name]
                : ($mentors[$r->pdp_id] ?? []),
        ]);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => (int) $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }
}
