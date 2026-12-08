<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Create PDP page: publish / draft, "PDP for", mentors, blocked reason, picked template skills. */
class PdpCreatePageTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $user)
    {
        return $this->actingAs($user)
            ->withSession(['_token' => 't'])
            ->withHeaders(['X-CSRF-TOKEN' => 't']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'title' => 'Senior QA PDP',
            'description' => 'Grow to senior',
            'priority' => 'High',
            'eta' => '2027-09-30',
            'status' => 'Planned',
        ], $extra);
    }

    public function test_publish_for_yourself_with_a_mentor(): void
    {
        $me = User::factory()->create();
        $mentor = User::factory()->create();

        $res = $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => $me->id,
            'mentor_ids' => [$mentor->id],
        ]))->assertCreated();

        $pdp = Pdp::findOrFail($res->json('id'));
        $this->assertSame($me->id, (int) $pdp->user_id);
        $this->assertSame($me->id, (int) $pdp->creator_id);
        $this->assertFalse($pdp->is_draft);
        $this->assertSame([$mentor->id], $pdp->curators()->pluck('users.id')->all());
    }

    public function test_publish_requires_pdp_for_and_a_mentor(): void
    {
        $me = User::factory()->create();

        $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => null,
            'mentor_ids' => [],
        ]))->assertStatus(422)->assertJsonValidationErrors(['owner_id', 'mentor_ids']);

        $this->assertSame(0, Pdp::count());
    }

    public function test_pdp_for_someone_else_needs_you_as_mentor(): void
    {
        $me = User::factory()->create();
        $mentee = User::factory()->create();
        $other = User::factory()->create();

        $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => $mentee->id,
            'mentor_ids' => [$other->id],
        ]))->assertStatus(422)->assertJsonValidationErrors(['mentor_ids']);

        $res = $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => $mentee->id,
            'mentor_ids' => [$me->id, $other->id],
        ]))->assertCreated();

        $pdp = Pdp::findOrFail($res->json('id'));
        $this->assertSame($mentee->id, (int) $pdp->user_id);
        $this->assertSame($me->id, (int) $pdp->creator_id);
        $this->assertEqualsCanonicalizing([$me->id, $other->id], $pdp->curators()->pluck('users.id')->all());
        // The person gets a notification, and the creator keeps access as a mentor
        $this->assertDatabaseHas('notifications', ['user_id' => $mentee->id, 'title' => 'New PDP for you']);
        $this->as($me)->getJson("/pdps/{$pdp->id}.json")->assertOk();
    }

    public function test_owner_is_not_kept_as_their_own_mentor(): void
    {
        $me = User::factory()->create();
        $mentor = User::factory()->create();

        $res = $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => $me->id,
            'mentor_ids' => [$me->id, $mentor->id],
        ]))->assertCreated();

        $this->assertSame([$mentor->id], Pdp::find($res->json('id'))->curators()->pluck('users.id')->all());
    }

    public function test_draft_is_visible_only_to_its_creator(): void
    {
        $me = User::factory()->create();
        $mentee = User::factory()->create();
        $mentor = User::factory()->create();

        $res = $this->as($me)->postJson('/pdps.json', $this->payload([
            'draft' => true,
            'owner_id' => $mentee->id,
            'mentor_ids' => [$mentor->id],
        ]))->assertCreated();
        $res->assertJsonPath('is_draft', true)
            ->assertJsonPath('draft_owner.id', $mentee->id)
            ->assertJsonPath('draft_mentors.0.id', $mentor->id);

        $pdp = Pdp::findOrFail($res->json('id'));
        $this->assertSame($me->id, (int) $pdp->user_id);
        $this->assertSame(0, $pdp->curators()->count());

        // Creator sees it in the PDP list (asked for drafts), not on other screens;
        // the chosen person and mentor don't see it anywhere
        $this->as($me)->getJson('/pdps.json?with_drafts=1')->assertJsonPath('0.id', $pdp->id)->assertJsonPath('0.is_draft', true);
        $this->as($me)->getJson('/pdps.json')->assertExactJson([]);
        $this->as($mentee)->getJson('/pdps.json')->assertExactJson([]);
        $this->as($mentor)->getJson('/pdps.shared.json')->assertExactJson([]);
        $this->as($mentee)->getJson("/pdps/{$pdp->id}.json")->assertForbidden();
        $this->as($mentor)->getJson("/pdps/{$pdp->id}.json")->assertForbidden();
        $this->as($me)->getJson('/dashboard/pdps/overview.json')->assertOk()->assertJsonMissing(['id' => $pdp->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $mentee->id]);
    }

    public function test_draft_can_be_saved_without_people(): void
    {
        $me = User::factory()->create();

        $res = $this->as($me)->postJson('/pdps.json', $this->payload(['draft' => true]))->assertCreated();

        $pdp = Pdp::findOrFail($res->json('id'));
        $this->assertTrue($pdp->is_draft);
        $this->assertNull($pdp->draft_owner_id);
    }

    public function test_publishing_a_draft_hands_it_over(): void
    {
        $me = User::factory()->create();
        $mentee = User::factory()->create();
        $stranger = User::factory()->create();

        $id = $this->as($me)->postJson('/pdps.json', $this->payload(['draft' => true]))->json('id');

        // Not ready yet: nobody chosen
        $this->as($me)->postJson("/pdps/{$id}/publish.json")
            ->assertStatus(422)->assertJsonValidationErrors(['owner_id', 'mentor_ids']);

        // Choose people while it is a draft: mentors are remembered, not attached
        $this->as($me)->putJson("/pdps/{$id}.json", ['owner_id' => $mentee->id])->assertOk();
        $this->as($me)->postJson("/pdps/{$id}/assign-curator.json", ['email' => $me->email])->assertOk();
        $this->assertSame(0, Pdp::find($id)->curators()->count());
        $this->as($me)->getJson("/pdps/{$id}/curators.json")->assertJsonPath('0.id', $me->id);

        $this->as($stranger)->postJson("/pdps/{$id}/publish.json")->assertForbidden();
        $this->as($me)->postJson("/pdps/{$id}/publish.json")->assertOk();

        $pdp = Pdp::find($id);
        $this->assertFalse($pdp->is_draft);
        $this->assertSame($mentee->id, (int) $pdp->user_id);
        $this->assertSame([$me->id], $pdp->curators()->pluck('users.id')->all());
        $this->as($mentee)->getJson("/pdps/{$id}.json")->assertOk();
    }

    public function test_draft_people_are_saved_with_one_update(): void
    {
        $me = User::factory()->create();
        $mentee = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $id = $this->as($me)->postJson('/pdps.json', $this->payload(['draft' => true]))->json('id');

        // The owner given as a mentor too is dropped from the mentors
        $this->as($me)->putJson("/pdps/{$id}.json", [
            'owner_id' => $mentee->id,
            'mentor_ids' => [$me->id, $a->id, $b->id, $mentee->id],
        ])->assertOk()->assertJsonPath('draft_owner.id', $mentee->id)->assertJsonCount(3, 'draft_mentors');

        $this->assertSame([$me->id, $a->id, $b->id], Pdp::find($id)->draft_mentor_ids);
        $this->assertSame(0, Pdp::find($id)->curators()->count());
    }

    public function test_publish_skips_mentors_deleted_since_the_draft_was_saved(): void
    {
        $me = User::factory()->create();
        $mentor = User::factory()->create();
        $gone = User::factory()->create();
        $id = $this->as($me)->postJson('/pdps.json', $this->payload([
            'draft' => true,
            'owner_id' => $me->id,
            'mentor_ids' => [$mentor->id, $gone->id],
        ]))->json('id');
        $gone->delete();

        $this->as($me)->postJson("/pdps/{$id}/publish.json")->assertOk();
        $this->assertSame([$mentor->id], Pdp::find($id)->curators()->pluck('users.id')->all());
    }

    public function test_drafts_do_not_count_for_the_creators_level(): void
    {
        $me = User::factory()->create();
        $id = $this->as($me)->postJson('/pdps.json', $this->payload(['draft' => true]))->json('id');
        PdpSkill::create(['pdp_id' => $id, 'skill' => 'S', 'priority' => 'Low', 'status' => 'Done', 'order_column' => 0]);

        $this->assertSame(0, app(\App\Services\ProfessionalLevelService::class)->countClosedSkills($me));
    }

    public function test_pdp_blocked_before_reasons_existed_stays_editable(): void
    {
        $me = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $me->id, 'creator_id' => $me->id, 'title' => 'Old', 'priority' => 'Low', 'status' => 'Blocked']);

        $this->as($me)->putJson("/pdps/{$pdp->id}.json", ['title' => 'Renamed', 'status' => 'Blocked', 'blocked_reason' => ''])->assertOk();
        $this->assertSame('Renamed', $pdp->fresh()->title);
    }

    public function test_people_of_a_published_pdp_are_not_changed_through_update(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $me->id, 'creator_id' => $me->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'Planned']);

        $this->as($me)->putJson("/pdps/{$pdp->id}.json", ['owner_id' => $other->id])->assertForbidden();
    }

    public function test_blocked_needs_a_reason_and_other_statuses_drop_it(): void
    {
        $me = User::factory()->create();
        $mentor = User::factory()->create();
        $people = ['owner_id' => $me->id, 'mentor_ids' => [$mentor->id]];

        $this->as($me)->postJson('/pdps.json', $this->payload($people + ['status' => 'Blocked']))
            ->assertStatus(422)->assertJsonValidationErrors(['blocked_reason']);

        $id = $this->as($me)->postJson('/pdps.json', $this->payload($people + [
            'status' => 'Blocked',
            'blocked_reason' => 'Waiting for access to the client project',
        ]))->assertCreated()->json('id');
        $this->assertSame('Waiting for access to the client project', Pdp::find($id)->blocked_reason);

        $this->as($me)->putJson("/pdps/{$id}.json", ['blocked_reason' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['blocked_reason']);

        $this->as($me)->putJson("/pdps/{$id}.json", ['status' => 'In Progress'])->assertOk();
        $this->assertNull(Pdp::find($id)->blocked_reason);
    }

    public function test_only_picked_template_skills_are_added(): void
    {
        $me = User::factory()->create();
        $mentor = User::factory()->create();
        $tpl = PdpTemplate::create([
            'user_id' => $me->id,
            'title' => 'QA',
            'published' => true,
            'data' => ['version' => 1, 'pdp' => ['title' => 'QA'], 'skills' => [
                ['key' => 'api', 'skill' => 'API testing'],
                ['key' => 'risk', 'skill' => 'Risk-based regression'],
                ['skill' => 'No key skill'],
            ]],
        ]);

        // The catalog lists the skills with the keys to send back
        $this->as($me)->getJson('/pdps/templates.json')
            ->assertJsonPath('0.skills.0.key', 'api')
            ->assertJsonPath('0.skills.2.key', 'idx-2');

        $id = $this->as($me)->postJson('/pdps.json', $this->payload([
            'owner_id' => $me->id,
            'mentor_ids' => [$mentor->id],
            'template_keys' => ['db-'.$tpl->id],
            'template_skills' => ['db-'.$tpl->id => ['risk', 'idx-2']],
        ]))->assertCreated()->assertJsonPath('skills_count', 2)->json('id');

        $this->assertEqualsCanonicalizing(
            ['Risk-based regression', 'No key skill'],
            PdpSkill::where('pdp_id', $id)->pluck('skill')->all()
        );
    }

    public function test_old_create_payload_still_creates_a_pdp_for_yourself(): void
    {
        $me = User::factory()->create();

        $id = $this->as($me)->postJson('/pdps.json', $this->payload())->assertCreated()->json('id');

        $pdp = Pdp::find($id);
        $this->assertSame($me->id, (int) $pdp->user_id);
        $this->assertFalse($pdp->is_draft);
    }

    public function test_no_progress_entries_and_no_sharing_on_a_draft(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->as($me)->postJson('/pdps.json', $this->payload(['draft' => true]))->json('id');
        $skill = PdpSkill::create(['pdp_id' => $id, 'skill' => 'S', 'criteria' => json_encode([['text' => 'c']]), 'priority' => 'Low', 'status' => 'Planned', 'order_column' => 0]);

        $this->as($me)->postJson("/pdps/{$id}/skills/{$skill->id}/criteria/0/progress.json", ['note' => 'n'])->assertForbidden();
        $this->as($me)->postJson("/pdps/{$id}/transfer.json", ['user_id' => $other->id])->assertForbidden();
    }
}
