<?php

namespace Tests\Feature\Settings;

use App\Models\Notification;
use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const ONLY_ADMIN_MESSAGE = 'You are the only admin. Give the admin role to someone else before deleting your account.';

    private function makePdp(User $owner, string $title = 'X'): Pdp
    {
        return Pdp::create([
            'user_id' => $owner->id,
            'title' => $title,
            'priority' => 'Medium',
            'status' => 'Planned',
        ]);
    }

    private function makeSkill(Pdp $pdp): PdpSkill
    {
        return PdpSkill::create(['pdp_id' => $pdp->id, 'skill' => 'Skill']);
    }

    private function makeEntry(PdpSkill $skill, User $author): PdpSkillCriterionProgress
    {
        return PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id,
            'criterion_index' => 0,
            'user_id' => $author->id,
            'note' => 'Did a thing',
        ]);
    }

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['super_admin' => true])->save();

        return $user;
    }

    public function test_user_can_delete_account()
    {
        $user = User::factory()->create();
        $pdp = $this->makePdp($user);
        $skill = $this->makeSkill($pdp);
        $entry = $this->makeEntry($skill, $user);
        $notification = Notification::create(['user_id' => $user->id, 'title' => 'Hi']);

        $this->actingAs($user)->delete('/settings')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('pdps', ['id' => $pdp->id]);
        $this->assertDatabaseMissing('pdp_skills', ['id' => $skill->id]);
        $this->assertDatabaseMissing('pdp_skill_criterion_progress', ['id' => $entry->id]);
        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    public function test_other_sessions_of_deleted_user_are_removed()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([[$user, 'phone'], [$other, 'keep']] as [$owner, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        $this->actingAs($user)->delete('/settings')->assertRedirect('/login');

        $this->assertDatabaseMissing('sessions', ['id' => 'phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'keep']);
    }

    public function test_template_created_by_user_survives()
    {
        $user = User::factory()->create();
        $template = PdpTemplate::create([
            'user_id' => $user->id,
            'title' => 'Template',
            'data' => ['skills' => []],
        ]);

        $this->actingAs($user)->delete('/settings')->assertRedirect('/login');

        $this->assertDatabaseHas('pdp_templates', ['id' => $template->id, 'user_id' => null]);
    }

    public function test_entry_in_another_users_pdp_survives()
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $pdp = $this->makePdp($owner);
        $entry = $this->makeEntry($this->makeSkill($pdp), $user);

        $this->actingAs($user)->delete('/settings')->assertRedirect('/login');

        $this->assertDatabaseHas('pdp_skill_criterion_progress', ['id' => $entry->id, 'user_id' => null]);
        $this->assertDatabaseHas('pdps', ['id' => $pdp->id]);
    }

    public function test_mentor_assignment_is_removed_but_pdp_stays()
    {
        $mentor = User::factory()->create();
        $owner = User::factory()->create();
        $pdp = $this->makePdp($owner);
        $pdp->curators()->attach($mentor->id);

        $this->actingAs($mentor)->delete('/settings')->assertRedirect('/login');

        $this->assertDatabaseMissing('pdp_curators', ['pdp_id' => $pdp->id, 'user_id' => $mentor->id]);
        $this->assertDatabaseHas('pdps', ['id' => $pdp->id]);
    }

    public function test_only_super_admin_cannot_delete_account()
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->from('/settings')->delete('/settings')
            ->assertRedirect('/settings')
            ->assertSessionHasErrors(['account' => self::ONLY_ADMIN_MESSAGE]);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_super_admin_can_delete_when_another_exists()
    {
        $admin = $this->makeSuperAdmin();
        $this->makeSuperAdmin();

        $this->actingAs($admin)->delete('/settings')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }

    public function test_guest_cannot_delete()
    {
        $this->delete('/settings')->assertRedirect('/login');
    }

    public function test_other_users_are_untouched()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $pdp = $this->makePdp($other);
        $skill = $this->makeSkill($pdp);
        $entry = $this->makeEntry($skill, $other);

        $this->actingAs($user)->delete('/settings')->assertRedirect('/login');

        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->assertDatabaseHas('pdps', ['id' => $pdp->id, 'user_id' => $other->id]);
        $this->assertDatabaseHas('pdp_skills', ['id' => $skill->id]);
        $this->assertDatabaseHas('pdp_skill_criterion_progress', ['id' => $entry->id, 'user_id' => $other->id]);
    }

    public function test_admin_entries_list_keeps_entry_of_deleted_author()
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('AdminEntriesController uses MySQL-only TIMESTAMPDIFF.');
        }

        $admin = $this->makeSuperAdmin();
        $author = User::factory()->create();
        $skill = $this->makeSkill($this->makePdp(User::factory()->create()));
        $this->makeEntry($skill, $author);
        $author->delete();

        $this->actingAs($admin)->getJson('/admin/entries.json?sort_by=user_name')
            ->assertOk()
            ->assertJsonFragment(['user_name' => 'Deleted user']);
    }
}
