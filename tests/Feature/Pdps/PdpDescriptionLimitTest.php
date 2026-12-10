<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A PDP description is at most 2000 characters; an older, longer one is kept until edited. */
class PdpDescriptionLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_pdp_description_is_at_most_2000_characters(): void
    {
        $user = User::factory()->create();
        $body = ['title' => 'P', 'priority' => 'Low', 'status' => 'Planned'];

        $this->actingAs($user)->postJson('/pdps.json', $body + ['description' => str_repeat('a', 2001)])
            ->assertStatus(422)->assertJsonValidationErrors('description');
        $this->actingAs($user)->postJson('/pdps.json', $body + ['description' => str_repeat('a', 2000)])
            ->assertSuccessful();
    }

    public function test_a_longer_description_from_before_is_kept_until_edited(): void
    {
        $user = User::factory()->create();
        $long = str_repeat('b', 3000);
        $pdp = Pdp::create(['user_id' => $user->id, 'title' => 'P', 'description' => $long, 'priority' => 'Low', 'status' => 'Planned']);

        // Other fields change, the description is sent back as it was
        $this->actingAs($user)->putJson("/pdps/{$pdp->id}.json", ['title' => 'P2', 'description' => $long])->assertOk();
        $this->assertSame($long, $pdp->fresh()->description);

        // Edited but still too long: refused; shortened: saved
        $this->actingAs($user)->putJson("/pdps/{$pdp->id}.json", ['description' => $long.'c'])
            ->assertStatus(422)->assertJsonValidationErrors('description');
        $this->actingAs($user)->putJson("/pdps/{$pdp->id}.json", ['description' => str_repeat('b', 2000)])->assertOk();
    }

    public function test_a_stored_description_with_trailing_whitespace_counts_as_unchanged(): void
    {
        $user = User::factory()->create();
        $long = str_repeat('d', 2500);
        $pdp = Pdp::create(['user_id' => $user->id, 'title' => 'P', 'description' => $long."\n", 'priority' => 'Low', 'status' => 'Planned']);

        // The request is trimmed on the way in
        $this->actingAs($user)->putJson("/pdps/{$pdp->id}.json", ['title' => 'P2', 'description' => $long."\n"])->assertOk();
    }

    public function test_import_takes_at_most_2000_characters(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/pdps/import.json', [
            'pdp' => ['title' => 'I', 'priority' => 'Low', 'status' => 'Planned', 'description' => str_repeat('e', 2001)],
        ])->assertStatus(422)->assertJsonValidationErrors('pdp.description');
    }
}
