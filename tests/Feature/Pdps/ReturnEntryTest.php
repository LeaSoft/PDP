<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The mentor returns a waiting entry with what should be changed (up to 1000 characters). */
class ReturnEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_return_needs_a_reason_up_to_1000_characters_and_the_mentees_list_has_files(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'Positive Communication', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'Messages focus on what can be done']]),
        ]);
        $e = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => 'Sent 6 more', 'status' => 'pending',
        ]);
        PdpProgressFile::create(['progress_id' => $e->id, 'user_id' => $owner->id, 'name' => 'client-chat.png', 'path' => 'progress/x.png', 'mime' => 'image/png', 'size' => 10]);

        // The mentees list shows the entry's files
        $this->actingAs($mentor)->getJson("/curator/mentees/{$owner->id}/pending-approvals.json")
            ->assertOk()->assertJsonPath('0.files.0.name', 'client-chat.png');

        $url = "/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}/comment.json";
        $this->actingAs($mentor)->patchJson($url, ['comment' => ''])->assertStatus(422);
        $this->actingAs($mentor)->patchJson($url, ['comment' => str_repeat('я', 1001)])->assertStatus(422);
        $this->assertSame('pending', $e->fresh()->status);

        $this->actingAs($mentor)->patchJson($url, ['comment' => str_repeat('я', 1000)])->assertOk();
        $this->assertSame('rejected', $e->fresh()->status);
        $this->assertFalse((bool) $e->fresh()->approved);
        // Returned once: not again
        $this->actingAs($mentor)->patchJson($url, ['comment' => 'Again'])->assertStatus(422);

        // A closed PDP has nothing to approve or return in the mentees list
        PdpSkillCriterionProgress::query()->whereKey($e->id)->update(['status' => 'pending']);
        $pdp->update(['status' => 'Done']);
        $this->actingAs($mentor)->getJson("/curator/mentees/{$owner->id}/pending-approvals.json")
            ->assertOk()->assertJsonCount(0);
    }
}
