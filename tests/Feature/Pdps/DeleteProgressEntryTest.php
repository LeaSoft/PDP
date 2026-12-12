<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The owner deletes only their own entries that are not approved yet. */
class DeleteProgressEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->mentor = User::factory()->create();
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A']]),
        ]);
    }

    private function entry(string $status, ?int $userId = null): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $userId ?? $this->owner->id,
            'note' => 'n', 'status' => $status, 'approved' => $status === 'approved',
        ]);
    }

    private function deleteEntry(User $as, PdpSkillCriterionProgress $e)
    {
        return $this->actingAs($as)->deleteJson("/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$e->id}.json");
    }

    public function test_the_owner_deletes_an_entry_waiting_for_approval_or_returned(): void
    {
        $pending = $this->entry('pending');
        $returned = $this->entry('rejected');
        $this->deleteEntry($this->owner, $pending)->assertNoContent();
        $this->deleteEntry($this->owner, $returned)->assertNoContent();
        $this->assertDatabaseCount('pdp_skill_criterion_progress', 0);
    }

    public function test_an_approved_entry_stays(): void
    {
        $approved = $this->entry('approved');
        $this->deleteEntry($this->owner, $approved)->assertStatus(422);
        $this->assertModelExists($approved);
    }

    public function test_an_entry_approved_after_the_page_loaded_is_not_deleted(): void
    {
        $e = $this->entry('pending');
        // The mentor approved it after the owner's page showed it as pending
        PdpSkillCriterionProgress::query()->whereKey($e->id)->update(['status' => 'approved', 'approved' => true]);
        $this->deleteEntry($this->owner, $e)->assertStatus(422);
        $this->assertModelExists($e);

        // And a deleted entry can't be approved
        $gone = $this->entry('pending');
        $this->deleteEntry($this->owner, $gone)->assertNoContent();
        $this->actingAs($this->mentor)
            ->postJson("/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$gone->id}/approve.json")
            ->assertNotFound();
    }

    public function test_editing_the_note_follows_the_same_rules(): void
    {
        $e = $this->entry('rejected');
        $url = "/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$e->id}.json";
        $this->actingAs($this->owner)->patchJson($url, ['note' => 'fixed'])->assertOk();
        $this->pdp->update(['status' => 'Done']);
        $this->actingAs($this->owner)->patchJson($url, ['note' => 'again'])->assertStatus(422);
        $this->assertSame('fixed', $e->fresh()->note);
    }

    public function test_only_the_owner_and_only_on_an_open_pdp(): void
    {
        $e = $this->entry('pending');
        $this->deleteEntry($this->mentor, $e)->assertForbidden();
        // An entry someone else wrote (e.g. before the PDP changed hands) isn't yours to delete
        $this->deleteEntry($this->owner, $this->entry('pending', $this->mentor->id))->assertForbidden();

        $this->pdp->update(['status' => 'Done']);
        $this->deleteEntry($this->owner, $e)->assertStatus(422);
        $this->assertModelExists($e);
    }
}
