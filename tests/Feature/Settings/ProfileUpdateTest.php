<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_page_is_displayed()
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/Index'));
    }

    public function test_name_can_be_updated()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/settings', ['name' => 'Test User'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertSame('Test User', $user->refresh()->name);
    }

    public function test_email_in_payload_is_ignored()
    {
        $user = User::factory()->create();
        $email = $user->email;
        $verifiedAt = $user->email_verified_at;

        $this->actingAs($user)
            ->patch('/settings', ['name' => 'Test User', 'email' => 'other@leasoft.org'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $user->refresh();
        $this->assertSame('Test User', $user->name);
        $this->assertSame($email, $user->email);
        $this->assertEquals($verifiedAt, $user->email_verified_at);
    }

    #[DataProvider('invalidNames')]
    public function test_name_is_required(string $name, ?string $message)
    {
        $user = User::factory()->create();
        $original = $user->name;

        $response = $this->actingAs($user)->patch('/settings', ['name' => $name]);

        $response->assertSessionHasErrors('name');
        if ($message !== null) {
            $response->assertSessionHasErrors(['name' => $message]);
        }
        $this->assertSame($original, $user->refresh()->name);
    }

    public static function invalidNames(): array
    {
        return [
            'empty' => ['', 'Enter your name'],
            'spaces only' => ['   ', 'Enter your name'],
            'too long' => [str_repeat('a', 256), null],
        ];
    }

    public function test_name_is_trimmed()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/settings', ['name' => '  Anna  '])->assertSessionHasNoErrors();

        $this->assertSame('Anna', $user->refresh()->name);
    }

    #[DataProvider('oldSettingsUrls')]
    public function test_old_settings_urls_redirect(string $url)
    {
        $this->actingAs(User::factory()->create())->get($url)->assertRedirect('/settings');

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertRedirect('/login');
    }

    public static function oldSettingsUrls(): array
    {
        return [
            'profile' => ['/settings/profile'],
            'password' => ['/settings/password'],
            'appearance' => ['/settings/appearance'],
        ];
    }

    public function test_guest_cannot_open_or_update_settings()
    {
        $this->get('/settings')->assertRedirect('/login');
        $this->patch('/settings', ['name' => 'X'])->assertRedirect('/login');
    }
}
