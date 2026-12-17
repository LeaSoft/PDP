<?php

namespace Tests\Feature;

use App\Models\Pdp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin panel → Overview: PDPs total, active, completed and deleted */
class AdminOverviewMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdps_are_counted_by_state(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $owner = User::factory()->create();
        $make = fn (array $a = []) => Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'In Progress', ...$a]);
        $make();
        $make(['status' => 'Planned']);
        $make(['status' => 'Done']);
        $make(['is_draft' => true]);
        $make()->delete();

        $this->actingAs($admin)->getJson('/admin/dashboard')->assertOk()
            ->assertJsonPath('pdps.total', 3)
            ->assertJsonPath('pdps.active', 2)
            ->assertJsonPath('pdps.completed', 1)
            ->assertJsonPath('pdps.deleted', 1);
    }

    public function test_only_super_admins_see_the_metrics(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/admin/dashboard')->assertForbidden();
    }
}
