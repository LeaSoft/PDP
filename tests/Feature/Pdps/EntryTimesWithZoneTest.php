<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Times stored in UTC are sent with the zone: without it the browser reads them as local
 * time, and in Kyiv the mentor saw an entry made at 20:44 as 18:44.
 */
class EntryTimesWithZoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_waiting_entries_and_last_activity_are_sent_with_the_zone(): void
    {
        $owner = User::factory()->create();
        $mentor = User::factory()->create();
        $admin = User::factory()->create(['super_admin' => true]);
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach($mentor->id);
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'S', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A']]),
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-19 18:44:40', 'UTC'));
        PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => 'n', 'status' => 'pending',
        ]);
        Carbon::setTestNow();

        $same = fn (?string $at) => $this->assertTrue(
            $at !== null && Carbon::parse($at)->equalTo(Carbon::parse('2026-12-19 18:44:40', 'UTC')) && preg_match('/(Z|[+-]\d{2}:\d{2})$/', $at) === 1,
            "Expected 2026-12-19 18:44:40 UTC with a zone, got: {$at}"
        );

        $same($this->actingAs($mentor)->getJson('/dashboard/pending-approvals.json')->assertOk()->json('0.created_at'));
        $same($this->actingAs($mentor)->getJson("/curator/mentees/{$owner->id}/pending-approvals.json")->assertOk()->json('0.created_at'));

        $rows = collect($this->actingAs($admin)->getJson('/admin/users.json')->assertOk()->json('data'));
        $same($rows->firstWhere('user_id', $owner->id)['last_activity_at'] ?? null);
        // No entries yet: still null
        $mentorRow = $rows->firstWhere('user_id', $mentor->id);
        $this->assertNotNull($mentorRow);
        $this->assertNull($mentorRow['last_activity_at']);
    }
}
