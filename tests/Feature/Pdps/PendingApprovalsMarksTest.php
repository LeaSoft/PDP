<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Where a mentor's "to approve" entries are: per mentee PDP and per criterion. */
class PendingApprovalsMarksTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentees_pdps_and_skills_show_entries_waiting_for_approval(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'Path to Middle', 'priority' => 'High', 'status' => 'In Progress']);
        $quiet = Pdp::create(['user_id' => $owner->id, 'title' => 'Onboarding', 'priority' => 'Low', 'status' => 'Planned']);
        $pdp->curators()->attach($mentor->id);
        $quiet->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'SQL', 'priority' => 'Medium', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B']]),
        ]);
        $entry = fn (int $index, string $status) => PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => $index, 'user_id' => $owner->id,
            'note' => 'n', 'status' => $status,
        ]);
        $entry(1, 'pending');
        $entry(1, 'pending');
        $entry(0, 'approved');

        $list = collect($this->actingAs($mentor)->getJson('/pdps.shared.json')->assertOk()->json())->keyBy('id');
        $this->assertSame(2, $list[$pdp->id]['pending_count']);
        $this->assertSame(['skill_id' => $skill->id, 'criterion_index' => 1], $list[$pdp->id]['first_pending']);
        $this->assertSame(0, $list[$quiet->id]['pending_count']);
        $this->assertNull($list[$quiet->id]['first_pending']);

        $this->actingAs($mentor)->getJson("/pdps/{$pdp->id}/skills.json")
            ->assertOk()
            ->assertJsonPath('0.pending', ['1' => 2]);
    }

    public function test_approving_an_entry_ticks_its_criterion(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'Code review', 'priority' => 'Medium', 'status' => 'Planned',
            'criteria' => json_encode([['text' => 'Review 5 PRs', 'links' => [['title' => 'Guide', 'url' => 'https://example.com/g']]], ['text' => 'Write a checklist']]),
        ]);
        $entry = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => 'Done', 'status' => 'pending',
        ]);

        $this->actingAs($mentor)
            ->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$entry->id}/approve.json")
            ->assertOk();

        $skill->refresh();
        $items = json_decode($skill->criteria, true);
        $this->assertTrue($items[0]['done']);
        $this->assertFalse($items[1]['done']);
        $this->assertSame('https://example.com/g', $items[0]['links'][0]['url']);
        $this->assertSame('In Progress', $skill->status);
        $this->assertSame('approved', $entry->fresh()->status);
    }

    /** @return array{0: User, 1: User, 2: Pdp, 3: PdpSkill} */
    private function mentorWithSkill(string $skillStatus = 'In Progress', string $pdpStatus = 'In Progress'): array
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => $pdpStatus]);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'S', 'priority' => 'Medium', 'status' => $skillStatus,
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B']]),
        ]);

        return [$owner, $mentor, $pdp, $skill];
    }

    private function pendingEntry(PdpSkill $skill, User $owner, int $index, string $status = 'pending'): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => $index, 'user_id' => $owner->id, 'note' => 'n', 'status' => $status,
        ]);
    }

    public function test_approval_does_not_lower_or_unblock_the_skill_status(): void
    {
        foreach (['Blocked', 'Done'] as $status) {
            [$owner, $mentor, $pdp, $skill] = $this->mentorWithSkill($status);
            $e = $this->pendingEntry($skill, $owner, 0);
            $this->actingAs($mentor)->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}/approve.json")->assertOk();
            $this->assertSame($status, $skill->fresh()->status);
            $this->assertTrue(json_decode($skill->fresh()->criteria, true)[0]['done']);
        }

        [$owner, $mentor, $pdp, $skill] = $this->mentorWithSkill('Planned');
        $skill->update(['criteria' => json_encode([['text' => 'A'], ['text' => 'B', 'done' => true]])]);
        $e = $this->pendingEntry($skill, $owner, 0);
        $this->actingAs($mentor)->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}/approve.json")->assertOk();
        $this->assertSame('Done', $skill->fresh()->status);
    }

    public function test_nothing_is_approved_on_a_closed_pdp_or_twice(): void
    {
        [$owner, $mentor, $pdp, $skill] = $this->mentorWithSkill('In Progress', 'Done');
        $e = $this->pendingEntry($skill, $owner, 0);
        $this->actingAs($mentor)->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}/approve.json")->assertForbidden();
        $this->assertSame('pending', $e->fresh()->status);

        [$owner, $mentor, $pdp, $skill] = $this->mentorWithSkill();
        $e = $this->pendingEntry($skill, $owner, 0, 'approved');
        $this->actingAs($mentor)->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}/approve.json")->assertUnprocessable();
    }

    public function test_closed_pdps_and_removed_criteria_are_not_counted(): void
    {
        [$owner, $mentor, $closed, $closedSkill] = $this->mentorWithSkill('In Progress', 'Done');
        $this->pendingEntry($closedSkill, $owner, 0);
        $open = Pdp::create(['user_id' => $owner->id, 'title' => 'Open', 'priority' => 'Low', 'status' => 'In Progress']);
        $open->curators()->attach($mentor->id);
        $skill = PdpSkill::create(['pdp_id' => $open->id, 'skill' => 'S', 'priority' => 'Medium', 'status' => 'Planned', 'criteria' => json_encode([['text' => 'Only one']])]);
        $this->pendingEntry($skill, $owner, 0);
        $this->pendingEntry($skill, $owner, 3); // its criterion was removed

        $list = collect($this->actingAs($mentor)->getJson('/pdps.shared.json')->json())->keyBy('id');
        $this->assertSame(0, $list[$closed->id]['pending_count']);
        $this->assertSame(1, $list[$open->id]['pending_count']);
        $this->actingAs($mentor)->getJson("/pdps/{$open->id}/skills.json")->assertJsonPath('0.pending', ['0' => 1]);
        $this->actingAs($mentor)->getJson('/curator/mentees/pending-approvals/count.json')->assertJsonPath('total', 1);
    }

    public function test_skills_count_entries_and_mentors_see_the_mentor_list(): void
    {
        [$owner, $mentor, $pdp, $skill] = $this->mentorWithSkill();
        $this->pendingEntry($skill, $owner, 0);
        $this->pendingEntry($skill, $owner, 0, 'approved');
        $this->pendingEntry($skill, $owner, 1, 'rejected');

        $this->actingAs($mentor)->getJson("/pdps/{$pdp->id}/skills.json")
            ->assertJsonPath('0.entries', ['0' => 2, '1' => 1])
            ->assertJsonPath('0.pending', ['0' => 1]);

        $this->actingAs($mentor)->getJson("/pdps/{$pdp->id}/curators.json")
            ->assertOk()
            ->assertJsonPath('0.id', $mentor->id);
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->getJson("/pdps/{$pdp->id}/curators.json")->assertForbidden();
    }
}
