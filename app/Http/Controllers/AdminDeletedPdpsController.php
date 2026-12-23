<?php

namespace App\Http\Controllers;

use App\Models\Pdp;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Admin panel → Deleted: PDPs deleted with "Delete PDP", with who and why; restore. */
class AdminDeletedPdpsController extends Controller
{
    /** GET /admin/deleted-pdps.json — newest deletions first. */
    public function index(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(10, (int) $request->query('per_page', 20)));

        $query = Pdp::onlyTrashed()->where('is_draft', false);
        $total = (clone $query)->count();
        $rows = $query
            ->with(['user:id,name,email', 'deletedBy:id,name,email', 'curators:id,name,email'])
            ->withCount('skills')
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (Pdp $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'status' => $p->status,
                'owner' => $p->user?->only(['id', 'name', 'email']),
                'mentors' => $p->curators
                    ->sortBy(fn ($u) => mb_strtolower((string) ($u->name ?: $u->email)))
                    ->map(fn ($u) => $u->only(['id', 'name', 'email']))->values(),
                'deleted_at' => $p->deleted_at?->toIso8601String(),
                'deleted_by' => $p->deletedBy?->only(['id', 'name', 'email']),
                'reason' => Pdp::DELETE_REASONS[$p->delete_reason] ?? $p->delete_reason,
                'comment' => $p->delete_comment,
                'skills_count' => (int) $p->skills_count,
            ]);

        return response()->json([
            'data' => $rows,
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    /** POST /admin/deleted-pdps/{pdp}/restore.json — back for its owner and mentors, as it was. */
    public function restore(Request $request, Pdp $pdp)
    {
        $restored = DB::transaction(function () use ($pdp) {
            $fresh = Pdp::withTrashed()->lockForUpdate()->findOrFail($pdp->id);
            abort_unless($fresh->trashed(), Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is not deleted');
            $fresh->restore();
            $fresh->forceFill(['deleted_by_id' => null, 'delete_reason' => null, 'delete_comment' => null])->save();

            return $fresh;
        });
        // Back in the lists of its owner and mentors: they are told
        app(NotificationService::class)->pdpChanged(
            $restored,
            (int) $request->user()->id,
            'PDP restored',
            "An admin restored the deleted PDP “{$restored->title}”",
            "/pdps/{$restored->id}",
        );

        return response()->json(['status' => 'ok']);
    }
}
