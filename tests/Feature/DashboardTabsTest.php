<?php

namespace Tests\Feature;

use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Dashboard tabs: "My growth" and "My Mentees". */
class DashboardTabsTest extends TestCase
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
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Middle QA', 'priority' => 'High', 'status' => 'In Progress', 'eta' => '2020-01-31']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'One', 'done' => true], ['text' => 'Two', 'done' => false], ['text' => 'Three', 'done' => false]]),
        ]);
    }

    private function entry(string $status, int $index = 1, array $extra = []): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => $index, 'user_id' => $this->owner->id,
            'note' => "Entry $status", 'status' => $status, 'approved' => $status === 'approved', ...$extra,
        ]);
    }

    public function test_my_growth_has_the_pdps_skills_and_entries(): void
    {
        $pending = $this->entry('pending');
        PdpProgressFile::create(['progress_id' => $pending->id, 'user_id' => $this->owner->id, 'name' => 'plan.pdf', 'path' => 'x/plan.pdf', 'mime' => 'application/pdf', 'size' => 10]);
        $this->entry('rejected', 2, ['curator_comment' => 'Attach the plan', 'returned_by' => $this->mentor->id, 'returned_at' => now()]);

        $this->actingAs($this->owner)->getJson('/dashboard/growth.json')->assertOk()
            ->assertJsonPath('pdps.0.title', 'Middle QA')
            ->assertJsonPath('pdps.0.total', 3)
            ->assertJsonPath('pdps.0.closed', 1)
            ->assertJsonPath('pdps.0.mentors.0', 'Oleh Shevchuk')
            ->assertJsonPath('pdps.0.skills.0.closed', 1)
            ->assertJsonPath('returned', 1)
            ->assertJsonPath('waiting', 1)
            // A returned entry comes first, with the mentor's comment
            ->assertJsonPath('entries.0.status', 'rejected')
            ->assertJsonPath('entries.0.comment', 'Attach the plan')
            ->assertJsonPath('entries.0.returned_by', 'Oleh Shevchuk')
            ->assertJsonPath('entries.0.criterion', 'Three')
            ->assertJsonPath('entries.0.files', 0)
            // The file count of each entry
            ->assertJsonPath('entries.1.files', 1);

        // A mentor sees none of it as their own growth
        $this->actingAs($this->mentor)->getJson('/dashboard/growth.json')->assertOk()
            ->assertJsonCount(0, 'pdps')->assertJsonCount(0, 'entries');
    }

    public function test_on_a_closed_pdp_nothing_waits_or_needs_changes(): void
    {
        $this->entry('pending');
        $this->entry('rejected', 2);
        $this->entry('pending', 9); // a removed criterion
        $this->pdp->update(['status' => 'Done']);

        $this->actingAs($this->owner)->getJson('/dashboard/growth.json')->assertOk()
            ->assertJsonPath('returned', 0)
            ->assertJsonPath('waiting', 0)
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.closed', true);
    }

    public function test_my_mentees_counts_what_waits_for_me(): void
    {
        $old = $this->entry('pending');
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $this->entry('pending', 2);
        $this->entry('pending', 7); // a removed criterion: not counted

        $this->actingAs($this->mentor)->getJson('/dashboard/mentees.json')->assertOk()
            ->assertJsonCount(1, 'pdps')
            ->assertJsonPath('pdps.0.owner.name', 'Helen')
            ->assertJsonPath('pdps.0.waiting', 2)
            ->assertJsonPath('pdps.0.first_waiting.criterion_index', 1)
            ->assertJsonPath('pdps.0.first_waiting.skill', 'API Testing')
            ->assertJsonPath('pdps.0.closed', 1)
            ->assertJsonPath('pdps.0.total', 3);

        // The owner mentors nobody
        $this->actingAs($this->owner)->getJson('/dashboard/mentees.json')->assertOk()->assertJsonCount(0, 'pdps');
    }

    public function test_a_closed_or_deleted_pdp_waits_for_nobody(): void
    {
        $this->entry('pending');
        $this->pdp->update(['status' => 'Done']);
        $this->actingAs($this->mentor)->getJson('/dashboard/mentees.json')->assertOk()->assertJsonPath('pdps.0.waiting', 0);

        $this->pdp->delete();
        $this->actingAs($this->mentor)->getJson('/dashboard/mentees.json')->assertOk()->assertJsonCount(0, 'pdps');
        $this->actingAs($this->mentor)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('hasMenteePdps', false));
    }

    public function test_a_draft_is_not_a_pdp_of_your_own_but_keeps_the_welcome_away(): void
    {
        $user = User::factory()->create();
        Pdp::create(['user_id' => $user->id, 'title' => 'Draft', 'priority' => 'Low', 'status' => 'Planned', 'is_draft' => true]);
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('hasOwnPdps', false)
            ->where('hasDrafts', true));
    }
}
