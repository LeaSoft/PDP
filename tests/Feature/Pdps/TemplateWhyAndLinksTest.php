<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Why it matters" of a template skill and links of its win criteria. */
class TemplateWhyAndLinksTest extends TestCase
{
    use RefreshDatabase;

    private function moderator(): User
    {
        return User::factory()->create(['is_moderator' => true]);
    }

    private function createTemplate(User $mod): PdpTemplate
    {
        $this->actingAs($mod)->postJson('/pdps/templates.json', [
            'pdp' => ['title' => 'Middle QA/QC Hard Skills'],
            'skills' => [[
                'skill' => 'API Testing with Postman',
                'description' => 'Check the API directly',
                'why' => '  Most defects start on the back end.  ',
                'criteria' => json_encode([
                    ['text' => 'Built a Postman collection', 'links' => [
                        ['title' => 'Postman: Environments', 'url' => 'https://learning.postman.com/docs/environments'],
                        ['title' => 'Bad', 'url' => 'javascript:alert(1)'],
                        ['title' => 'Repeat', 'url' => 'https://learning.postman.com/docs/environments'],
                    ]],
                    ['text' => 'Reported 5 back-end defects', 'done' => true, 'comment' => 'x'],
                ]),
            ]],
        ])->assertCreated();

        return PdpTemplate::query()->latest('id')->firstOrFail();
    }

    public function test_template_keeps_why_and_only_safe_links(): void
    {
        $tpl = $this->createTemplate($this->moderator());
        $skill = $tpl->data['skills'][0];

        $this->assertSame('Most defects start on the back end.', $skill['why']);
        $this->assertSame([
            ['text' => 'Built a Postman collection', 'links' => [
                ['title' => 'Postman: Environments', 'url' => 'https://learning.postman.com/docs/environments'],
            ]],
            // No progress in a template
            ['text' => 'Reported 5 back-end defects'],
        ], json_decode($skill['criteria'], true));

        $this->getJson('/pdps/templates.json')
            ->assertOk()
            ->assertJsonPath('0.skills.0.why', 'Most defects start on the back end.');
    }

    public function test_new_pdp_gets_why_and_links_and_ticking_keeps_links(): void
    {
        $mod = $this->moderator();
        $tpl = $this->createTemplate($mod);

        $res = $this->actingAs($mod)->postJson('/pdps.json', [
            'title' => 'Middle QA',
            'priority' => 'Medium',
            'status' => 'Planned',
            'template_keys' => ['db-'.$tpl->id],
        ])->assertCreated();

        $skill = PdpSkill::query()->where('pdp_id', $res->json('id'))->sole();
        $this->assertSame('Most defects start on the back end.', $skill->why);
        $this->assertSame('Postman: Environments', json_decode($skill->criteria, true)[0]['links'][0]['title']);

        $this->actingAs($mod)
            ->patchJson("/pdps/{$skill->pdp_id}/skills/{$skill->id}/criteria/0/done.json", ['done' => true])
            ->assertOk();
        $items = json_decode($skill->fresh()->criteria, true);
        $this->assertTrue($items[0]['done']);
        $this->assertSame('https://learning.postman.com/docs/environments', $items[0]['links'][0]['url']);
    }

    public function test_template_update_syncs_why_and_links_keeping_progress(): void
    {
        $mod = $this->moderator();
        $tpl = $this->createTemplate($mod);
        $pdp = Pdp::create(['user_id' => $mod->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'Planned', 'template_id' => $tpl->id]);
        $key = $tpl->data['skills'][0]['key'];
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id,
            'skill' => 'API Testing with Postman',
            'criteria' => json_encode([['text' => 'Built a Postman collection', 'done' => true, 'comment' => 'done']]),
            'priority' => 'Medium',
            'status' => 'In Progress',
            'template_skill_key' => $key,
        ]);

        $this->actingAs($mod)->putJson("/pdps/templates/db-{$tpl->id}.json", [
            'pdp' => ['title' => 'Middle QA/QC Hard Skills'],
            'skills' => [[
                'key' => $key,
                'skill' => 'API Testing with Postman',
                'why' => 'Saves the team time.',
                'criteria' => json_encode([
                    ['text' => 'Built a Postman collection', 'links' => [['title' => '', 'url' => 'https://wiki.example.com/postman']]],
                ]),
            ]],
        ])->assertOk();

        $skill->refresh();
        $this->assertSame('Saves the team time.', $skill->why);
        $this->assertSame([[
            'text' => 'Built a Postman collection',
            'done' => true,
            'comment' => 'done',
            'links' => [['title' => '', 'url' => 'https://wiki.example.com/postman']],
        ]], json_decode($skill->criteria, true));
    }
}
