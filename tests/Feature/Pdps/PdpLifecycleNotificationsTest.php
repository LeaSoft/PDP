<?php

namespace Tests\Feature\Pdps;

use App\Models\Notification;
use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The rest of the notifications: removed as a mentor; PDP closed, reopened, deleted, restored;
 * level and roles changed by someone else; a weekly reminder of entries waiting for approval.
 */
class PdpLifecycleNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $olena;

    private User $ivan;

    private Pdp $pdp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Petro']);
        $this->olena = User::factory()->create(['name' => 'Olena']);
        $this->ivan = User::factory()->create(['name' => 'Ivan']);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'QA Plan', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach([$this->olena->id, $this->ivan->id]);
    }

    private function messages(User $user): array
    {
        return Notification::query()->where('user_id', $user->id)->orderBy('id')->pluck('message')->all();
    }

    public function test_a_removed_mentor_is_told_without_a_link(): void
    {
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}/curators/{$this->olena->id}.json")->assertNoContent();
        // Removing again (no longer a mentor): nothing new
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}/curators/{$this->olena->id}.json")->assertNoContent();

        $note = Notification::query()->where('user_id', $this->olena->id)->sole();
        $this->assertSame('Petro removed you from the mentors of “QA Plan”', $note->message);
        $this->assertNull($note->url);
        $this->assertSame([], $this->messages($this->ivan));
    }

    public function test_closing_and_reopening_tell_everyone_but_the_one_who_did_it(): void
    {
        $this->actingAs($this->olena)->postJson("/pdps/{$this->pdp->id}/close.json", ['summary' => 'Done'])->assertOk();
        $this->actingAs($this->owner)->postJson("/pdps/{$this->pdp->id}/reopen.json")->assertOk();

        $this->assertSame(['Olena closed the PDP “QA Plan”'], $this->messages($this->owner));
        $this->assertSame(['Petro reopened the PDP “QA Plan”'], $this->messages($this->olena));
        $this->assertSame(['Olena closed the PDP “QA Plan”', 'Petro reopened the PDP “QA Plan”'], $this->messages($this->ivan));
        $this->assertSame("/pdps/{$this->pdp->id}", Notification::query()->where('user_id', $this->ivan->id)->first()->url);
    }

    public function test_deleting_tells_the_mentors_why_and_restoring_tells_everyone(): void
    {
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}.json", ['reason' => 'duplicate'])->assertNoContent();

        foreach ([$this->olena, $this->ivan] as $mentor) {
            $note = Notification::query()->where('user_id', $mentor->id)->sole();
            $this->assertSame('Petro deleted the PDP “QA Plan”: Duplicate PDP', $note->message);
            $this->assertNull($note->url);
        }
        $this->assertSame([], $this->messages($this->owner));

        $admin = User::factory()->create(['super_admin' => true]);
        $this->actingAs($admin)->postJson("/admin/deleted-pdps/{$this->pdp->id}/restore.json")->assertOk();

        foreach ([$this->owner, $this->olena, $this->ivan] as $person) {
            $this->assertContains('An admin restored the deleted PDP “QA Plan”', $this->messages($person));
        }
        $this->assertSame([], $this->messages($admin));
    }

    public function test_a_deleted_draft_tells_nobody(): void
    {
        $draft = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Draft', 'priority' => 'Low', 'status' => 'Planned', 'is_draft' => true]);

        $this->actingAs($this->owner)->deleteJson("/pdps/{$draft->id}.json")->assertNoContent();

        $this->assertSame(0, Notification::query()->count());
    }

    public function test_a_level_set_by_a_moderator_is_told_but_not_your_own_or_an_unchanged_one(): void
    {
        $moderator = User::factory()->create(['name' => 'Maria', 'is_moderator' => true]);

        $this->actingAs($moderator)->putJson("/users/{$this->owner->id}/pro-level.json", ['level_key' => 'middle'])->assertOk();
        // The same again: no news
        $this->actingAs($moderator)->putJson("/users/{$this->owner->id}/pro-level.json", ['level_key' => 'middle'])->assertOk();
        $this->actingAs($moderator)->putJson("/users/{$this->owner->id}/current-level.json", ['level_key' => 'senior'])->assertOk();

        $this->assertSame([
            'Maria set your starting level to Middle',
            'Maria set your professional level to Senior',
        ], $this->messages($this->owner));

        // A moderator changing their own level is not told about it
        $this->actingAs($moderator)->putJson("/users/{$moderator->id}/current-level.json", ['level_key' => 'junior'])->assertOk();
        $this->assertSame([], $this->messages($moderator));
    }

    public function test_roles_given_and_taken_are_told(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);

        $this->actingAs($admin)->putJson("/admin/users/{$this->owner->id}/roles.json", ['is_moderator' => true])->assertOk();
        // Unchanged: nothing
        $this->actingAs($admin)->putJson("/admin/users/{$this->owner->id}/roles.json", ['is_moderator' => true, 'super_admin' => false])->assertOk();
        $this->actingAs($admin)->putJson("/admin/users/{$this->owner->id}/roles.json", ['is_moderator' => false])->assertOk();

        $this->assertSame([
            'You are a moderator now: you can create and edit skill templates and set levels',
            'You are no longer a moderator',
        ], $this->messages($this->owner));
    }

    public function test_mentors_are_reminded_of_entries_waiting_more_than_a_week_once_a_week(): void
    {
        $skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'SQL', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B']]),
        ]);
        $entry = fn (int $index, string $status, string $at) => PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => $index, 'user_id' => $this->owner->id,
            'note' => 'n', 'status' => $status,
        ])->forceFill(['created_at' => Carbon::parse($at)])->save();

        Carbon::setTestNow(Carbon::parse('2026-12-21 08:00:00', 'UTC'));
        $entry(0, 'pending', '2026-12-10 10:00:00');   // waits 11 days
        $entry(1, 'pending', '2026-12-12 10:00:00');   // waits 9 days
        $entry(0, 'pending', '2026-12-20 10:00:00');   // 1 day: not yet
        $entry(1, 'approved', '2026-12-01 10:00:00');  // not waiting
        $entry(5, 'pending', '2026-12-01 10:00:00');   // a removed criterion: doesn't count

        $this->artisan('pdp:remind-waiting-approvals')->assertSuccessful();

        foreach ([$this->olena, $this->ivan] as $mentor) {
            $note = Notification::query()->where('user_id', $mentor->id)->sole();
            $this->assertSame('2 progress entries have been waiting for your approval for more than 7 days', $note->message);
            $this->assertSame('/dashboard?tab=mentees', $note->url);
        }
        $this->assertSame([], $this->messages($this->owner));

        // The next days: not again until a week has passed
        Carbon::setTestNow(Carbon::parse('2026-12-24 08:00:00', 'UTC'));
        $this->artisan('pdp:remind-waiting-approvals')->assertSuccessful();
        $this->assertCount(1, $this->messages($this->olena));

        // A week later, the run a few seconds early: reminded again
        Carbon::setTestNow(Carbon::parse('2026-12-28 07:59:55', 'UTC'));
        $this->artisan('pdp:remind-waiting-approvals')->assertSuccessful();
        $this->assertCount(2, $this->messages($this->olena));

        // A closed PDP waits for nothing
        Notification::query()->delete();
        $this->pdp->update(['status' => 'Done']);
        Carbon::setTestNow(Carbon::parse('2027-01-10 08:00:00', 'UTC'));
        $this->artisan('pdp:remind-waiting-approvals')->assertSuccessful();
        $this->assertSame(0, Notification::query()->count());

        Carbon::setTestNow();
    }
}
