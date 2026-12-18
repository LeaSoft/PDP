<?php

namespace Tests\Feature\Admin;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin panel → PDPs: every plan, drafts included, with mentors, status and skills */
class AdminPdpsListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $anna;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['super_admin' => true]);
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->anna = User::factory()->create(['name' => 'Anna']);
        $this->bob = User::factory()->create(['name' => 'Bob']);
    }

    private function pdp(array $a = []): Pdp
    {
        return Pdp::create(['user_id' => $this->owner->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'In Progress', ...$a]);
    }

    private function rows(string $query = ''): array
    {
        return $this->actingAs($this->admin)->getJson('/admin/pdps.json?'.$query)->assertOk()->json('data');
    }

    public function test_a_row_has_all_mentors_status_skills_and_pending(): void
    {
        $pdp = $this->pdp();
        $pdp->curators()->attach([$this->bob->id, $this->anna->id]);
        $skill = PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => 'S1']);
        PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => 'S2']);
        PdpSkillCriterionProgress::create(['pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $this->owner->id, 'note' => 'n', 'status' => 'pending']);

        $row = $this->rows()[0];
        $this->assertSame(['Anna', 'Bob'], $row['mentor_names']);
        $this->assertSame('In Progress', $row['status']);
        $this->assertSame(2, $row['skills_count']);
        $this->assertSame(1, $row['pending_entries_count']);
        $this->assertFalse($row['is_draft']);
    }

    public function test_a_draft_is_listed_for_its_future_owner_and_mentors(): void
    {
        $this->pdp([
            'user_id' => $this->anna->id, 'is_draft' => true,
            'draft_owner_id' => $this->owner->id, 'draft_mentor_ids' => [$this->bob->id],
        ]);

        $row = $this->rows()[0];
        $this->assertTrue($row['is_draft']);
        $this->assertSame('Owner', $row['owner_name']);
        $this->assertSame(['Bob'], $row['mentor_names']);
    }

    public function test_a_draft_without_an_owner_shows_none(): void
    {
        $this->pdp(['user_id' => $this->anna->id, 'is_draft' => true]);

        $this->assertNull($this->rows()[0]['owner_name']);
    }

    public function test_filters_by_status(): void
    {
        $active = $this->pdp();
        $done = $this->pdp(['status' => 'Done']);
        $draft = $this->pdp(['is_draft' => true]);
        $this->pdp()->delete();

        $ids = fn (string $q) => array_column($this->rows($q), 'pdp_id');
        $this->assertEqualsCanonicalizing([$active->id, $done->id, $draft->id], $ids(''));
        $this->assertSame([$active->id], $ids('status=active'));
        $this->assertSame([$done->id], $ids('status=done'));
        $this->assertSame([$draft->id], $ids('status=draft'));
    }
}
