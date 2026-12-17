<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Add to My PDP": your active PDPs, the skills already there, adding a subset */
class AddTemplateToPdpTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private PdpTemplate $tpl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->tpl = PdpTemplate::create([
            'user_id' => $this->me->id,
            'title' => 'Junior QA',
            'published' => true,
            'data' => ['version' => 1, 'pdp' => ['title' => 'Junior QA'], 'skills' => [
                ['key' => 'k1', 'skill' => 'Communication', 'description' => 'Talk'],
                ['key' => 'k2', 'skill' => 'Decomposition'],
                ['key' => 'k3', 'skill' => 'Estimation'],
            ]],
        ]);
    }

    private function pdp(array $attrs = []): Pdp
    {
        return Pdp::create(['user_id' => $this->me->id, 'title' => 'Plan', 'priority' => 'High', 'status' => 'In Progress', ...$attrs]);
    }

    private function url(string $tail = 'targets.json'): string
    {
        return "/pdps/templates/db-{$this->tpl->id}/{$tail}";
    }

    public function test_targets_are_your_active_pdps_with_the_skills_they_have(): void
    {
        $active = $this->pdp(['title' => 'Active']);
        PdpSkill::create(['pdp_id' => $active->id, 'skill' => 'Communication', 'priority' => 'High', 'status' => 'Planned', 'template_skill_key' => 'k1']);
        $this->pdp(['title' => 'Closed', 'status' => 'Done']);
        $this->pdp(['title' => 'Draft', 'is_draft' => true]);
        Pdp::create(['user_id' => User::factory()->create()->id, 'title' => 'Not mine', 'priority' => 'High', 'status' => 'Planned']);

        $this->actingAs($this->me)->getJson($this->url())->assertOk()
            ->assertJsonPath('template.title', 'Junior QA')
            ->assertJsonCount(3, 'template.skills')
            ->assertJsonPath('template.skills.0.description', 'Talk')
            ->assertJsonCount(1, 'pdps')
            ->assertJsonPath('pdps.0.title', 'Active')
            ->assertJsonPath('pdps.0.skills_count', 1)
            ->assertJsonPath('pdps.0.present', ['k1']);
    }

    public function test_no_active_pdps_gives_an_empty_list(): void
    {
        $this->actingAs($this->me)->getJson($this->url())->assertOk()->assertJsonCount(0, 'pdps');
    }

    public function test_an_unpublished_template_is_not_found(): void
    {
        $this->tpl->update(['published' => false]);

        $this->actingAs($this->me)->getJson($this->url())->assertNotFound();
    }

    public function test_only_the_chosen_skills_are_added_and_once(): void
    {
        $pdp = $this->pdp();
        $add = "/pdps/{$pdp->id}/templates/db-{$this->tpl->id}/assign.json";

        $this->actingAs($this->me)->postJson($add, ['keys' => ['k1', 'k3']])->assertCreated()->assertJsonPath('added_count', 2);
        // Again: already there, nothing added
        $this->actingAs($this->me)->postJson($add, ['keys' => ['k1', 'k3']])->assertCreated()->assertJsonPath('added_count', 0);

        $this->assertEqualsCanonicalizing(['k1', 'k3'], $pdp->skills()->pluck('template_skill_key')->all());
    }

    public function test_added_skills_go_after_the_pdp_skills_and_a_repeated_key_once(): void
    {
        $data = $this->tpl->data;
        $data['skills'][] = ['key' => 'k1', 'skill' => 'Communication again', 'order_column' => 0];
        $data['skills'][0]['order_column'] = 0;
        $this->tpl->update(['data' => $data]);
        $pdp = $this->pdp();
        PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => 'Mine', 'priority' => 'High', 'status' => 'Planned', 'order_column' => 4]);

        $this->actingAs($this->me)->postJson("/pdps/{$pdp->id}/templates/db-{$this->tpl->id}/assign.json", ['keys' => ['k1', 'k2']])
            ->assertCreated()->assertJsonPath('added_count', 2);

        $this->assertSame(
            ['Mine' => 4, 'Communication' => 5, 'Decomposition' => 6],
            $pdp->skills()->orderBy('order_column')->pluck('order_column', 'skill')->map(fn ($v) => (int) $v)->all(),
        );
    }

    public function test_a_closed_pdp_gets_nothing(): void
    {
        $pdp = $this->pdp(['status' => 'Done']);

        $this->actingAs($this->me)->postJson("/pdps/{$pdp->id}/templates/db-{$this->tpl->id}/assign.json", ['keys' => ['k1']])
            ->assertStatus(422);
        $this->assertSame(0, $pdp->skills()->count());
    }
}
