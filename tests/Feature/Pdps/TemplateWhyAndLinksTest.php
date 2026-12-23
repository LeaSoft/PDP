<?php

namespace Tests\Feature\Pdps;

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
                        // "not a url" typed into the field: not a real host
                        ['title' => 'Broken', 'url' => 'https://not%20a%20url/'],
                        // An intranet host without a dot is a real address
                        ['title' => 'Wiki', 'url' => 'http://wiki/onboarding'],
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
                ['title' => 'Wiki', 'url' => 'http://wiki/onboarding'],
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
}
