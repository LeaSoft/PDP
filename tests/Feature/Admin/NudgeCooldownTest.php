<?php

namespace Tests\Feature\Admin;

use App\Models\Pdp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin panel → Mentors → Nudge: one nudge per mentor in 24 hours, from any admin. */
class NudgeCooldownTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mentor_is_nudged_once_in_24_hours(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $otherAdmin = User::factory()->create(['super_admin' => true]);
        $mentor = User::factory()->create(['name' => 'Olena']);
        $pdp = Pdp::create(['user_id' => User::factory()->create()->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $notifications = fn () => DB::table('notifications')->where('user_id', $mentor->id)->count();

        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        $this->actingAs($admin)->postJson("/admin/curators/{$mentor->id}/nudge.json")->assertAccepted();
        $this->assertSame(1, $notifications());

        // The list shows when, with the zone
        $row = collect($this->actingAs($admin)->getJson('/admin/curators.json')->assertOk()->json('data'))
            ->firstWhere('curator_id', $mentor->id);
        $this->assertTrue(Carbon::parse($row['last_nudged_at'])->equalTo(Carbon::parse('2026-12-19 10:00:00', 'UTC')));

        // Again within 24 hours, even by another admin: refused, no second notification
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:59:00', 'UTC'));
        $this->actingAs($otherAdmin)->postJson("/admin/curators/{$mentor->id}/nudge.json")
            ->assertStatus(429)
            ->assertJsonPath('message', 'Olena was already nudged in the last 24 hours. Try again later.');
        $this->assertSame(1, $notifications());

        // After 24 hours: allowed again
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:01:00', 'UTC'));
        $this->actingAs($admin)->postJson("/admin/curators/{$mentor->id}/nudge.json")->assertAccepted();
        $this->assertSame(2, $notifications());

        Carbon::setTestNow();
    }

    public function test_a_mentor_never_nudged_has_no_last_nudge(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $mentor = User::factory()->create();
        $pdp = Pdp::create(['user_id' => User::factory()->create()->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);

        $this->actingAs($admin)->getJson('/admin/curators.json')->assertOk()
            ->assertJsonPath('data.0.last_nudged_at', null)
            ->assertJsonPath('meta.nudge_cooldown_hours', 24);
    }
}
