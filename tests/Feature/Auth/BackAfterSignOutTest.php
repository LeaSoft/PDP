<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

/**
 * Back after a change of account (sign-out, "Log in as" and back, deleting the account)
 * must not show the previous person's pages: the browser does not store a signed-in
 * person's pages, the Inertia history is encrypted, and it is cleared on each change.
 */
class BackAfterSignOutTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_persons_pages_are_not_stored_by_the_browser(): void
    {
        $user = User::factory()->create();

        foreach (['/dashboard', '/pdps', '/pdps.json'] as $url) {
            $cache = $this->actingAs($user)->get($url)->assertOk()->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cache, $url);
        }
    }

    public function test_guest_pages_keep_the_usual_caching(): void
    {
        $cache = $this->get('/login')->assertOk()->headers->get('Cache-Control');
        $this->assertStringNotContainsString('no-store', $cache);
    }

    public function test_the_history_is_encrypted(): void
    {
        $page = $this->actingAs(User::factory()->create())->get('/dashboard')->inertiaPage();

        $this->assertTrue($page['encryptHistory']);
        $this->assertFalse($page['clearHistory']);
    }

    public function test_signing_out_clears_the_history(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertTrue($this->get('/login')->inertiaPage()['clearHistory']);
        // Once: the next page keeps the history
        $this->assertFalse($this->get('/login')->inertiaPage()['clearHistory']);
    }

    public function test_logging_in_as_someone_and_back_clears_the_history(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $user = User::factory()->create();

        $this->actingAs($admin)->postJson("/admin/users/{$user->id}/login-as.json")->assertOk();
        $this->assertTrue($this->get('/dashboard')->inertiaPage()['clearHistory']);

        $this->post('/login-as/stop')->assertRedirect('/admin/users');
        $this->assertTrue($this->get('/dashboard')->inertiaPage()['clearHistory']);
    }

    public function test_deleting_the_account_clears_the_history(): void
    {
        User::factory()->create(['super_admin' => true]);

        $this->actingAs(User::factory()->create())->delete('/settings')->assertRedirect('/login');

        $this->assertTrue($this->get('/login')->inertiaPage()['clearHistory']);
    }

    public function test_over_plain_http_away_from_localhost_the_history_stays_plain(): void
    {
        // A phone on the LAN IP has no crypto.subtle: Inertia would stop navigating
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get('http://192.168.1.10:8080/dashboard')->inertiaPage();
        $this->assertFalse($page['encryptHistory']);

        $this->assertTrue($this->get('https://pdp.example.org/dashboard')->inertiaPage()['encryptHistory']);
        $this->assertTrue($this->get('http://127.0.0.1:8080/dashboard')->inertiaPage()['encryptHistory']);
    }

    public function test_signing_in_clears_the_history(): void
    {
        // A session that ran out never cleared it: the next person must not get Back to it
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
            'auth.company_email_domains' => ['leasoft.org'],
        ]);
        $raw = ['sub' => 'google-1', 'name' => 'Olena', 'email' => 'olena@leasoft.org', 'email_verified' => true, 'hd' => 'leasoft.org'];
        Socialite::fake('google', (new SocialiteUser)->setRaw($raw)->map(['id' => 'google-1', 'name' => 'Olena', 'email' => 'olena@leasoft.org']));

        $this->get(route('google.callback'))->assertRedirect(route('dashboard', absolute: false));

        $this->assertTrue($this->get('/dashboard')->inertiaPage()['clearHistory']);
    }

    public function test_a_borrowed_session_that_ends_by_itself_clears_the_history(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $user = User::factory()->create();

        // The admin lost the role: signed out
        $this->actingAs($admin)->postJson("/admin/users/{$user->id}/login-as.json")->assertOk();
        $this->get('/dashboard');
        $admin->forceFill(['super_admin' => false])->save();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertTrue($this->get('/login')->inertiaPage()['clearHistory']);

        // The person became an admin meanwhile: the admin is back in their own account
        $admin->forceFill(['super_admin' => true])->save();
        $this->actingAs($admin)->postJson("/admin/users/{$user->id}/login-as.json")->assertOk();
        $this->get('/dashboard');
        $user->forceFill(['super_admin' => true])->save();
        $this->app['auth']->forgetGuards();
        $this->assertTrue($this->get('/dashboard')->assertOk()->inertiaPage()['clearHistory']);
    }
}
