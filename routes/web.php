<?php

use App\Http\Controllers\NotificationController;
use App\Models\Pdp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\PdpController;
use App\Http\Controllers\PdpProgressFileController;
use App\Http\Controllers\PdpSkillController;
use App\Http\Controllers\PdpProgressController;
use App\Http\Controllers\UserProfessionalLevelController;
use App\Http\Controllers\UserTourController;
use App\Http\Controllers\UserLevelsController;
use App\Http\Controllers\CuratorController;
use App\Http\Controllers\AdminDeletedPdpsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AdminDashboardController;
use Inertia\Inertia as InertiaFacade;
use App\Http\Controllers\AdminEntriesController;
use App\Http\Controllers\AdminCuratorsController;
use App\Http\Controllers\AdminActivityLogController;
use App\Http\Controllers\AdminImpersonationController;
use App\Http\Controllers\AdminUsersController;
use App\Http\Controllers\AdminPdpsController;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Welcome');
})->name('home');

Route::get('dashboard', function (Request $request) {
    $user = $request->user();

    return Inertia::render('Dashboard', [
        // Published and not deleted: a draft is not a plan yet, a deleted PDP is gone
        'hasOwnPdps' => Pdp::where('user_id', $user->id)->published()->exists(),
        'hasMenteePdps' => Pdp::whereHas('curators', fn ($q) => $q->where('users.id', $user->id))
            ->where('user_id', '!=', $user->id)->published()->exists(),
        // Drafts are kept for "Welcome" (someone with only drafts is not new)
        'hasDrafts' => Pdp::where('user_id', $user->id)->where('is_draft', true)->exists(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

// PDP list page
Route::get('pdps', function () {
    return Inertia::render('pdps/Index');
})->middleware(['auth', 'verified'])->name('pdps.index');

// PDP templates page
Route::get('pdps/new', function () {
    return Inertia::render('pdps/Create');
})->middleware(['auth', 'verified'])->name('pdps.create');

Route::get('pdps/templates', function () {
    return Inertia::render('pdps/Templates');
})->middleware(['auth', 'verified'])->name('pdps.templates');

// Create / Edit Skill Template pages (moderators)
Route::get('pdps/templates/new', [PdpController::class, 'createTemplatePage'])
    ->middleware(['auth', 'verified'])->name('pdps.templates.create');
Route::get('pdps/templates/{key}/edit', [PdpController::class, 'editTemplatePage'])
    ->where('key', 'db-[0-9]+')
    ->middleware(['auth', 'verified'])->name('pdps.templates.edit');

// A skill template's own page (read-only); "db-12", not "templates.json"
Route::get('pdps/templates/{key}', [PdpController::class, 'showTemplate'])
    ->where('key', 'db-[0-9]+')
    ->middleware(['auth', 'verified'])->name('pdps.templates.show');

// PDP page: one PDP with its Skills and Progress & Annex tabs.
// Access is checked by the JSON endpoints the page loads.
Route::get('pdps/{pdp}', function (int $pdp) {
    return Inertia::render('pdps/Index', ['pdpId' => $pdp]);
})->whereNumber('pdp')->middleware(['auth', 'verified'])->name('pdps.show');

// The Mentees List became the Mentees tab of the PDP List: old links and
// notifications land there
Route::get('curator/mentees', fn () => redirect('/pdps?tab=mentees'))
    ->middleware(['auth', 'verified'])->name('curator.mentees');

// JSON endpoints for PDPs and Skills (session-authenticated + CSRF)
// Allow selecting initial professional level BEFORE email verification
Route::middleware(['auth'])->group(function () {
    // User professional level (global, based on closed skills across all PDPs)
    // GET/POST are available for any authenticated (even unverified) user to set initial level right after registration
    Route::get('/profile/pro-level.json', [UserProfessionalLevelController::class, 'show']);
    Route::post('/profile/pro-level.json', [UserProfessionalLevelController::class, 'setSelf']);
    Route::post('/profile/tour-seen.json', [UserTourController::class, 'seen']);
});

Route::middleware(['auth', 'verified'])->group(function () {
    // PDPs
    Route::get('/pdps.json', [PdpController::class, 'index']);
    Route::get('/pdps.shared.json', [PdpController::class, 'shared']);
    Route::get('/pdps/templates.json', [PdpController::class, 'templates']);
    Route::post('/pdps/templates.json', [PdpController::class, 'createTemplate']);
    Route::put('/pdps/templates/{key}.json', [PdpController::class, 'updateTemplate']);
    Route::delete('/pdps/templates/{key}.json', [PdpController::class, 'deleteTemplate']);
    Route::post('/pdps/templates/{key}/assign.json', [PdpController::class, 'assignTemplate']);
    // Assign template skills into an existing PDP (compose PDP from skill templates)
    Route::post('/pdps/{pdp}/templates/{key}/assign.json', [PdpController::class, 'assignTemplateToPdp']);
    // "Add to My PDP": your active PDPs and the template's skills each already has
    Route::get('/pdps/templates/{key}/targets.json', [PdpController::class, 'templateTargets']);
    Route::post('/pdps.json', [PdpController::class, 'store']);
    Route::post('/pdps/{pdp}/publish.json', [PdpController::class, 'publish']);
    Route::post('/pdps/{pdp}/close.json', [PdpController::class, 'close']);
    Route::post('/pdps/{pdp}/reopen.json', [PdpController::class, 'reopen']);
    Route::post('/pdps/{pdp}/assign-curator.json', [PdpController::class, 'assignCurator']);
    Route::get('/pdps/{pdp}/curators.json', [PdpController::class, 'curators']);
    Route::delete('/pdps/{pdp}/curators/{user}.json', [PdpController::class, 'removeCurator']);
    Route::get('/pdps/{pdp}.json', [PdpController::class, 'show']);
    Route::get('/pdps/{pdp}/export.json', [PdpController::class, 'export']);
    Route::post('/pdps/{pdp}/transfer.json', [PdpController::class, 'transfer'])->middleware('throttle:10,1');
    Route::post('/pdps/import.json', [PdpController::class, 'import'])->middleware('throttle:10,1');
    Route::put('/pdps/{pdp}.json', [PdpController::class, 'update']);
    Route::delete('/pdps/{pdp}.json', [PdpController::class, 'destroy']);

    // Users search for assignment dropdown
    Route::get('/users.search.json', [PdpController::class, 'usersSearch']);

    // PDP Skills
    Route::get('/pdps/{pdp}/skills.json', [PdpSkillController::class, 'index']);
    Route::post('/pdps/{pdp}/skills.json', [PdpSkillController::class, 'store']);
    Route::put('/pdps/{pdp}/skills/{skill}.json', [PdpSkillController::class, 'update']);
    Route::patch('/pdps/{pdp}/skills/{skill}/criteria/{index}.json', [PdpSkillController::class, 'updateCriterionComment'])->whereNumber('index'); // legacy single comment support
    Route::patch('/pdps/{pdp}/skills/{skill}/criteria/{index}/done.json', [PdpSkillController::class, 'updateCriterionDone'])->whereNumber('index');
    Route::get('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress.json', [PdpSkillController::class, 'listProgress'])->whereNumber('index');
    Route::post('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress.json', [PdpSkillController::class, 'addProgress'])->whereNumber('index');
    Route::patch('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress/{entry}.json', [PdpSkillController::class, 'updateProgressNote'])->whereNumber('index')->whereNumber('entry');
    Route::patch('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress/{entry}/comment.json', [PdpSkillController::class, 'commentProgress'])->whereNumber('index')->whereNumber('entry');
    Route::post('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress/{entry}/approve.json', [PdpSkillController::class, 'approveProgress'])->whereNumber('index')->whereNumber('entry');
    Route::delete('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress/{entry}.json', [PdpSkillController::class, 'deleteProgress'])->whereNumber('index')->whereNumber('entry');
    // Images and files of a progress entry
    Route::post('/pdps/{pdp}/skills/{skill}/criteria/{index}/progress/{entry}/files.json', [PdpProgressFileController::class, 'store'])->whereNumber('index')->whereNumber('entry')->middleware('throttle:60,1');
    Route::get('/progress-files/{file}', [PdpProgressFileController::class, 'show'])->whereNumber('file')->name('progress-files.show');
    Route::get('/progress-files/{file}/view', [PdpProgressFileController::class, 'view'])->whereNumber('file');
    Route::delete('/progress-files/{file}.json', [PdpProgressFileController::class, 'destroy'])->whereNumber('file');

    // Annex JSON (document-like view)
    Route::get('/pdps/{pdp}/annex.json', [PdpSkillController::class, 'annex']);

    // Dashboard: pending approvals for current curator
    Route::get('/dashboard/pending-approvals.json', [PdpSkillController::class, 'pendingApprovals']);
    // Dashboard: PDP summary (KPI tiles + per-skill breakdown)
    Route::get('/dashboard/pdps/{pdp}/summary.json', [PdpSkillController::class, 'summary']);
    // Dashboard: My PDPs snapshot overview
    Route::get('/dashboard/pdps/overview.json', [PdpController::class, 'overview']);
    // Dashboard tabs: "My growth" and "My Mentees"
    Route::get('/dashboard/growth.json', [DashboardController::class, 'growth']);
    Route::get('/dashboard/mentees.json', [DashboardController::class, 'mentees']);

    // Curator: My Mentees
    Route::get('/curator/mentees.json', [CuratorController::class, 'mentees']);
    Route::get('/curator/mentees/{user}/pending-approvals.json', [CuratorController::class, 'menteePendingApprovals']);
    Route::get('/curator/mentees/pending-approvals/count.json', [CuratorController::class, 'pendingApprovalsCount']);

    // PDP progress by closed skills (Done)
    Route::get('/pdps/{pdp}/progress.json', [PdpProgressController::class, 'show']);

    // Moderator or Super Admin can adjust level for any user (keep verified requirement)
    Route::put('/users/{user}/pro-level.json', [UserProfessionalLevelController::class, 'setForUser']);
    // ...or set their current level by hand (Admin panel → Users)
    Route::put('/users/{user}/current-level.json', [UserProfessionalLevelController::class, 'setCurrentForUser']);
    Route::get('/users/levels', [UserLevelsController::class, 'page']);
    Route::get('/users/levels.json', [UserLevelsController::class, 'index']);

    Route::delete('/pdps/{pdp}/skills/{skill}.json', [PdpSkillController::class, 'destroy']);


    Route::get('/notifications.unread.json', [NotificationController::class, 'unread']);
    Route::get('/notifications.unread-count.json', [NotificationController::class, 'unreadCount']);
    Route::get('/notifications.json', [NotificationController::class, 'all']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Back from "Login as" (the session is the other user's, so not in the admin group)
Route::post('/login-as/stop', [AdminImpersonationController::class, 'stop'])->middleware('auth')->name('login-as.stop');

// Admin area (Super Admin only)
Route::prefix('admin')
    ->middleware(['auth', 'verified', 'super_admin'])
    ->group(function () {
        // Inertia page for Admin Dashboard
        Route::get('/', function () {
            return InertiaFacade::render('admin/Dashboard');
        })->name('admin.dashboard');

        // API endpoint for global overview metrics
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        // Drill-down pages (Inertia)
        Route::get('/entries', function () { return InertiaFacade::render('admin/AdminEntriesList'); });
        Route::get('/curators', function () { return InertiaFacade::render('admin/AdminCuratorsList'); });
        Route::get('/users', function () { return InertiaFacade::render('admin/AdminUsersList'); });
        Route::get('/pdps', function () { return InertiaFacade::render('admin/AdminPdpsList'); });
        Route::get('/logs', function () { return InertiaFacade::render('admin/AdminLogsList'); });
        Route::get('/deleted', function () { return InertiaFacade::render('admin/AdminDeletedPdpsList'); });
        Route::get('/deleted-pdps.json', [AdminDeletedPdpsController::class, 'index']);
        Route::post('/deleted-pdps/{pdp}/restore.json', [AdminDeletedPdpsController::class, 'restore'])->whereNumber('pdp')->withTrashed();
        Route::get('/logs.json', [AdminActivityLogController::class, 'index']);

        // Drill-down API endpoints (JSON)
        Route::get('/entries.json', [AdminEntriesController::class, 'index']);
        Route::get('/curators.json', [AdminCuratorsController::class, 'index']);
        Route::post('/curators/{user}/nudge.json', [AdminCuratorsController::class, 'nudge'])->whereNumber('user');
        Route::get('/users.json', [AdminUsersController::class, 'index']);
        Route::put('/users/{user}/roles.json', [AdminUsersController::class, 'updateRoles'])->whereNumber('user');
        Route::post('/users/{user}/login-as.json', [AdminImpersonationController::class, 'start'])->whereNumber('user');
        Route::get('/pdps.json', [AdminPdpsController::class, 'index']);
    });

// An unknown address: without this it is answered before the session starts, so a signed-in user
// would get the bare framework page. Here bootstrap/app.php shows it in the app layout (Error.vue).
// GET only: another method to an unknown address gets 405 (an ANY route would turn the 405 of a
// known address, e.g. PUT /settings/password, into 404).
Route::fallback(fn () => abort(404));
