<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

/** GET /admin/logs.json — who did what, newest first, with filters. */
class AdminActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(10, (int) $request->query('per_page', 50)));
        $email = trim((string) $request->query('email', ''));
        $action = (string) $request->query('action', '');

        $query = ActivityLog::query()
            ->when($email !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('user_email', 'like', '%'.addcslashes($email, '%_\\').'%')
                ->orWhere('impersonator_email', 'like', '%'.addcslashes($email, '%_\\').'%')))
            ->when($action !== '', fn ($q) => $q->where('description', $action))
            ->when($request->boolean('login_as'), fn ($q) => $q->where(fn ($w) => $w
                ->whereNotNull('impersonator_id')
                ->orWhereNotNull('impersonator_email')
                ->orWhere('action', 'AdminImpersonationController@start')));

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('id')->forPage($page, $perPage)->get([
            'id', 'created_at', 'user_email', 'impersonator_email', 'action', 'description', 'details',
        ]);

        return response()->json([
            'data' => $rows,
            'actions' => ActivityLog::query()->distinct()->orderBy('description')->pluck('description'),
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'keep_months' => ActivityLog::KEEP_MONTHS],
        ]);
    }
}
