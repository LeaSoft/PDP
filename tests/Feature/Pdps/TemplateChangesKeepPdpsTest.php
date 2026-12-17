<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Editing or deleting a template leaves the PDPs made from it as they are */
class TemplateChangesKeepPdpsTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    private PdpTemplate $tpl;

    private Pdp $pdp;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->moderator = User::factory()->create(['is_moderator' => true]);
        $this->tpl = PdpTemplate::create([
            'user_id' => $this->moderator->id,
            'title' => 'QA',
            'published' => true,
            'data' => ['version' => 1, 'pdp' => ['title' => 'QA'], 'skills' => [
                ['key' => 'k1', 'skill' => 'API Testing', 'criteria' => json_encode([['text' => 'One']])],
            ]],
        ]);
        $owner = User::factory()->create();
        $this->pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'Plan', 'priority' => 'High', 'status' => 'In Progress', 'template_id' => $this->tpl->id]);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'One', 'done' => false]]), 'template_skill_key' => 'k1',
        ]);
        PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $owner->id,
            'note' => 'Did it', 'status' => 'pending', 'approved' => false,
        ]);
    }

    public function test_deleting_a_template_keeps_its_skills_and_progress_in_pdps(): void
    {
        $this->actingAs($this->moderator)->deleteJson("/pdps/templates/db-{$this->tpl->id}.json")->assertNoContent();

        $this->assertDatabaseMissing('pdp_templates', ['id' => $this->tpl->id]);
        $this->assertDatabaseHas('pdp_skills', ['id' => $this->skill->id, 'skill' => 'API Testing']);
        $this->assertSame(1, PdpSkillCriterionProgress::where('pdp_skill_id', $this->skill->id)->count());
        $this->assertNull($this->pdp->fresh()->template_id);
        // An ordinary skill now: no other template takes it for one of its own
        $this->assertNull($this->skill->fresh()->template_skill_key);
    }

    public function test_a_key_another_template_also_has_stays(): void
    {
        PdpTemplate::create(['user_id' => $this->moderator->id, 'title' => 'Copy', 'published' => true,
            'data' => ['version' => 1, 'pdp' => ['title' => 'Copy'], 'skills' => [['key' => 'k1', 'skill' => 'API Testing']]]]);

        $this->actingAs($this->moderator)->deleteJson("/pdps/templates/db-{$this->tpl->id}.json")->assertNoContent();

        $this->assertSame('k1', $this->skill->fresh()->template_skill_key);
    }

    public function test_saving_a_template_does_not_change_pdps_made_from_it(): void
    {
        $this->actingAs($this->moderator)->putJson("/pdps/templates/db-{$this->tpl->id}.json", [
            'pdp' => ['title' => 'QA'],
            'skills' => [
                ['key' => 'k1', 'skill' => 'API Testing renamed', 'criteria' => json_encode([['text' => 'Changed']])],
                ['key' => 'k2', 'skill' => 'New skill'],
            ],
        ])->assertOk();

        $this->assertSame('API Testing renamed', $this->tpl->fresh()->data['skills'][0]['skill']);
        $this->assertSame(['API Testing'], $this->pdp->skills()->pluck('skill')->all());
        $this->assertStringContainsString('One', (string) $this->skill->fresh()->criteria);
    }
}
