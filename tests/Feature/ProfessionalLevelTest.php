<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfessionalLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_levels_have_titles_and_descriptions(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/profile/pro-level.json')
            ->assertOk()
            ->assertJsonPath('levels', [
                ['key' => 'junior', 'title' => 'Junior', 'description' => 'Works with guidance', 'threshold' => 0],
                ['key' => 'junior_plus', 'title' => 'Strong Junior', 'description' => 'Works on own tasks', 'threshold' => 9],
                ['key' => 'middle', 'title' => 'Middle', 'description' => 'Works independently', 'threshold' => 19],
                ['key' => 'senior', 'title' => 'Senior', 'description' => 'Leads the team and quality', 'threshold' => 35],
            ]);
    }

    public function test_level_without_description_gets_empty_string(): void
    {
        config(['pro_levels.levels' => [['key' => 'x', 'title' => 'X', 'threshold' => 0]]]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/profile/pro-level.json')->assertOk();

        $this->assertSame('', $response->json('levels.0.description'));
    }

    public function test_user_sets_starting_level_once(): void
    {
        $user = User::factory()->create(['pro_level_key' => null]);

        $this->actingAs($user)
            ->postJson('/profile/pro-level.json', ['level_key' => 'junior_plus'])
            ->assertOk();
        $this->assertSame('junior_plus', $user->fresh()->pro_level_key);

        $this->actingAs($user)
            ->postJson('/profile/pro-level.json', ['level_key' => 'middle'])
            ->assertStatus(422)
            ->assertJson(['message' => 'Initial level already set']);
        $this->assertSame('junior_plus', $user->fresh()->pro_level_key);
    }

    public function test_unknown_level_key_is_rejected(): void
    {
        $user = User::factory()->create(['pro_level_key' => null]);

        $this->actingAs($user)
            ->postJson('/profile/pro-level.json', ['level_key' => 'wizard'])
            ->assertStatus(422);
    }

    public function test_unknown_level_key_is_rejected_when_setting_for_user(): void
    {
        $moderator = User::factory()->create(['is_moderator' => true]);
        $user = User::factory()->create(['pro_level_key' => 'junior']);

        $this->actingAs($moderator)
            ->putJson("/users/{$user->id}/pro-level.json", ['level_key' => 'wizard'])
            ->assertStatus(422);
        $this->assertSame('junior', $user->fresh()->pro_level_key);
    }

    public function test_moderator_and_super_admin_can_set_level_for_user(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->forceFill(['super_admin' => true])->save();
        $moderator = User::factory()->create(['is_moderator' => true]);

        foreach ([$moderator, $superAdmin] as $actor) {
            $user = User::factory()->create(['pro_level_key' => 'junior']);

            $this->actingAs($actor)
                ->putJson("/users/{$user->id}/pro-level.json", ['level_key' => 'middle'])
                ->assertOk();
            $this->assertSame('middle', $user->fresh()->pro_level_key);
            $this->assertDatabaseHas('admin_action_logs', [
                'admin_user_id' => $actor->id,
                'action' => 'update_user_pro_level',
                'target_id' => $user->id,
                'meta' => json_encode(['from' => 'junior', 'to' => 'middle']),
            ]);
        }
    }

    public function test_regular_user_cannot_set_level_for_another_user(): void
    {
        $actor = User::factory()->create();
        $user = User::factory()->create(['pro_level_key' => 'junior']);

        $this->actingAs($actor)
            ->putJson("/users/{$user->id}/pro-level.json", ['level_key' => 'middle'])
            ->assertForbidden();
        $this->assertSame('junior', $user->fresh()->pro_level_key);
        $this->assertDatabaseCount('admin_action_logs', 0);
    }
}
