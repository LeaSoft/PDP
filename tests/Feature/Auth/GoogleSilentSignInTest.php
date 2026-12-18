<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * `/signin/auto`: Hub's "Auto sign-in" link. Only whether Google shows a screen changes; who may
 * sign in is still decided by the callback, exactly as for the button.
 */
class GoogleSilentSignInTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'auth.google_silent';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
            'auth.company_email_domains' => ['leasoft.org'],
        ]);
    }

    /** The real authorize URL: Socialite builds it locally, nothing goes to Google. */
    private function authorizeQuery(string $location): array
    {
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    private function freshMarker(): array
    {
        return [self::MARKER => now()->addSeconds(120)->getTimestamp()];
    }

    private function fakeGoogleAccount(array $claims = []): void
    {
        $raw = array_filter(array_merge([
            'sub' => 'google-123',
            'name' => 'Olena Koval',
            'email' => 'olena@leasoft.org',
            'email_verified' => true,
            'hd' => 'leasoft.org',
        ], $claims), fn ($value) => $value !== null);

        Socialite::fake('google', (new SocialiteUser)->setRaw($raw)->map([
            'id' => $raw['sub'],
            'name' => $raw['name'],
            'email' => $raw['email'],
        ]));
    }

    public function test_guest_is_sent_to_google_with_prompt_none_and_gets_a_marker(): void
    {
        $response = $this->get('/signin/auto');

        $response->assertRedirect();
        $query = $this->authorizeQuery((string) $response->headers->get('Location'));
        $this->assertSame('none', $query['prompt']);
        $this->assertSame('leasoft.org', $query['hd']);
        $this->assertSame('http://localhost/auth/google/callback', $query['redirect_uri']);
        $this->assertArrayNotHasKey('login_hint', $query);

        $marker = session(self::MARKER);
        $this->assertIsInt($marker);
        $this->assertGreaterThan(now()->getTimestamp(), $marker);
        $this->assertLessThanOrEqual(now()->addSeconds(120)->getTimestamp(), $marker);
        // Not a return address after sign-in
        $response->assertSessionMissing('url.intended');
    }

    public function test_signed_in_user_goes_straight_to_the_dashboard(): void
    {
        Socialite::fake('google');

        $this->actingAs(User::factory()->create())
            ->get('/signin/auto')
            ->assertRedirectToRoute('dashboard')
            ->assertSessionMissing(self::MARKER);
    }

    public function test_without_a_google_client_the_hub_link_opens_the_login_page(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/signin/auto')
            ->assertRedirectToRoute('login')
            ->assertSessionMissing(self::MARKER);
    }

    public function test_the_button_still_asks_which_account_and_drops_the_marker(): void
    {
        $response = $this->withSession($this->freshMarker())->get(route('google.redirect'));

        $query = $this->authorizeQuery((string) $response->headers->get('Location'));
        $this->assertSame('select_account', $query['prompt']);
        $this->assertSame('leasoft.org', $query['hd']);
        $response->assertSessionMissing(self::MARKER);
    }

    #[TestWith(['login_required'])]
    #[TestWith(['interaction_required'])]
    #[TestWith(['account_selection_required'])]
    #[TestWith(['consent_required'])]
    #[TestWith(['access_denied'])]
    public function test_google_declining_a_silent_attempt_shows_the_plain_login_page(string $error): void
    {
        $this->withSession($this->freshMarker())
            ->get(route('google.callback', ['error' => $error, 'state' => 'x']))
            ->assertRedirectToRoute('login')
            ->assertSessionHasNoErrors()
            ->assertSessionMissing(self::MARKER);

        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->missing('errors.google'));
        $this->assertGuest();
    }

    public function test_a_google_error_without_the_marker_is_shown_as_before(): void
    {
        $this->get(route('google.callback', ['error' => 'login_required']))
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);

        $this->assertGuest();
    }

    public function test_an_expired_marker_does_not_hide_the_error(): void
    {
        $this->withSession([self::MARKER => now()->subSecond()->getTimestamp()])
            ->get(route('google.callback', ['error' => 'login_required']))
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.'])
            ->assertSessionMissing(self::MARKER);
    }

    public function test_the_marker_is_used_once(): void
    {
        $this->withSession($this->freshMarker())
            ->get(route('google.callback', ['error' => 'login_required']))
            ->assertSessionHasNoErrors();

        $this->get(route('google.callback', ['error' => 'login_required']))
            ->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);
    }

    public function test_silent_sign_in_lets_a_company_account_in(): void
    {
        $user = User::factory()->create(['email' => 'olena@leasoft.org']);
        $user->forceFill(['google_id' => 'google-123'])->save();
        $this->fakeGoogleAccount();

        $this->withSession($this->freshMarker())
            ->get(route('google.callback'))
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionMissing(self::MARKER);

        $this->assertAuthenticatedAs($user);
    }

    #[TestWith([['email' => 'olena@gmail.com', 'hd' => null]])]
    #[TestWith([['hd' => null]])]
    #[TestWith([['email_verified' => false]])]
    public function test_silent_sign_in_runs_the_same_access_checks(array $claims): void
    {
        $this->fakeGoogleAccount($claims);

        $this->withSession($this->freshMarker())
            ->get(route('google.callback'))
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors('google')
            ->assertSessionMissing(self::MARKER);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_over_the_limit_the_hub_link_opens_the_plain_login_page(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get('/signin/auto')->assertRedirect();
        }

        $response = $this->get('/signin/auto');
        $response->assertRedirectToRoute('login')->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('accounts.google.com', (string) $response->headers->get('Location'));
    }

    public function test_hub_traffic_does_not_use_up_the_button_callback_limit(): void
    {
        // Full round trips, as many as `/signin/auto` allows: each comes back through the callback
        for ($i = 0; $i < 20; $i++) {
            $this->get('/signin/auto')->assertRedirect();
            $this->get(route('google.callback', ['error' => 'login_required']))
                ->assertRedirectToRoute('login')
                ->assertSessionHasNoErrors();
        }
        $this->flushSession();

        // The button's callback counter is still untouched: all 20 of its requests get through
        for ($i = 0; $i < 20; $i++) {
            $this->get(route('google.callback', ['error' => 'access_denied']))
                ->assertRedirectToRoute('login')
                ->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);
        }
    }

    public function test_the_button_callback_is_still_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get(route('google.callback', ['error' => 'access_denied']))->assertRedirectToRoute('login');
        }

        $this->get(route('google.callback', ['error' => 'access_denied']))->assertTooManyRequests();
    }

    public function test_an_expired_marker_is_counted_against_the_button_callback_limit(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->withSession([self::MARKER => now()->subSecond()->getTimestamp()])
                ->get(route('google.callback', ['error' => 'login_required']));
        }

        $this->get(route('google.callback', ['error' => 'access_denied']))->assertTooManyRequests();
    }
}
