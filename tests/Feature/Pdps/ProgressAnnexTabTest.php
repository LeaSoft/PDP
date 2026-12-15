<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Progress & Annex tab: every entry with its status; the document: approved only. */
class ProgressAnnexTabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    private PdpSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Helen']);
        $this->mentor = User::factory()->create(['name' => 'Oleh Shevchuk']);
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'Hard skills', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API Testing', 'priority' => 'High', 'status' => 'In Progress',
            'why' => 'Find where a defect is',
            'criteria' => json_encode([
                ['text' => 'Built a collection', 'links' => [['url' => 'https://learning.postman.com/docs', 'title' => 'Postman: Environments']]],
                ['text' => 'Reported 5 defects', 'done' => true],
            ]),
        ]);
        $this->entry(0, 'Collection is ready', 'pending');
        $this->entry(1, 'Reported 5 defects', 'approved');
        $this->entry(0, 'First try', 'rejected', [
            'curator_comment' => 'Attach the collection', 'returned_by' => $this->mentor->id, 'returned_at' => now(),
        ]);
    }

    private function entry(int $index, string $note, string $status, array $extra = []): void
    {
        PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => $index, 'user_id' => $this->owner->id,
            'note' => $note, 'status' => $status, 'approved' => $status === 'approved', ...$extra,
        ]);
    }

    public function test_the_tab_gets_every_entry_with_its_status(): void
    {
        foreach ([$this->owner, $this->mentor] as $who) {
            $res = $this->actingAs($who)->getJson("/pdps/{$this->pdp->id}/annex.json?all=1")->assertOk();
            $res->assertJsonPath('skills.0.why', 'Find where a defect is')
                ->assertJsonPath('skills.0.status', 'In Progress')
                ->assertJsonPath('skills.0.criteria.0.done', false)
                ->assertJsonPath('skills.0.criteria.0.links.0.url', 'https://learning.postman.com/docs')
                ->assertJsonPath('skills.0.criteria.1.done', true)
                ->assertJsonCount(2, 'skills.0.criteria.0.entries')
                ->assertJsonPath('skills.0.criteria.0.entries.0.status', 'pending')
                ->assertJsonPath('skills.0.criteria.0.entries.1.status', 'rejected')
                ->assertJsonPath('skills.0.criteria.0.entries.1.curator_comment', 'Attach the collection')
                ->assertJsonPath('skills.0.criteria.0.entries.1.returned_by.name', 'Oleh Shevchuk')
                ->assertJsonPath('skills.0.criteria.0.entries.0.user.name', 'Helen')
                ->assertJsonPath('skills.0.criteria.1.entries.0.status', 'approved');
        }
    }

    public function test_the_document_keeps_approved_entries_only(): void
    {
        $this->actingAs($this->owner)->getJson("/pdps/{$this->pdp->id}/annex.json")->assertOk()
            ->assertJsonCount(0, 'skills.0.criteria.0.entries')
            ->assertJsonCount(1, 'skills.0.criteria.1.entries')
            ->assertJsonPath('skills.0.criteria.1.entries.0.note', 'Reported 5 defects');
    }

    public function test_others_do_not_see_it(): void
    {
        $this->actingAs(User::factory()->create())->getJson("/pdps/{$this->pdp->id}/annex.json?all=1")->assertForbidden();
    }
}
