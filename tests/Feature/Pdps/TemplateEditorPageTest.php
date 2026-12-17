<?php

namespace Tests\Feature\Pdps;

use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Create / Edit Skill Template pages: moderators only, the edit page gets the template */
class TemplateEditorPageTest extends TestCase
{
    use RefreshDatabase;

    private function moderator(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['is_moderator' => true])->save();

        return $u;
    }

    private function template(): PdpTemplate
    {
        return PdpTemplate::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'QA',
            'published' => true,
            'data' => ['version' => 1, 'pdp' => ['title' => 'QA', 'description' => 'For QA'], 'skills' => [
                ['key' => 'a', 'skill' => 'API Testing', 'description' => 'Find defects', 'why' => 'Saves time', 'criteria' => json_encode([['text' => 'Built a collection', 'links' => [['title' => 'Docs', 'url' => 'https://example.com']]]])],
            ]],
        ]);
    }

    public function test_a_moderator_opens_the_create_page(): void
    {
        $this->actingAs($this->moderator())->get('/pdps/templates/new')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pdps/TemplateEditor')->where('template', null));
    }

    public function test_a_moderator_opens_the_edit_page_with_the_template(): void
    {
        $tpl = $this->template();

        $this->actingAs($this->moderator())->get("/pdps/templates/db-{$tpl->id}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pdps/TemplateEditor')
                ->where('template.key', "db-{$tpl->id}")
                ->where('template.title', 'QA')
                ->where('template.description', 'For QA')
                ->where('template.skills.0.key', 'a')
                ->where('template.skills.0.why', 'Saves time')
                ->where('template.skills.0.criteria', fn ($c) => str_contains($c, 'example.com')));
    }

    public function test_others_cannot_open_the_editor(): void
    {
        $tpl = $this->template();
        $user = User::factory()->create();

        $this->actingAs($user)->get('/pdps/templates/new')->assertForbidden();
        $this->actingAs($user)->get("/pdps/templates/db-{$tpl->id}/edit")->assertForbidden();
        $this->actingAs($this->moderator())->get('/pdps/templates/db-999/edit')->assertNotFound();
    }

    public function test_descriptions_are_at_most_1000_characters(): void
    {
        $long = str_repeat('a', 1001);

        $this->actingAs($this->moderator())->postJson('/pdps/templates.json', [
            'pdp' => ['title' => 'T', 'description' => $long],
            'skills' => [['skill' => 'S', 'description' => $long]],
        ])->assertStatus(422)->assertJsonValidationErrors(['pdp.description', 'skills.0.description']);
    }
}
