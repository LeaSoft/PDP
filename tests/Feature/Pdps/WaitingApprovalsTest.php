<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Waiting for your approval" on the Mentees tab: the same entries as the badge counts. */
class WaitingApprovalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_matches_the_badge_and_has_files(): void
    {
        $owner = User::factory()->create(['name' => 'Iryna Bondarenko']);
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'Junior QA', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'Positive Communication', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'Messages focus on what can be done']]),
        ]);
        $entry = fn (int $index) => PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => $index, 'user_id' => $owner->id, 'note' => 'Sent 6 more', 'status' => 'pending',
        ]);
        $e = $entry(0);
        $entry(5); // a criterion that was removed: not counted, not listed
        PdpProgressFile::create(['progress_id' => $e->id, 'user_id' => $owner->id, 'name' => 'client-chat.png', 'path' => 'progress/x.png', 'mime' => 'image/png', 'size' => 10]);

        $this->actingAs($mentor)->getJson('/curator/mentees/pending-approvals/count.json')->assertJsonPath('total', 1);
        $this->actingAs($mentor)->getJson('/dashboard/pending-approvals.json')->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.owner.name', 'Iryna Bondarenko')
            ->assertJsonPath('0.criterion.text', 'Messages focus on what can be done')
            ->assertJsonPath('0.files.0.name', 'client-chat.png');

        // The owner has nothing to approve on their own PDP
        $this->actingAs($owner)->getJson('/dashboard/pending-approvals.json')->assertOk()->assertJsonCount(0);
    }

    public function test_more_than_100_entries_are_all_listed(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'S', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A']]),
        ]);
        for ($i = 0; $i < 105; $i++) {
            PdpSkillCriterionProgress::create(['pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => "n$i", 'status' => 'pending']);
        }

        $this->actingAs($mentor)->getJson('/curator/mentees/pending-approvals/count.json')->assertJsonPath('total', 105);
        $this->actingAs($mentor)->getJson('/dashboard/pending-approvals.json')->assertJsonCount(105);
    }

    public function test_the_old_mentees_list_opens_the_mentees_tab(): void
    {
        $this->actingAs(User::factory()->create())->get('/curator/mentees')->assertRedirect('/pdps?tab=mentees');
    }
}
