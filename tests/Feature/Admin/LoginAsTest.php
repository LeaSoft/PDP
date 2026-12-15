<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActionLog;
use App\Models\Notification;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Login as": a super admin works in another account and comes back; both logged. */
class LoginAsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['super_admin' => true]);
        $this->user = User::factory()->create();
    }

    public function test_the_admin_logs_in_as_a_user_and_comes_back(): void
    {
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->user->id}/login-as.json")
            ->assertOk()->assertJsonPath('redirect', '/dashboard');
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame($this->admin->id, session(Impersonation::KEY));

        // Pages know whose session it is (the banner)
        $this->get('/dashboard')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $this->user->id)
                ->where('auth.impersonator.id', $this->admin->id));

        $this->post('/login-as/stop')->assertRedirect('/admin/users');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertFalse(session()->has(Impersonation::KEY));

        $this->assertSame(
            ['login_as_start', 'login_as_stop'],
            AdminActionLog::query()->where('target_id', $this->user->id)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_only_a_super_admin_and_never_into_another_admin(): void
    {
        $other = User::factory()->create();
        $this->actingAs($this->user)->postJson("/admin/users/{$other->id}/login-as.json")->assertForbidden();

        $admin2 = User::factory()->create(['super_admin' => true]);
        $this->actingAs($this->admin)->postJson("/admin/users/{$admin2->id}/login-as.json")->assertForbidden();
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->admin->id}/login-as.json")->assertStatus(422);
        $this->assertAuthenticatedAs($this->admin);

        // Not logged in as anyone: nothing to come back from
        $this->actingAs($this->user)->post('/login-as/stop')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_the_account_itself_stays_the_persons(): void
    {
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->user->id}/login-as.json")->assertOk();

        $this->patch('/settings', ['name' => 'Changed'])->assertForbidden();
        $this->delete('/settings')->assertForbidden();
        $this->get('/admin')->assertForbidden();
        $this->postJson('/profile/pro-level.json', ['key' => 'junior'])->assertForbidden();
        // …but every page they see opens, the dashboard's level card too
        $this->getJson('/profile/pro-level.json')->assertOk();
        foreach (['/dashboard', '/pdps', '/settings', '/notifications.json'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->assertNotSame('Changed', $this->user->fresh()->name);
        $this->assertNotNull($this->user->fresh());

        // Their notifications stay unread for them; the tour stays theirs to see
        $n = Notification::create(['user_id' => $this->user->id, 'title' => 'New']);
        $this->postJson("/notifications/{$n->id}/read")->assertOk();
        $this->postJson('/notifications/read-all')->assertOk();
        $this->postJson('/profile/tour-seen.json')->assertOk();
        $this->assertFalse((bool) $n->fresh()->read);
        $this->assertNull($this->user->fresh()->tour_seen_at);
    }

    public function test_a_person_who_became_an_admin_meanwhile_sends_the_admin_home(): void
    {
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->user->id}/login-as.json")->assertOk();
        $this->user->forceFill(['super_admin' => true])->save();
        $this->app['auth']->forgetGuards();

        // A change meant for their account is not made in the admin's own
        $this->postJson('/pdps.json', ['title' => 'Meant for them', 'priority' => 'High'])->assertStatus(409);
        $this->assertAuthenticatedAs($this->admin);
        $this->assertFalse(session()->has(Impersonation::KEY));
        $this->assertDatabaseMissing('pdps', ['title' => 'Meant for them']);
        $this->get('/dashboard')->assertOk();
    }

    public function test_logging_out_leaves_the_persons_other_devices_signed_in(): void
    {
        $this->user->forceFill(['remember_token' => 'their-device'])->save();
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->user->id}/login-as.json")->assertOk();

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->assertSame('their-device', $this->user->fresh()->remember_token);
    }

    public function test_an_admin_who_lost_the_role_is_signed_out_of_the_borrowed_session(): void
    {
        $this->actingAs($this->admin)->postJson("/admin/users/{$this->user->id}/login-as.json")->assertOk();
        $this->admin->forceFill(['super_admin' => false])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }
}
