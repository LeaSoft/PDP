<?php

namespace Tests\Feature\Admin;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;
use App\Services\ProfessionalLevelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin panel → Users: the current level is set by hand, the starting level stays */
class SetCurrentLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['super_admin' => true]);
        $this->user = User::factory()->create(['pro_level_key' => 'junior']);
    }

    private function closeSkills(int $n): void
    {
        $pdp = Pdp::create(['user_id' => $this->user->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'In Progress']);
        for ($i = 0; $i < $n; $i++) {
            PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => "S$i", 'priority' => 'Low', 'status' => 'Done']);
        }
    }

    private function level(): array
    {
        return app(ProfessionalLevelService::class)->current($this->user->fresh());
    }

    public function test_the_current_level_is_set_and_the_start_level_stays(): void
    {
        $this->closeSkills(2);

        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'junior_plus'])
            ->assertOk()->assertJsonPath('key', 'junior_plus');

        $this->assertSame('junior', $this->user->fresh()->pro_level_key);
        $this->assertSame('junior_plus', $this->level()['key']);
        // At the start of the level: 10 more skills to Middle
        $this->assertSame(10, $this->level()['remaining_to_next']);
        $this->assertDatabaseHas('admin_action_logs', ['action' => 'update_user_current_level', 'target_id' => $this->user->id]);
    }

    public function test_skills_closed_afterwards_move_the_level_on(): void
    {
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'junior_plus'])->assertOk();
        $this->closeSkills(10);

        $this->assertSame('middle', $this->level()['key']);
    }

    public function test_the_admin_list_shows_the_level_set_by_hand(): void
    {
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'middle'])->assertOk();

        $row = collect($this->actingAs($this->admin)->getJson('/admin/users.json')->json('data'))->firstWhere('user_id', $this->user->id);
        $this->assertSame('middle', $row['current_level_key']);
        $this->assertSame('junior', $row['pro_level_key']);
    }

    public function test_a_new_start_level_keeps_the_hand_set_level(): void
    {
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'senior'])->assertOk();
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/pro-level.json", ['level_key' => 'junior_plus'])->assertOk();

        $this->assertSame('senior', $this->level()['key']);
    }

    public function test_without_a_start_level_the_set_level_becomes_it(): void
    {
        $this->user->forceFill(['pro_level_key' => null])->save();
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'middle'])->assertOk();

        $this->assertSame('middle', $this->user->fresh()->pro_level_key);
        $this->assertSame('middle', $this->level()['key']);
    }

    public function test_progress_counts_when_set_below_the_start_level(): void
    {
        $this->user->forceFill(['pro_level_key' => 'middle'])->save();
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'junior'])->assertOk();
        $this->closeSkills(3);

        $level = $this->level();
        $this->assertSame('junior', $level['key']);
        $this->assertSame(33, $level['percent']);
    }

    public function test_others_cannot_set_it_and_an_unknown_level_is_refused(): void
    {
        $this->actingAs(User::factory()->create())->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'middle'])
            ->assertForbidden();
        $this->actingAs($this->admin)->putJson("/users/{$this->user->id}/current-level.json", ['level_key' => 'nope'])
            ->assertStatus(422);
    }
}
