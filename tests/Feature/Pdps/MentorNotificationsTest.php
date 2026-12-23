<?php

namespace Tests\Feature\Pdps;

use App\Models\Notification;
use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mentors are told when they are made mentors of a PDP, when the owner adds a progress
 * entry and when a returned entry is sent again. Never the one who did it, never for a draft.
 */
class MentorNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function notes(User $user)
    {
        return Notification::query()->where('user_id', $user->id)->orderBy('id')->get();
    }

    private function pdpWithSkill(User $owner, array $mentors): array
    {
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'QA Plan', 'priority' => 'High', 'status' => 'In Progress']);
        $pdp->curators()->attach(array_map(fn (User $m) => $m->id, $mentors));
        $skill = PdpSkill::create([
            'pdp_id' => $pdp->id, 'skill' => 'SQL and indexes', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A'], ['text' => 'B']]),
        ]);

        return [$pdp, $skill];
    }

    public function test_every_mentor_is_told_about_a_new_entry(): void
    {
        $owner = User::factory()->create(['name' => 'Petro']);
        $olena = User::factory()->create();
        $ivan = User::factory()->create();
        [$pdp, $skill] = $this->pdpWithSkill($owner, [$olena, $ivan]);

        $id = $this->actingAs($owner)
            ->postJson("/pdps/{$pdp->id}/skills/{$skill->id}/criteria/1/progress.json", ['note' => 'Indexed the reports'])
            ->assertCreated()->json('id');

        foreach ([$olena, $ivan] as $mentor) {
            $note = $this->notes($mentor)->sole();
            $this->assertSame('New progress entry', $note->title);
            $this->assertSame('Petro added a progress entry in “SQL and indexes”', $note->message);
            $this->assertSame('entry', $note->type);
            $this->assertSame("/pdps/{$pdp->id}?skill={$skill->id}&criterion=1&entry={$id}", $note->url);
            $this->assertFalse((bool) $note->read);
        }
        // The owner who added it gets nothing
        $this->assertCount(0, $this->notes($owner));
    }

    public function test_mentors_are_told_when_a_returned_entry_is_sent_again_but_not_about_other_edits(): void
    {
        $owner = User::factory()->create(['name' => 'Petro']);
        $mentor = User::factory()->create(['name' => 'Olena']);
        [$pdp, $skill] = $this->pdpWithSkill($owner, [$mentor]);
        $e = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $skill->id, 'criterion_index' => 0, 'user_id' => $owner->id, 'note' => 'v1', 'status' => 'pending',
        ]);
        $base = "/pdps/{$pdp->id}/skills/{$skill->id}/criteria/0/progress/{$e->id}";

        // Editing an entry that is still waiting: not news for the mentor
        $this->actingAs($owner)->patchJson("{$base}.json", ['note' => 'v2'])->assertOk();
        $this->assertCount(0, $this->notes($mentor));

        // Returned, then changed: sent again
        $this->actingAs($mentor)->patchJson("{$base}/comment.json", ['comment' => 'Add the plan'])->assertOk();
        $this->actingAs($owner)->patchJson("{$base}.json", ['note' => 'v3 with the plan'])->assertOk();

        $note = $this->notes($mentor)->sole();
        $this->assertSame('Entry sent again', $note->title);
        $this->assertSame('Petro changed a returned progress entry in “SQL and indexes” and sent it again', $note->message);
        $this->assertSame("/pdps/{$pdp->id}?skill={$skill->id}&criterion=0&entry={$e->id}", $note->url);
        // The owner got only the "returned" one from the mentor
        $this->assertSame(['Your entry was returned'], $this->notes($owner)->pluck('title')->all());
    }

    public function test_a_mentor_added_to_a_pdp_is_told_once(): void
    {
        $owner = User::factory()->create(['name' => 'Petro']);
        $olena = User::factory()->create(['name' => 'Olena']);
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'QA Plan', 'priority' => 'High', 'status' => 'In Progress']);

        $this->actingAs($owner)->postJson("/pdps/{$pdp->id}/assign-curator.json", ['email' => $olena->email])->assertOk();
        // Already a mentor: no second notification
        $this->actingAs($owner)->postJson("/pdps/{$pdp->id}/assign-curator.json", ['email' => $olena->email])->assertOk();

        $note = $this->notes($olena)->sole();
        $this->assertSame('You are a mentor', $note->title);
        $this->assertSame('Petro added you as a mentor of “QA Plan”', $note->message);
        $this->assertSame("/pdps/{$pdp->id}", $note->url);
        $this->assertCount(0, $this->notes($owner));
    }

    public function test_mentors_of_a_pdp_created_for_someone_else_are_told_but_not_its_creator(): void
    {
        $creator = User::factory()->create(['name' => 'Olena']);
        $mentee = User::factory()->create(['name' => 'Petro']);
        $ivan = User::factory()->create();

        $id = $this->actingAs($creator)->postJson('/pdps.json', [
            'title' => 'QA Plan', 'priority' => 'High', 'status' => 'Planned',
            'owner_id' => $mentee->id, 'mentor_ids' => [$creator->id, $ivan->id],
        ])->assertCreated()->json('id');

        $note = $this->notes($ivan)->sole();
        $this->assertSame('Olena added you as a mentor of Petro’s PDP “QA Plan”', $note->message);
        $this->assertSame("/pdps/{$id}", $note->url);
        // The creator stays a mentor but did it themselves; the owner gets "New PDP for you" only
        $this->assertCount(0, $this->notes($creator));
        $this->assertSame(['New PDP for you'], $this->notes($mentee)->pluck('title')->all());
    }

    public function test_a_draft_tells_nobody_until_it_is_published(): void
    {
        $creator = User::factory()->create(['name' => 'Olena']);
        $mentee = User::factory()->create(['name' => 'Petro']);
        $ivan = User::factory()->create();

        $id = $this->actingAs($creator)->postJson('/pdps.json', [
            'title' => 'QA Plan', 'priority' => 'High', 'status' => 'Planned', 'draft' => true,
            'owner_id' => $mentee->id, 'mentor_ids' => [$creator->id],
        ])->assertCreated()->json('id');
        $this->actingAs($creator)->postJson("/pdps/{$id}/assign-curator.json", ['email' => $ivan->email])->assertOk();
        $this->assertSame(0, Notification::query()->count());

        $this->actingAs($creator)->postJson("/pdps/{$id}/publish.json")->assertOk();

        $this->assertSame(['Olena added you as a mentor of Petro’s PDP “QA Plan”'], $this->notes($ivan)->pluck('message')->all());
        $this->assertCount(0, $this->notes($creator));
        $this->assertSame(['New PDP for you'], $this->notes($mentee)->pluck('title')->all());
    }
}
