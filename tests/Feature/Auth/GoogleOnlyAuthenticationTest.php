<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoogleOnlyAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_login_is_closed(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertNotFound();

        $this->assertGuest();
    }

    #[TestWith([null, false])]
    #[TestWith(['test-client-secret', true])]
    public function test_google_only_login_reflects_oauth_configuration(?string $secret, bool $googleReady): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => $secret,
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('googleConfigured', $googleReady));
    }

    public static function legacyPasswordPages(): array
    {
        return [
            ['/register'],
            ['/forgot-password'],
            ['/reset-password/old-token?email=employee%40leasoft.org'],
            ['/settings/password'],
            ['/user/confirm-password'],
        ];
    }

    #[DataProvider('legacyPasswordPages')]
    public function test_legacy_password_pages_redirect_to_login(string $url): void
    {
        foreach (['GET', 'HEAD'] as $method) {
            $this->call($method, $url)
                ->assertStatus(302)
                ->assertRedirectToRoute('login')
                ->assertSessionMissing('url.intended');
        }

        $this->actingAs(User::factory()->create());
        foreach (['GET', 'HEAD'] as $method) {
            $this->call($method, $url)->assertStatus(302)->assertRedirectToRoute('login');
        }
    }

    public function test_signed_in_user_can_leave_and_return_to_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('login'))->assertRedirectToRoute('dashboard');
        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
        $this->get(route('login'))->assertOk();
    }

    public function test_password_registration_is_closed(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@leasoft.org',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_reset_is_closed(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();
        $this->post('/reset-password', [])->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_password_settings_and_account_deletion_are_closed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNotFound();
        $this->delete('/settings/profile', ['password' => 'password'])->assertNotFound();

        $this->assertSame($user->password, $user->fresh()?->password);
    }

    public function test_password_confirmation_and_status_are_closed(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/user/confirm-password', ['password' => 'password'])
            ->assertNotFound()
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->get('/user/confirmed-password-status')->assertNotFound();
    }

    public function test_logout_everyone_clears_sessions_and_remember_me_tokens(): void
    {
        $users = User::factory()->count(2)->create();
        DB::table('sessions')->insert([
            'id' => 'some-session', 'user_id' => $users[0]->id, 'ip_address' => '10.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);

        $this->artisan('pdp:logout-everyone', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseCount('sessions', 0);
        $this->assertSame(0, User::whereNotNull('remember_token')->count());
    }
}
