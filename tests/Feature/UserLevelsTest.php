<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserLevelsTest extends TestCase
{
    use RefreshDatabase;

    private function moderator(): User
    {
        return User::factory()->create(['name' => 'Moderator', 'email' => 'moderator@example.test', 'is_moderator' => true]);
    }

    public function test_moderator_can_list_users_with_levels(): void
    {
        $moderator = $this->moderator();
        User::factory()->create(['name' => 'Anna', 'pro_level_key' => 'middle']);
        User::factory()->create(['name' => 'Boris', 'pro_level_key' => null]);

        $response = $this->actingAs($moderator)->getJson('/users/levels.json')->assertOk();

        $this->assertSame(3, $response->json('meta.total'));
        $this->assertSame(['Anna', 'Boris', 'Moderator'], array_column($response->json('data'), 'name'));

        $anna = $response->json('data.0');
        $keys = array_keys($anna);
        sort($keys);
        $this->assertSame(['current_level_key', 'email', 'name', 'pro_level_key', 'user_id'], $keys);
        $this->assertSame('middle', $anna['pro_level_key']);

        foreach (['super_admin', 'is_moderator', 'password'] as $forbidden) {
            foreach ($response->json('data') as $row) {
                $this->assertArrayNotHasKey($forbidden, $row);
            }
        }
    }

    public function test_super_admin_can_list_users_with_levels(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['super_admin' => true])->save();

        $this->actingAs($admin)->getJson('/users/levels.json')->assertOk();
    }

    public function test_regular_user_cannot_list_users(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/users/levels.json')->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/users/levels.json')->assertRedirect('/login');
    }

    public function test_search_filters_by_name_or_email(): void
    {
        $moderator = $this->moderator();
        User::factory()->create(['name' => 'Anna', 'email' => 'anna@example.test']);
        User::factory()->create(['name' => 'Boris', 'email' => 'zorro@example.test']);

        $byName = $this->actingAs($moderator)->getJson('/users/levels.json?q=ann')->assertOk();
        $this->assertSame(['Anna'], array_column($byName->json('data'), 'name'));

        $byEmail = $this->actingAs($moderator)->getJson('/users/levels.json?q=zorro')->assertOk();
        $this->assertSame(['Boris'], array_column($byEmail->json('data'), 'name'));
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $moderator = $this->moderator();
        User::factory()->create(['name' => 'Anna', 'email' => 'anna@example.test']);
        User::factory()->create(['name' => '100%_done', 'email' => 'done@example.test']);

        foreach (['%', '_'] as $q) {
            $response = $this->actingAs($moderator)->getJson('/users/levels.json?q='.urlencode($q))->assertOk();
            $this->assertSame(['100%_done'], array_column($response->json('data'), 'name'), "q={$q}");
        }
    }

    public function test_search_treats_escape_character_literally(): void
    {
        $moderator = $this->moderator();
        User::factory()->create(['name' => 'Anna', 'email' => 'anna@example.test']);
        User::factory()->create(['name' => 'Wow!', 'email' => 'wow@example.test']);

        $response = $this->actingAs($moderator)->getJson('/users/levels.json?q='.urlencode('!'))->assertOk();
        $this->assertSame(['Wow!'], array_column($response->json('data'), 'name'));
    }

    public function test_per_page_is_clamped(): void
    {
        $moderator = $this->moderator();

        $this->actingAs($moderator)->getJson('/users/levels.json?per_page=1')->assertOk()->assertJsonPath('meta.per_page', 10);
        $this->actingAs($moderator)->getJson('/users/levels.json?per_page=999')->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    public function test_regular_user_cannot_open_levels_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/users/levels')->assertForbidden();
    }

    public function test_moderator_can_open_levels_page(): void
    {
        $this->withoutVite();

        $this->actingAs($this->moderator())
            ->get('/users/levels')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('users/Levels'));
    }

    public function test_moderator_still_cannot_reach_admin_users(): void
    {
        $this->actingAs($this->moderator())->getJson('/admin/users.json')->assertForbidden();
    }
}
