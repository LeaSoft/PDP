<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PDP List cards: criteria closed of all, entries returned and waiting, mentors */
class PdpListStatsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Helen']);
        $this->mentor = User::factory()->create(['name' => 'Oleh Shevchuk']);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Middle QA', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'One', 'done' => true], ['text' => 'Two', 'done' => false], ['text' => 'Three', 'done' => false]]),
        ]);
    }

    private function entry(string $status, int $index): void
    {
        PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => $index, 'user_id' => $this->owner->id,
            'note' => 'Note', 'status' => $status, 'approved' => $status === 'approved',
        ]);
    }

    public function test_my_pdps_have_criteria_entries_and_mentors(): void
    {
        $this->entry('pending', 1);
        $this->entry('pending', 2);
        $this->entry('rejected', 1);
        // A removed criterion's entry doesn't count
        $this->entry('pending', 7);

        $this->actingAs($this->owner)->getJson('/pdps.json?with_stats=1')->assertOk()
            ->assertJsonPath('0.criteria_total', 3)
            ->assertJsonPath('0.criteria_closed', 1)
            ->assertJsonPath('0.waiting_count', 2)
            ->assertJsonPath('0.returned_count', 1)
            ->assertJsonPath('0.mentor_names', ['Oleh Shevchuk'])
            // Only the names: the mentors' records stay out of the list
            ->assertJsonMissingPath('0.curators');

        // Without with_stats (the sidebar, the tour) the list has no counts
        $this->actingAs($this->owner)->getJson('/pdps.json')->assertOk()
            ->assertJsonMissingPath('0.criteria_total');
    }

    public function test_mentees_pdps_have_the_same_counts(): void
    {
        $this->entry('pending', 1);

        $this->actingAs($this->mentor)->getJson('/pdps.shared.json?with_stats=1')->assertOk()
            ->assertJsonPath('0.criteria_total', 3)
            ->assertJsonPath('0.criteria_closed', 1)
            ->assertJsonPath('0.waiting_count', 1)
            ->assertJsonPath('0.pending_count', 1)
            ->assertJsonPath('0.user.name', 'Helen');
    }

    public function test_on_a_closed_pdp_nothing_waits_or_is_returned(): void
    {
        $this->entry('pending', 1);
        $this->entry('rejected', 2);
        $this->pdp->update(['status' => 'Done']);

        $this->actingAs($this->owner)->getJson('/pdps.json?with_stats=1')->assertOk()
            ->assertJsonPath('0.waiting_count', 0)
            ->assertJsonPath('0.returned_count', 0)
            ->assertJsonPath('0.criteria_closed', 1);
    }

    public function test_without_done_flags_approved_entries_close_criteria(): void
    {
        $this->skill->update(['criteria' => json_encode([['text' => 'One'], ['text' => 'Two']])]);
        $this->entry('approved', 0);
        $this->entry('approved', 0);

        $this->actingAs($this->owner)->getJson('/pdps.json?with_stats=1')->assertOk()
            ->assertJsonPath('0.criteria_total', 2)
            ->assertJsonPath('0.criteria_closed', 1);
    }
}
