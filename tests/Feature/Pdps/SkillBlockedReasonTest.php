<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Why is it blocked?" of a skill. */
class SkillBlockedReasonTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pdp $pdp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
    }

    private function putSkill(PdpSkill $skill, array $body)
    {
        return $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", $body);
    }

    public function test_a_new_blocked_skill_needs_a_reason(): void
    {
        $body = ['skill' => 'API', 'priority' => 'High', 'status' => 'Blocked'];
        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/skills.json", $body + ['blocked_reason' => '  '])
            ->assertStatus(422)->assertJsonValidationErrors(['blocked_reason' => 'Describe why it is blocked']);

        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/skills.json", $body + ['blocked_reason' => ' Waiting for access '])
            ->assertCreated()->assertJsonPath('blocked_reason', 'Waiting for access');
    }

    public function test_becoming_blocked_needs_a_reason_and_it_shows_in_the_list(): void
    {
        $skill = PdpSkill::create(['pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'In Progress']);

        $this->putSkill($skill, ['status' => 'Blocked'])->assertStatus(422)->assertJsonValidationErrors('blocked_reason');
        $this->putSkill($skill, ['status' => 'Blocked', 'blocked_reason' => 'Waiting for the staging Orders API'])->assertOk();

        $this->actingAs($this->owner)->getJson("/pdps/{$this->pdp->id}/skills.json")
            ->assertOk()->assertJsonPath('0.blocked_reason', 'Waiting for the staging Orders API');

        // A given reason can't be removed while it stays Blocked; other edits keep it
        $this->putSkill($skill, ['blocked_reason' => ''])->assertStatus(422);
        $this->putSkill($skill, ['priority' => 'Low'])->assertOk();
        $this->assertSame('Waiting for the staging Orders API', $skill->fresh()->blocked_reason);
    }

    public function test_another_status_drops_the_reason(): void
    {
        $skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'Blocked', 'blocked_reason' => 'Access',
        ]);

        $this->putSkill($skill, ['status' => 'In Progress', 'blocked_reason' => 'Access'])->assertOk();
        $this->assertNull($skill->fresh()->blocked_reason);
    }

    public function test_a_skill_blocked_before_reasons_existed_stays_editable(): void
    {
        $skill = PdpSkill::create(['pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'Blocked']);

        $this->putSkill($skill, ['status' => 'Blocked', 'priority' => 'Low', 'blocked_reason' => ''])->assertOk();
        $this->assertNull($skill->fresh()->blocked_reason);
    }

    public function test_a_tick_keeps_the_skill_blocked_with_its_reason(): void
    {
        $skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'Blocked',
            'blocked_reason' => 'Access', 'criteria' => json_encode([['text' => 'A']]),
        ]);

        $this->actingAs($this->owner)
            ->patchJson("/pdps/{$this->pdp->id}/skills/{$skill->id}/criteria/0/done.json", ['done' => true])->assertOk();

        $this->assertSame(['Blocked', 'Access'], [$skill->fresh()->status, $skill->fresh()->blocked_reason]);
    }

    public function test_import_keeps_blocked_only_with_a_reason(): void
    {
        $res = $this->actingAs($this->owner)->postJson('/pdps/import.json', [
            'pdp' => ['title' => 'Imported', 'priority' => 'Low', 'status' => 'Blocked'],
            'skills' => [
                ['skill' => 'A', 'priority' => 'Low', 'status' => 'Blocked'],
                ['skill' => 'B', 'priority' => 'Low', 'status' => 'Blocked', 'blocked_reason' => ' Access '],
            ],
        ])->assertCreated();

        $pdp = Pdp::findOrFail($res->json('id'));
        $this->assertSame(['Planned', null], [$pdp->status, $pdp->blocked_reason]);
        $skills = $pdp->skills()->orderBy('order_column')->get();
        $this->assertSame(['Planned', null], [$skills[0]->status, $skills[0]->blocked_reason]);
        $this->assertSame(['Blocked', 'Access'], [$skills[1]->status, $skills[1]->blocked_reason]);
    }

    public function test_a_template_skill_is_never_blocked_without_a_reason(): void
    {
        $tpl = PdpTemplate::create([
            'user_id' => $this->owner->id, 'title' => 'T', 'published' => true,
            'data' => [
                'version' => 1,
                'pdp' => ['title' => 'T', 'priority' => 'Low', 'status' => 'Blocked'],
                'skills' => [['key' => 'k', 'skill' => 'From template', 'priority' => 'Low', 'status' => 'Blocked']],
            ],
        ]);

        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/templates/db-{$tpl->id}/assign.json")->assertSuccessful();
        $skill = $this->pdp->skills()->where('template_skill_key', 'k')->firstOrFail();
        $this->assertSame(['Planned', null], [$skill->status, $skill->blocked_reason]);

        $this->actingAs($this->owner)->postJson("/pdps/templates/db-{$tpl->id}/assign.json")->assertSuccessful();
        $new = Pdp::where('template_id', $tpl->id)->firstOrFail();
        $this->assertSame('Planned', $new->status);
        $this->assertSame('Planned', $new->skills()->firstOrFail()->status);
    }
}
