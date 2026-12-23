<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A forbidden or missing page is shown in the app layout with a way back, not as a bare error page. */
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_forbidden_page_is_shown_in_the_app_layout(): void
    {
        $user = User::factory()->create();

        foreach (['/admin', '/users/levels', '/pdps/templates/new'] as $url) {
            $this->actingAs($user)->get($url)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
        }
    }

    public function test_a_missing_page_is_shown_in_the_app_layout(): void
    {
        $user = User::factory()->create();

        // A template that doesn't exist, and an address no route knows
        foreach (['/pdps/templates/db-99999', '/no-such-page', '/pdps/templates/no-such'] as $url) {
            $this->actingAs($user)->get($url)
                ->assertNotFound()
                ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
        }
    }

    public function test_an_error_before_the_page_middleware_still_has_the_layout_data(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $user = User::factory()->create();
        $this->actingAs($admin)->postJson("/admin/users/{$user->id}/login-as.json")->assertOk();

        // Logged in as the user, the admin panel is refused by GuardImpersonation, which runs
        // before HandleInertiaRequests: the page must still get `auth` for its layout
        $this->get('/admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')
                ->where('status', 403)
                ->where('auth.user.id', $user->id));
    }

    public function test_json_requests_and_guests_keep_the_usual_answer(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/admin/users.json')
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        auth()->logout();
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/no-such-page')->assertNotFound()->assertDontSee('data-page', false);
    }
}
