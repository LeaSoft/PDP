<?php

namespace Tests\Feature\Pdps;

use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A skill template's own page: read-only, for everyone, published templates only */
class TemplatePageTest extends TestCase
{
    use RefreshDatabase;

    private function template(bool $published = true): PdpTemplate
    {
        return PdpTemplate::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Junior Soft Skills',
            'published' => $published,
            'data' => ['version' => 1, 'pdp' => ['title' => 'Junior Soft Skills', 'description' => 'Essential soft skills'], 'skills' => [
                ['key' => 'a', 'skill' => 'Speak Positively', 'description' => 'Avoid “no”', 'why' => 'Trust', 'criteria' => json_encode([['text' => 'Wrote 5 messages']])],
                ['key' => 'b', 'skill' => 'Estimation', 'criteria' => null],
            ]],
        ]);
    }

    public function test_anyone_signed_in_sees_the_skills(): void
    {
        $tpl = $this->template();

        $this->actingAs(User::factory()->create())->get("/pdps/templates/db-{$tpl->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pdps/Template')
                ->where('template.key', "db-{$tpl->id}")
                ->where('template.title', 'Junior Soft Skills')
                ->where('template.description', 'Essential soft skills')
                ->where('template.skills_count', 2)
                ->where('template.skills.0.skill', 'Speak Positively')
                ->where('template.skills.0.why', 'Trust')
                ->where('template.skills.1.skill', 'Estimation'));
    }

    public function test_an_unpublished_or_unknown_template_is_not_found(): void
    {
        $tpl = $this->template(published: false);
        $user = User::factory()->create();

        $this->actingAs($user)->get("/pdps/templates/db-{$tpl->id}")->assertNotFound();
        $this->actingAs($user)->get('/pdps/templates/db-999')->assertNotFound();
    }

    public function test_a_guest_is_sent_to_log_in(): void
    {
        $tpl = $this->template();

        $this->get("/pdps/templates/db-{$tpl->id}")->assertRedirect('/login');
    }
}
