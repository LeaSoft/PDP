<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminPdpsController extends Controller
{
    /**
     * GET /admin/pdps.json — every PDP of the company, drafts included
     * Filter: status (active|done|draft; none = all)
     * Fields: pdp_id, title, owner_name, mentor_names, status, is_draft, skills_count,
     * pending_entries_count
     */
    public function index(Request $request)
    {
        $status = strtolower((string) $request->query('status', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(10, (int) $request->query('per_page', 20)));
        $sortBy = $request->query('sort_by', 'pending_entries_count');
        $sortDir = strtolower($request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['title', 'owner_name', 'status', 'skills_count', 'pending_entries_count'];
        if (! in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'pending_entries_count';
        }

        // A draft's future owner is draft_owner_id (user_id is the one writing it;
        // a draft may have no owner yet)
        $ownerName = "CASE WHEN d.is_draft = 1 THEN udo.name ELSE COALESCE(uo.name, 'Deleted user') END";
        $base = DB::table('pdps as d')
            ->select([
                'd.id as pdp_id',
                'd.title',
                'd.status',
                'd.is_draft',
                'd.draft_mentor_ids',
                DB::raw("{$ownerName} as owner_name"),
                DB::raw('(SELECT COUNT(*) FROM pdp_skills s WHERE s.pdp_id = d.id) as skills_count'),
                DB::raw("(SELECT COUNT(*) FROM pdp_skill_criterion_progress p JOIN pdp_skills s ON s.id = p.pdp_skill_id WHERE s.pdp_id = d.id AND p.status = 'pending') as pending_entries_count"),
            ])
            ->leftJoin('users as uo', 'uo.id', '=', 'd.user_id')
            ->leftJoin('users as udo', 'udo.id', '=', 'd.draft_owner_id')
            ->whereNull('d.deleted_at');

        if ($status === 'active') {
            $base->where('d.is_draft', false)->where('d.status', '!=', 'Done');
        } elseif ($status === 'done') {
            $base->where('d.is_draft', false)->where('d.status', '=', 'Done');
        } elseif ($status === 'draft') {
            $base->where('d.is_draft', true);
        }

        $total = (clone $base)->count();

        $orderExpr = match ($sortBy) {
            'title' => 'd.title',
            'owner_name' => DB::raw($ownerName),
            'status' => 'd.status',
            'skills_count' => DB::raw('skills_count'),
            default => DB::raw('pending_entries_count'),
        };
        $found = $base
            ->orderBy($orderExpr, $sortDir)
            ->orderBy('d.id', $sortDir)
            ->forPage($page, $perPage)
            ->get();

        // Mentors: a published PDP's curators; a draft's chosen mentors
        $draftMentorIds = $found->where('is_draft', true)
            ->mapWithKeys(fn ($r) => [$r->pdp_id => array_map('intval', (array) (json_decode((string) $r->draft_mentor_ids, true) ?: []))]);
        $names = DB::table('users')
            ->whereIn('id', $draftMentorIds->flatten()->unique()->all())
            ->pluck('name', 'id');
        $curators = DB::table('pdp_curators as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.pdp_id', $found->where('is_draft', false)->pluck('pdp_id')->all())
            ->orderBy('u.name')
            ->get(['c.pdp_id', 'u.name'])
            ->groupBy('pdp_id')
            ->map(fn ($g) => $g->pluck('name')->all());

        $rows = $found->map(fn ($r) => [
            'pdp_id' => (int) $r->pdp_id,
            'title' => (string) $r->title,
            'owner_name' => $r->owner_name !== null ? (string) $r->owner_name : null,
            'mentor_names' => $r->is_draft
                ? collect($draftMentorIds[$r->pdp_id] ?? [])->map(fn ($id) => $names[$id] ?? null)->filter()->sortBy(fn ($n) => mb_strtolower($n))->values()->all()
                : ($curators[$r->pdp_id] ?? []),
            'status' => (string) $r->status,
            'is_draft' => (bool) $r->is_draft,
            'skills_count' => (int) $r->skills_count,
            'pending_entries_count' => (int) $r->pending_entries_count,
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
