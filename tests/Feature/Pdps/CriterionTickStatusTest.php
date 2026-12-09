<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What ticking a win criterion does to the skill's status. */
class CriterionTickStatusTest extends TestCase
{
    use RefreshDatabase;

    private function skill(User $owner, string $status, array $done): PdpSkill
    {
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);

        return PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'SQL', 'priority' => 'Medium', 'status' => $status,
            'criteria' => json_encode(array_map(fn ($d, $i) => ['text' => "C$i", 'done' => $d], $done, array_keys($done))),
        ]);
    }

    private function tick(User $user, PdpSkill $skill, int $index, bool $done): string
    {
        $this->actingAs($user)
            ->patchJson("/pdps/{$skill->pdp_id}/skills/{$skill->id}/criteria/{$index}/done.json", ['done' => $done])
            ->assertOk();

        return $skill->fresh()->status;
    }

    public function test_last_tick_makes_the_skill_done_and_an_untick_brings_it_back(): void
    {
        $owner = User::factory()->create();
        $skill = $this->skill($owner, 'Planned', [false, true]);

        $this->assertSame('Done', $this->tick($owner, $skill, 0, true));
        $this->assertSame('In Progress', $this->tick($owner, $skill, 1, false));
    }

    public function test_a_tick_keeps_a_blocked_skill_blocked(): void
    {
        $owner = User::factory()->create();
        $skill = $this->skill($owner, 'Blocked', [false, false]);

        $this->assertSame('Blocked', $this->tick($owner, $skill, 0, true));
        $this->assertSame('Blocked', $this->tick($owner, $skill, 1, true));
    }

    public function test_a_tick_does_not_take_a_done_skill_back(): void
    {
        $owner = User::factory()->create();
        // Set to Done by hand with criteria still open
        $skill = $this->skill($owner, 'Done', [false, false, false]);

        $this->assertSame('Done', $this->tick($owner, $skill, 0, true));
    }
}
