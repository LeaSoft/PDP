<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_tour_seen_sets_the_flag(): void
    {
        $user = User::factory()->create();
        $this->assertNull($user->fresh()->tour_seen_at);

        $this->actingAs($user)
            ->postJson('/profile/tour-seen.json')
            ->assertOk()
            ->assertJsonStructure(['tour_seen_at']);

        $this->assertNotNull($user->fresh()->tour_seen_at);
    }

    public function test_tour_seen_keeps_first_value(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/profile/tour-seen.json')->assertOk();
        $first = $user->fresh()->tour_seen_at;

        $this->travel(1)->hours();
        $this->actingAs($user)->postJson('/profile/tour-seen.json')->assertOk();

        $this->assertTrue($first->equalTo($user->fresh()->tour_seen_at));
    }

    public function test_guest_cannot_set_tour_seen(): void
    {
        $this->postJson('/profile/tour-seen.json')->assertUnauthorized();
    }

    public function test_auth_user_prop_exposes_flag(): void
    {
        $user = User::factory()->create()->fresh(); // fresh(): load DB defaults like a real request

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user.tour_seen_at', null));

        $this->actingAs($user)->postJson('/profile/tour-seen.json')->assertOk();

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user.tour_seen_at', fn ($value) => $value !== null));
    }
}
