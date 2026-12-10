<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** People pickers: user search with levels, "you" first on request, team-size limit. */
class UsersSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_have_the_live_level_and_leave_you_out_by_default(): void
    {
        $me = User::factory()->create(['name' => 'Helen']);
        // Starting level Middle (19) + 16 closed skills = 35 → Senior; a stale stored level is ignored
        $dmytro = User::factory()->create(['name' => 'Dmytro Koval', 'pro_level_key' => 'middle', 'current_level_key' => 'junior']);
        User::factory()->create(['name' => 'Andrii', 'pro_level_key' => 'junior_plus']);
        User::factory()->create(['name' => 'Bohdan']);

        $pdp = Pdp::create(['user_id' => $dmytro->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'Planned']);
        $draft = Pdp::create(['user_id' => $dmytro->id, 'title' => 'D', 'priority' => 'Low', 'status' => 'Planned', 'is_draft' => true]);
        foreach (range(1, 16) as $i) {
            PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => "S{$i}", 'priority' => 'Low', 'status' => 'Done', 'order_column' => $i]);
        }
        // Skills closed in a draft don't count
        PdpSkill::create(['pdp_id' => $draft->id, 'skill' => 'X', 'priority' => 'Low', 'status' => 'Done', 'order_column' => 0]);

        $this->actingAs($me)->getJson('/users.search.json')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.name', 'Andrii')
            ->assertJsonPath('0.level', 'Strong Junior')
            ->assertJsonPath('1.level', 'Junior')
            ->assertJsonPath('2.name', 'Dmytro Koval')
            ->assertJsonPath('2.level', 'Senior')
            ->assertJsonMissingPath('0.pro_level_key');
    }

    public function test_search_text_is_matched_literally(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['name' => '50% Off', 'email' => 'off@leasoft.org']);
        User::factory()->create(['name' => '500 Club', 'email' => 'club@leasoft.org']);
        User::factory()->create(['name' => 'a_b', 'email' => 'ab1@leasoft.org']);
        User::factory()->create(['name' => 'axb', 'email' => 'ab2@leasoft.org']);
        User::factory()->create(['name' => 'back\\slash!', 'email' => 'bs@leasoft.org']);

        $this->actingAs($me)->getJson('/users.search.json?q='.urlencode('50%'))
            ->assertJsonCount(1)->assertJsonPath('0.name', '50% Off');
        $this->actingAs($me)->getJson('/users.search.json?q=a_b')
            ->assertJsonCount(1)->assertJsonPath('0.name', 'a_b');
        $this->actingAs($me)->getJson('/users.search.json?q='.urlencode('k\\s'))
            ->assertJsonCount(1)->assertJsonPath('0.email', 'bs@leasoft.org');
        $this->actingAs($me)->getJson('/users.search.json?q='.urlencode('h!'))
            ->assertJsonCount(1)->assertJsonPath('0.email', 'bs@leasoft.org');
    }

    public function test_include_me_puts_you_first(): void
    {
        // Fixed emails: a random one like "hannah.x@example.org" would match "ann" too
        $me = User::factory()->create(['name' => 'Zoe', 'email' => 'zoe@leasoft.org', 'pro_level_key' => 'middle']);
        User::factory()->create(['name' => 'Anna', 'email' => 'anna@leasoft.org']);

        $this->actingAs($me)->getJson('/users.search.json?include_me=1')
            ->assertJsonPath('0.id', $me->id)
            ->assertJsonPath('0.level', 'Middle')
            ->assertJsonPath('1.name', 'Anna');

        // A search that doesn't match you leaves you out
        $this->actingAs($me)->getJson('/users.search.json?include_me=1&q=ann')
            ->assertJsonCount(1)->assertJsonPath('0.name', 'Anna');
    }

    public function test_limit_allows_the_whole_team_up_to_100(): void
    {
        $me = User::factory()->create();
        User::factory()->count(30)->create();

        $this->actingAs($me)->getJson('/users.search.json')->assertJsonCount(10);
        $this->actingAs($me)->getJson('/users.search.json?limit=100')->assertJsonCount(30);
    }
}
