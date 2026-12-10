<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Add / Edit Skill: unique name, "Why it matters", links, entries follow their criterion. */
class SkillFormTest extends TestCase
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

    private function skill(array $attrs = []): PdpSkill
    {
        return PdpSkill::create($attrs + [
            'pdp_id' => $this->pdp->id, 'skill' => 'API Testing with Postman', 'priority' => 'High', 'status' => 'In Progress',
        ]);
    }

    private function entry(PdpSkill $skill, int $index): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => $index, 'user_id' => $this->owner->id, 'note' => "n$index", 'status' => 'pending',
        ]);
    }

    public function test_a_pdp_has_one_skill_per_name(): void
    {
        $skill = $this->skill();
        $base = ['priority' => 'Medium', 'status' => 'Planned'];

        $this->actingAs($this->owner)
            ->postJson("/pdps/{$this->pdp->id}/skills.json", $base + ['skill' => '  api testing WITH postman '])
            ->assertStatus(422)
            ->assertJsonPath('errors.skill.0', 'This PDP already has a skill with this name');

        // The skill keeps its own name; another skill can't take it
        $this->actingAs($this->owner)
            ->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", ['skill' => 'API Testing with Postman'])
            ->assertOk();
        $other = $this->skill(['skill' => 'SQL']);
        $this->actingAs($this->owner)
            ->putJson("/pdps/{$this->pdp->id}/skills/{$other->id}.json", ['skill' => 'API testing with postman'])
            ->assertStatus(422);

        // Another PDP may have a skill with the same name
        $pdp2 = Pdp::create(['user_id' => $this->owner->id, 'title' => 'P2', 'priority' => 'Low', 'status' => 'Planned']);
        $this->actingAs($this->owner)
            ->postJson("/pdps/{$pdp2->id}/skills.json", $base + ['skill' => 'API Testing with Postman'])
            ->assertCreated();
    }

    public function test_why_and_criterion_links_are_saved(): void
    {
        $criteria = json_encode([
            ['text' => ' Automated 20 API checks ', 'links' => [
                ['title' => 'Postman test scripts', 'url' => 'https://learning.postman.com/docs/writing-scripts/test-scripts/'],
                ['title' => 'Bad', 'url' => 'javascript:alert(1)'],
            ], 'from' => null],
            ['text' => '   '],
        ]);
        $res = $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/skills.json", [
            'skill' => ' Postman ', 'priority' => 'Medium', 'status' => 'Planned',
            'why' => 'API checks catch broken contracts', 'criteria' => $criteria,
        ])->assertCreated();

        $skill = PdpSkill::findOrFail($res->json('id'));
        $this->assertSame('Postman', $skill->skill);
        $this->assertSame('API checks catch broken contracts', $skill->why);
        $this->assertSame([[
            'text' => 'Automated 20 API checks', 'done' => false,
            'links' => [['title' => 'Postman test scripts', 'url' => 'https://learning.postman.com/docs/writing-scripts/test-scripts/']],
        ]], json_decode($skill->criteria, true));

        // An empty "Why it matters" is cleared
        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", ['why' => '  '])->assertOk();
        $this->assertNull($skill->fresh()->why);
    }

    public function test_entries_follow_their_criterion_and_a_removed_one_loses_them(): void
    {
        $skill = $this->skill(['criteria' => json_encode([
            ['text' => 'A', 'done' => true], ['text' => 'B'], ['text' => 'C'],
        ])]);
        $a = $this->entry($skill, 0);
        $b = $this->entry($skill, 1);
        $c = $this->entry($skill, 2);

        // B removed, a new criterion added first: A 0 → 1, C 2 → 2
        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", [
            'criteria' => json_encode([
                ['text' => 'New', 'from' => null],
                ['text' => 'A', 'done' => true, 'from' => 0],
                ['text' => 'C', 'from' => 2],
            ]),
        ])->assertOk();

        $this->assertSame(1, (int) $a->fresh()->criterion_index);
        $this->assertNull($b->fresh());
        $this->assertSame(2, (int) $c->fresh()->criterion_index);
        $items = json_decode($skill->fresh()->criteria, true);
        $this->assertSame(['New', 'A', 'C'], array_column($items, 'text'));
        $this->assertSame([false, true, false], array_column($items, 'done'));
        $this->assertArrayNotHasKey('from', $items[0]);
    }

    public function test_criteria_without_from_keep_entries_where_they_are(): void
    {
        $skill = $this->skill(['criteria' => json_encode([['text' => 'A'], ['text' => 'B']])]);
        $b = $this->entry($skill, 1);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", [
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B2']]),
        ])->assertOk();

        $this->assertSame(1, (int) $b->fresh()->criterion_index);
    }

    public function test_status_follows_criteria_changed_in_the_form(): void
    {
        $skill = $this->skill(['status' => 'In Progress', 'criteria' => json_encode([['text' => 'A', 'done' => true], ['text' => 'B']])]);
        $put = fn (array $body) => $this->actingAs($this->owner)
            ->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", $body)->assertOk()->json('status');

        // The open criterion removed: all done → Done
        $this->assertSame('Done', $put(['status' => 'In Progress', 'criteria' => json_encode([['text' => 'A', 'done' => true, 'from' => 0]])]));
        // A new open criterion on a Done skill → In Progress
        $this->assertSame('In Progress', $put(['status' => 'Done', 'criteria' => json_encode([
            ['text' => 'A', 'done' => true, 'from' => 0], ['text' => 'C', 'from' => null],
        ])]));
        // A status picked in the form wins
        $this->assertSame('Planned', $put(['status' => 'Planned', 'criteria' => json_encode([['text' => 'A', 'done' => true, 'from' => 0]])]));
        // Unchanged criteria keep a hand-picked status
        $this->assertSame('Planned', $put(['status' => 'Planned', 'description' => 'd', 'criteria' => json_encode([['text' => 'A', 'done' => true, 'from' => 0]])]));
    }

    public function test_a_template_skill_saved_unchanged_stays_in_sync(): void
    {
        $skill = $this->skill([
            'template_skill_key' => 'api', 'is_manual_override' => false,
            'criteria' => json_encode([['text' => 'A', 'done' => true, 'comment' => null]]),
        ]);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", [
            'skill' => 'API Testing with Postman', 'priority' => 'Low',
            'criteria' => json_encode([['text' => 'A', 'done' => true, 'from' => 0]]),
        ])->assertOk();

        $this->assertFalse((bool) $skill->fresh()->is_manual_override);
    }

    public function test_removing_every_criterion_deletes_their_entries(): void
    {
        $skill = $this->skill(['criteria' => json_encode([['text' => 'A']])]);
        $a = $this->entry($skill, 0);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", ['criteria' => '[]'])->assertOk();

        $this->assertNull($a->fresh());
        $this->assertNull($skill->fresh()->criteria);
    }

    public function test_criteria_changed_since_the_form_opened_are_not_overwritten(): void
    {
        $skill = $this->skill(['criteria' => json_encode([['text' => 'A'], ['text' => 'B']])]);
        $base = $skill->criteria;
        // Meanwhile another tab put a criterion first
        $skill->update(['criteria' => json_encode([['text' => 'X'], ['text' => 'A'], ['text' => 'B']])]);
        $x = $this->entry($skill, 0);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", [
            'criteria' => json_encode([['text' => 'A', 'from' => 0]]), 'criteria_base' => $base,
        ])->assertStatus(409);

        $this->assertNotNull($x->fresh());
        $this->assertSame(['X', 'A', 'B'], array_column(json_decode($skill->fresh()->criteria, true), 'text'));
    }

    public function test_ticks_and_comments_come_from_the_stored_criterion(): void
    {
        // A mentor ticked A while the form (which still had it open) was being edited
        $skill = $this->skill(['criteria' => json_encode([
            ['text' => 'A', 'done' => true, 'comment' => 'ok'], ['text' => 'B'],
        ])]);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", [
            'criteria' => json_encode([
                ['text' => 'B', 'done' => true, 'from' => 1],
                ['text' => 'A', 'done' => false, 'from' => 0],
            ]),
        ])->assertOk();

        $items = json_decode($skill->fresh()->criteria, true);
        $this->assertSame([false, true], array_column($items, 'done'));
        $this->assertSame('ok', $items[1]['comment']);
    }

    public function test_a_repeated_name_from_before_can_still_be_saved(): void
    {
        // Two skills with one name, e.g. one of them from a template
        $this->skill(['skill' => 'English']);
        $dup = $this->skill(['skill' => 'English ']);

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$dup->id}.json", [
            'skill' => 'English', 'status' => 'Done',
        ])->assertOk();
    }

    public function test_a_name_that_is_not_text_is_a_validation_error(): void
    {
        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/skills.json", [
            'skill' => ['x'], 'priority' => 'Low', 'status' => 'Planned',
        ])->assertStatus(422)->assertJsonValidationErrors('skill');
    }

    public function test_a_new_skill_with_every_criterion_done_is_done(): void
    {
        $res = $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/skills.json", [
            'skill' => 'Docs', 'priority' => 'Low', 'status' => 'Planned',
            'criteria' => json_encode([['text' => 'A', 'done' => true]]),
        ])->assertCreated();

        $this->assertSame('Done', $res->json('status'));
    }

    public function test_template_skill_edits_of_why_and_a_trimmed_name(): void
    {
        $skill = $this->skill([
            'skill' => 'Docker ', 'why' => 'From the template',
            'template_skill_key' => 'docker', 'is_manual_override' => false,
        ]);
        $put = fn (array $body) => $this->actingAs($this->owner)
            ->putJson("/pdps/{$this->pdp->id}/skills/{$skill->id}.json", $body)->assertOk();

        // The name as the form sends it (trimmed): still in sync
        $put(['skill' => 'Docker', 'why' => 'From the template', 'eta' => '2026-12-31']);
        $this->assertFalse((bool) $skill->fresh()->is_manual_override);

        // Why it matters edited: the template sync must not overwrite it
        $put(['why' => 'Needed for the Q3 project']);
        $this->assertTrue((bool) $skill->fresh()->is_manual_override);
    }
}
