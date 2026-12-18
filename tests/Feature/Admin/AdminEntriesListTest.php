<?php

namespace Tests\Feature\Admin;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin panel → Entries: status, days pending and every mentor of the entry */
class AdminEntriesListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    private User $bob;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['super_admin' => true]);
        $this->anna = User::factory()->create(['name' => 'Anna']);
        $this->bob = User::factory()->create(['name' => 'Bob']);
        $owner = User::factory()->create(['name' => 'Owner']);
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'In Progress']);
        $pdp->curators()->attach([$this->bob->id, $this->anna->id]);
        $this->skill = PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => 'S']);
    }

    private function entry(string $status, int $daysAgo, array $extra = []): PdpSkillCriterionProgress
    {
        $e = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $this->skill->pdp->user_id,
            'note' => 'n', 'status' => $status, 'approved' => $status === 'approved', ...$extra,
        ]);
        $e->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $e;
    }

    private function rows(string $query = ''): array
    {
        return $this->actingAs($this->admin)->getJson('/admin/entries.json?'.$query)->assertOk()->json('data');
    }

    public function test_rows_show_days_pending_and_all_mentors(): void
    {
        $waiting = $this->entry('pending', 5);
        $approved = $this->entry('approved', 9);
        $returned = $this->entry('rejected', 3, ['returned_by' => $this->bob->id, 'returned_at' => now()]);

        $rows = collect($this->rows())->keyBy('entry_id');
        $this->assertSame(5, $rows[$waiting->id]['days_pending']);
        $this->assertSame(['Anna', 'Bob'], $rows[$waiting->id]['mentor_names']);
        $this->assertNull($rows[$approved->id]['days_pending']);
        // Returned: the mentor who returned it
        $this->assertSame(['Bob'], $rows[$returned->id]['mentor_names']);
    }

    public function test_filters_by_status_age_and_mentor(): void
    {
        $returned = $this->entry('rejected', 3);
        $old = $this->entry('pending', 10);
        $this->entry('pending', 2);

        $this->assertSame([$returned->id], array_column($this->rows('status=rejected'), 'entry_id'));
        $this->assertSame([$old->id], array_column($this->rows('status=pending&older_than=7'), 'entry_id'));
        $this->assertCount(3, $this->rows('curator_id='.$this->anna->id));
        $this->assertCount(0, $this->rows('curator_id='.$this->admin->id));
    }

    public function test_sorted_by_days_pending_the_longest_waiting_first(): void
    {
        $oldDone = $this->entry('approved', 30);
        $newDone = $this->entry('approved', 1);
        $short = $this->entry('pending', 2);
        $long = $this->entry('pending', 12);

        $ids = array_column($this->rows('sort_by=days_pending&sort_dir=desc'), 'entry_id');
        // Then the rest, newest first
        $this->assertSame([$long->id, $short->id, $newDone->id, $oldDone->id], $ids);
    }
}
