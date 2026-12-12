<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A returned entry shows who returned it and when; editing resubmits it. */
class ReturnedEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_returning_records_the_mentor_and_the_date_and_editing_resubmits(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create(['name' => 'Oleh Shevchuk']);
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'Risk-Based Regression', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A']]),
        ]);
        $e = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => 'Planned 2.3', 'status' => 'pending',
        ]);
        $base = "/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress";

        $this->travelTo('2026-11-09 10:00:00');
        $this->actingAs($mentor)->patchJson("$base/{$e->id}/comment.json", ['comment' => 'Attach the plan'])->assertOk();
        $this->travelBack();

        $this->actingAs($owner)->getJson("$base.json")->assertOk()
            ->assertJsonPath('entries.0.status', 'rejected')
            ->assertJsonPath('entries.0.curator_comment', 'Attach the plan')
            ->assertJsonPath('entries.0.returned_by.name', 'Oleh Shevchuk')
            ->assertJsonPath('entries.0.returned_at', fn ($v) => str_starts_with((string) $v, '2026-11-09'));

        // Already returned: not again; and never without a reason
        $this->actingAs($mentor)->patchJson("$base/{$e->id}/comment.json", ['comment' => 'Again'])->assertStatus(422);

        $this->actingAs($owner)->patchJson("$base/{$e->id}.json", ['note' => 'Planned 2.3 with the plan'])->assertOk()
            ->assertJsonPath('returned_by.name', 'Oleh Shevchuk');
        $this->actingAs($mentor)->patchJson("$base/{$e->id}/comment.json", ['comment' => ''])->assertStatus(422);
        $this->assertSame('pending', $e->fresh()->status);

        // An approved entry can't be returned
        $this->actingAs($mentor)->postJson("$base/{$e->id}/approve.json")->assertOk();
        $this->actingAs($mentor)->patchJson("$base/{$e->id}/comment.json", ['comment' => 'Late'])->assertStatus(422);
        $this->assertSame('Planned 2.3 with the plan', $e->fresh()->note);
        $this->assertSame('approved', $e->fresh()->status);
    }
}
