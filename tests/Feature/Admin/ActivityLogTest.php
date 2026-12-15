<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The activity log: who approved / returned what, and admins acting via "Log in as". */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['super_admin' => true, 'email' => 'boss@leasoft.org']);
        $this->owner = User::factory()->create(['email' => 'owner@leasoft.org']);
        $this->mentor = User::factory()->create(['email' => 'mentor@leasoft.org']);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Growth', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B']]),
        ]);
    }

    private function entry(string $note): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $this->owner->id, 'note' => $note, 'status' => 'pending',
        ]);
    }

    private function base(): string
    {
        return "/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0";
    }

    public function test_approvals_and_returns_name_who_did_them(): void
    {
        $a = $this->entry('Wrote tests');
        $b = $this->entry('Read a book');
        $this->actingAs($this->mentor)->postJson($this->base()."/progress/{$a->id}/approve.json")->assertOk();
        $this->actingAs($this->mentor)->patchJson($this->base()."/progress/{$b->id}/comment.json", ['comment' => 'Add a link'])->assertOk();

        $logs = ActivityLog::query()->orderBy('id')->get();
        $this->assertSame(['Approved a progress entry', 'Returned a progress entry'], $logs->pluck('description')->all());
        $this->assertSame('mentor@leasoft.org', $logs[0]->user_email);
        $this->assertNull($logs[0]->impersonator_email);
        $this->assertStringContainsString('PDP “Growth” of owner@leasoft.org', $logs[0]->details);
        $this->assertStringContainsString('entry “Wrote tests”', $logs[0]->details);
        $this->assertStringContainsString('reason “Add a link”', $logs[1]->details);
    }

    public function test_an_admin_acting_as_someone_is_on_the_row(): void
    {
        $e = $this->entry('Wrote tests');
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->mentor->id}/login-as.json")->assertOk();
        $this->postJson($this->base()."/progress/{$e->id}/approve.json")->assertOk();
        $this->post('/login-as/stop')->assertRedirect();

        $logs = ActivityLog::query()->orderBy('id')->get(['user_email', 'impersonator_email', 'description', 'details']);
        $this->assertSame(
            [
                ['boss@leasoft.org', null, 'Logged in as another user'],
                ['mentor@leasoft.org', 'boss@leasoft.org', 'Approved a progress entry'],
                ['mentor@leasoft.org', 'boss@leasoft.org', 'Went back to own account'],
            ],
            $logs->map(fn ($l) => [$l->user_email, $l->impersonator_email, $l->description])->all(),
        );
        $this->assertStringContainsString('user mentor@leasoft.org', $logs[0]->details);

        // The page finds them by either email, and "Only Log in as" keeps just these
        $this->actingAs($this->admin)->getJson('/admin/logs.json?email=boss')->assertJsonPath('meta.total', 3);
        $this->getJson('/admin/logs.json?login_as=1')->assertJsonPath('meta.total', 3);
        $this->getJson('/admin/logs.json?action=Approved a progress entry')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.impersonator_email', 'boss@leasoft.org');
    }

    public function test_reading_failures_and_seen_marks_are_not_logged(): void
    {
        $this->actingAs($this->owner)->getJson("/pdps/{$this->pdp->id}/skills.json")->assertOk();
        $this->actingAs($this->owner)->postJson('/profile/tour-seen.json')->assertOk();
        // The owner can't approve: refused, so nothing happened
        $e = $this->entry('x');
        $this->actingAs($this->owner)->postJson($this->base()."/progress/{$e->id}/approve.json")->assertForbidden();

        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_a_deleted_account_and_a_refused_one_are_told_apart(): void
    {
        // The only admin can't delete themself: sent back with an error, nothing logged
        $this->actingAs($this->admin)->delete('/settings')->assertRedirect();
        $this->assertSame(0, ActivityLog::query()->where('description', 'Deleted the account')->count());

        $this->actingAs($this->owner)->delete('/settings')->assertRedirect();
        $row = ActivityLog::query()->where('description', 'Deleted the account')->sole();
        $this->assertSame('owner@leasoft.org', $row->user_email);
        $this->assertNull($row->user_id);
    }

    public function test_only_super_admins_see_the_log(): void
    {
        $this->actingAs($this->mentor)->getJson('/admin/logs.json')->assertForbidden();
        $this->actingAs($this->mentor)->get('/admin/logs')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/logs')->assertOk();
    }

    public function test_rows_older_than_two_months_are_removed(): void
    {
        $old = ActivityLog::create(['user_email' => 'a@x', 'action' => 'x', 'description' => 'Old']);
        $old->forceFill(['created_at' => now()->subMonths(2)->subDay()])->save();
        $recent = ActivityLog::create(['user_email' => 'a@x', 'action' => 'x', 'description' => 'Recent']);
        $recent->forceFill(['created_at' => now()->subMonths(2)->addDay()])->save();

        Artisan::call('model:prune', ['--model' => [ActivityLog::class]]);

        $this->assertSame(['Recent'], ActivityLog::query()->pluck('description')->all());
    }
}
