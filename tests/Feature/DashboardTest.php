<?php

namespace Tests\Feature;

use App\Models\Pdp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
    }

    private function makePdp(User $owner): Pdp
    {
        return Pdp::create([
            'user_id' => $owner->id,
            'title' => 'X',
            'priority' => 'Medium',
            'status' => 'Planned',
        ]);
    }

    public function test_dashboard_flags_are_false_for_user_without_pdps()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $curator = User::factory()->create();
        $this->makePdp($other)->curators()->attach($curator->id);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('hasOwnPdps', false)
            ->where('hasMenteePdps', false));
    }

    public function test_dashboard_flags_own_pdp()
    {
        $user = User::factory()->create();
        $this->makePdp($user);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('hasOwnPdps', true)
            ->where('hasMenteePdps', false));
    }

    public function test_dashboard_flags_mentee_pdp()
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $this->makePdp($owner)->curators()->attach($user->id);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('hasOwnPdps', false)
            ->where('hasMenteePdps', true));
    }
}
