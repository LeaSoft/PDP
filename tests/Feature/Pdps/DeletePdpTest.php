<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Delete PDP": a reason, hidden for everyone, restored by an admin. */
class DeletePdpTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private User $admin;

    private Pdp $pdp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Helen']);
        $this->mentor = User::factory()->create(['name' => 'Oleh Shevchuk']);
        $this->admin = User::factory()->create(['super_admin' => true]);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Middle QA', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        PdpSkill::create(['pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'criteria' => '- One', 'priority' => 'High', 'status' => 'In Progress']);
    }

    private function deletePdp(User $who, array $body)
    {
        return $this->actingAs($who)->deleteJson("/pdps/{$this->pdp->id}.json", $body);
    }

    public function test_a_reason_is_required_and_other_needs_a_comment(): void
    {
        $this->deletePdp($this->owner, [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->deletePdp($this->owner, ['reason' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->deletePdp($this->owner, ['reason' => 'other', 'comment' => '   '])->assertStatus(422)->assertJsonValidationErrors('comment');
        $this->deletePdp($this->owner, ['reason' => 'other', 'comment' => str_repeat('a', 501)])->assertStatus(422);
        $this->deletePdp($this->mentor, ['reason' => 'duplicate'])->assertForbidden();
        $this->assertNotSoftDeleted($this->pdp);
    }

    public function test_deleted_it_is_gone_for_owner_and_mentor_and_admins_see_why(): void
    {
        $this->deletePdp($this->owner, ['reason' => 'other', 'comment' => ' Created for Taras instead of Maksym. '])->assertNoContent();
        $this->assertSoftDeleted($this->pdp);
        $this->assertSame(1, PdpSkill::query()->where('pdp_id', $this->pdp->id)->count()); // kept for a restore

        $this->actingAs($this->owner)->getJson('/pdps.json')->assertOk()->assertJsonCount(0);
        $this->actingAs($this->mentor)->getJson('/pdps.shared.json')->assertOk()->assertJsonCount(0);
        $this->actingAs($this->owner)->getJson("/pdps/{$this->pdp->id}.json")->assertNotFound();
        $this->actingAs($this->mentor)->getJson("/pdps/{$this->pdp->id}/skills.json")->assertNotFound();

        $this->actingAs($this->owner)->getJson('/admin/deleted-pdps.json')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/admin/deleted-pdps.json')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Middle QA')
            ->assertJsonPath('data.0.reason', 'Other')
            ->assertJsonPath('data.0.comment', 'Created for Taras instead of Maksym.')
            ->assertJsonPath('data.0.deleted_by.name', 'Helen')
            ->assertJsonPath('data.0.owner.name', 'Helen')
            ->assertJsonPath('data.0.skills_count', 1)
            ->assertJsonPath('data.0.mentors.0.id', $this->mentor->id);
    }

    public function test_an_admin_restores_it_as_it_was(): void
    {
        $this->deletePdp($this->owner, ['reason' => 'wrong_person'])->assertNoContent();
        $this->actingAs($this->owner)->postJson("/admin/deleted-pdps/{$this->pdp->id}/restore.json")->assertForbidden();

        $this->actingAs($this->admin)->postJson("/admin/deleted-pdps/{$this->pdp->id}/restore.json")->assertOk();
        $fresh = $this->pdp->fresh();
        $this->assertNull($fresh->deleted_at);
        $this->assertNull($fresh->delete_reason);
        $this->actingAs($this->mentor)->getJson('/pdps.shared.json')->assertOk()->assertJsonPath('0.id', $this->pdp->id);
        $this->actingAs($this->admin)->postJson("/admin/deleted-pdps/{$this->pdp->id}/restore.json")->assertStatus(422);
    }

    public function test_a_draft_goes_for_good_without_a_reason(): void
    {
        $draft = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Draft', 'priority' => 'Low', 'status' => 'Planned', 'is_draft' => true]);
        $this->actingAs($this->owner)->deleteJson("/pdps/{$draft->id}.json")->assertNoContent();
        $this->assertNull(Pdp::withTrashed()->find($draft->id));
    }
}
