<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Close PDP": who and when, the summary, read-only until reopened. */
class ClosePdpTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Helen']);
        $this->mentor = User::factory()->create(['name' => 'Oleh Shevchuk']);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Junior QA', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
    }

    private function close(User $who, ?string $summary = null)
    {
        return $this->actingAs($who)->postJson("/pdps/{$this->pdp->id}/close.json", ['summary' => $summary]);
    }

    public function test_a_mentor_closes_it_with_a_summary_and_both_see_who_and_when(): void
    {
        $this->close($this->mentor, '  All criteria met. Next plan: Middle QA.  ')->assertOk()
            ->assertJsonPath('status', 'Done')
            ->assertJsonPath('closed_by.name', 'Oleh Shevchuk')
            ->assertJsonPath('close_summary', 'All criteria met. Next plan: Middle QA.');
        $this->assertNotNull($this->pdp->fresh()->closed_at);

        $this->actingAs($this->owner)->getJson('/pdps.json')->assertOk()
            ->assertJsonPath('0.closed_by.name', 'Oleh Shevchuk')
            ->assertJsonPath('0.close_summary', 'All criteria met. Next plan: Middle QA.');
        $this->actingAs($this->mentor)->getJson('/pdps.shared.json')->assertOk()
            ->assertJsonPath('0.closed_by.name', 'Oleh Shevchuk');
    }

    public function test_the_owner_closes_without_a_summary(): void
    {
        $this->close($this->owner)->assertOk()->assertJsonPath('close_summary', null);
        $this->assertSame($this->owner->id, (int) $this->pdp->fresh()->closed_by_id);
    }

    public function test_what_can_not_be_closed(): void
    {
        $this->close(User::factory()->create())->assertForbidden();
        $this->close($this->owner, str_repeat('a', 1001))->assertStatus(422);

        $this->close($this->owner)->assertOk();
        $this->close($this->mentor)->assertStatus(422); // already closed

        $draft = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Draft', 'priority' => 'Low', 'status' => 'Planned', 'is_draft' => true]);
        $this->actingAs($this->owner)->postJson("/pdps/{$draft->id}/close.json")->assertStatus(422);
    }

    public function test_closing_goes_through_close_pdp_and_a_closed_pdp_is_read_only(): void
    {
        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}.json", ['status' => 'Done'])->assertStatus(422);
        $this->actingAs($this->owner)->postJson('/pdps.json', ['title' => 'New', 'priority' => 'Low', 'status' => 'Done'])->assertStatus(422);

        $this->close($this->owner)->assertOk();
        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}.json", ['title' => 'Changed'])->assertStatus(422);
        $this->assertSame('Junior QA', $this->pdp->fresh()->title);
    }

    public function test_an_old_done_draft_stays_editable_and_an_import_comes_back_open(): void
    {
        $draft = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Old draft', 'priority' => 'Low', 'status' => 'Done', 'is_draft' => true]);
        $this->actingAs($this->owner)->putJson("/pdps/{$draft->id}.json", ['title' => 'Old draft, edited', 'status' => 'Done'])->assertOk();
        $this->actingAs($this->owner)->postJson("/pdps/{$draft->id}/skills.json", ['skill' => 'Draft skill', 'priority' => 'Low', 'status' => 'Planned'])->assertCreated();
        $this->actingAs($this->owner)->postJson("/pdps/{$draft->id}/reopen.json")->assertStatus(422); // a draft is not closed

        $res = $this->actingAs($this->owner)->postJson('/pdps/import.json', [
            'pdp' => ['title' => 'Exported closed', 'priority' => 'Low', 'status' => 'Done'],
            'skills' => [],
        ])->assertSuccessful();
        $this->assertSame('In Progress', Pdp::query()->where('title', 'Exported closed')->value('status'));
    }

    public function test_skills_criteria_progress_and_mentors_wait_for_reopening(): void
    {
        $skill = PdpSkill::create(['pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'criteria' => "- Built a collection\n- Wrote checks", 'priority' => 'High', 'status' => 'In Progress']);
        $this->close($this->owner)->assertOk();
        $base = "/pdps/{$this->pdp->id}/skills";

        $this->actingAs($this->owner)->postJson("$base.json", ['skill' => 'New', 'priority' => 'Low', 'status' => 'Planned'])->assertStatus(422);
        $this->actingAs($this->mentor)->putJson("$base/{$skill->id}.json", ['skill' => 'Renamed'])->assertStatus(422);
        $this->actingAs($this->owner)->patchJson("$base/{$skill->id}/criteria/0/done.json", ['done' => true])->assertStatus(422);
        $this->actingAs($this->owner)->patchJson("$base/{$skill->id}/criteria/0.json", ['comment' => 'x'])->assertStatus(422);
        $this->actingAs($this->owner)->postJson("$base/{$skill->id}/criteria/0/progress.json", ['note' => 'Did it'])->assertStatus(422);
        $this->actingAs($this->owner)->deleteJson("$base/{$skill->id}.json")->assertStatus(422);
        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/assign-curator.json", ['email' => User::factory()->create()->email])->assertStatus(422);
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}/curators/{$this->mentor->id}.json")->assertStatus(422);
        $this->assertSame('API Testing', $skill->fresh()->skill);
        $this->assertTrue($this->pdp->curators()->whereKey($this->mentor->id)->exists());

        // Reopened, it can be changed again
        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/reopen.json")->assertOk();
        $this->actingAs($this->owner)->postJson("$base/{$skill->id}/criteria/0/progress.json", ['note' => 'Did it'])->assertCreated();
        $this->actingAs($this->mentor)->putJson("$base/{$skill->id}.json", ['skill' => 'Renamed'])->assertOk();
    }

    public function test_reopening_clears_the_closing(): void
    {
        $this->close($this->owner, 'Done for now')->assertOk();
        $this->actingAs(User::factory()->create())->postJson("/pdps/{$this->pdp->id}/reopen.json")->assertForbidden();

        $this->actingAs($this->mentor)->postJson("/pdps/{$this->pdp->id}/reopen.json")->assertOk()
            ->assertJsonPath('status', 'In Progress');
        $fresh = $this->pdp->fresh();
        $this->assertNull($fresh->closed_at);
        $this->assertNull($fresh->closed_by_id);
        $this->assertNull($fresh->close_summary);

        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/reopen.json")->assertStatus(422); // not closed
    }
}
