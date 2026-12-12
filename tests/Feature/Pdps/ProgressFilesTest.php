<?php

namespace Tests\Feature\Pdps;

use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Images and files of progress entries. */
class ProgressFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $mentor;

    private Pdp $pdp;

    private PdpSkill $skill;

    private PdpSkillCriterionProgress $entry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create();
        $this->mentor = User::factory()->create();
        $this->pdp = Pdp::create(['user_id' => $this->owner->id, 'title' => 'P', 'priority' => 'High', 'status' => 'In Progress']);
        $this->pdp->curators()->attach($this->mentor->id);
        $this->skill = PdpSkill::create([
            'pdp_id' => $this->pdp->id, 'skill' => 'API', 'priority' => 'High', 'status' => 'In Progress',
            'criteria' => json_encode([['text' => 'A']]),
        ]);
        $this->entry = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $this->owner->id, 'note' => 'n', 'status' => 'pending',
        ]);
    }

    private function upload(User $user, UploadedFile $file, ?PdpSkillCriterionProgress $entry = null)
    {
        $entry ??= $this->entry;

        return $this->actingAs($user)->post(
            "/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$entry->id}/files.json",
            ['file' => $file],
            ['Accept' => 'application/json'],
        );
    }

    public function test_the_owner_attaches_a_file_and_the_mentor_opens_it(): void
    {
        $res = $this->upload($this->owner, UploadedFile::fake()->create('PDP-API.postman_collection.json', 37, 'application/json'))
            ->assertCreated()
            ->assertJsonPath('name', 'PDP-API.postman_collection.json')
            ->assertJsonMissingPath('path');
        $file = PdpProgressFile::findOrFail($res->json('id'));
        Storage::disk('local')->assertExists($file->path);

        // Listed with the entry
        $this->actingAs($this->mentor)
            ->getJson("/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress.json")
            ->assertOk()
            ->assertJsonPath('entries.0.files.0.name', 'PDP-API.postman_collection.json')
            ->assertJsonPath('entries.0.files.0.url', '/progress-files/'.$file->id);

        // Not an image: downloaded, never shown inline
        $this->actingAs($this->mentor)->get('/progress-files/'.$file->id)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('PDP-API.postman_collection.json');

        // Someone else gets nothing
        $this->actingAs(User::factory()->create())->get('/progress-files/'.$file->id)->assertNotFound();
    }

    public function test_an_image_is_shown_inline(): void
    {
        $id = $this->upload($this->owner, UploadedFile::fake()->image('Screenshot.png'))->assertCreated()->json('id');

        $res = $this->actingAs($this->owner)->get('/progress-files/'.$id)->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_limits_and_who_can_attach(): void
    {
        $this->upload($this->owner, UploadedFile::fake()->create('big.pdf', 10241))->assertStatus(422);
        $this->upload($this->owner, UploadedFile::fake()->create('run.php', 1))->assertStatus(422);
        $this->upload($this->mentor, UploadedFile::fake()->create('a.pdf', 1))->assertForbidden();

        // An approved entry can't get new files
        $this->entry->update(['status' => 'approved', 'approved' => true]);
        $this->upload($this->owner, UploadedFile::fake()->create('a.pdf', 1))->assertStatus(422);
    }

    public function test_changing_files_of_a_returned_entry_sends_it_to_the_mentor_again(): void
    {
        $this->entry->update(['status' => 'rejected', 'curator_comment' => 'Add a screenshot']);
        $id = $this->upload($this->owner, UploadedFile::fake()->image('Screenshot.png'))->assertCreated()->json('id');
        $this->assertSame('pending', $this->entry->fresh()->status);

        // Removing a file is a change too
        PdpSkillCriterionProgress::query()->whereKey($this->entry->id)->update(['status' => 'rejected']);
        $this->actingAs($this->owner)->deleteJson('/progress-files/'.$id.'.json')->assertNoContent();
        $this->assertSame('pending', $this->entry->fresh()->status);

        // A refused upload changes nothing
        PdpSkillCriterionProgress::query()->whereKey($this->entry->id)->update(['status' => 'rejected']);
        $this->upload($this->owner, UploadedFile::fake()->create('run.php', 1))->assertStatus(422);
        $this->assertSame('rejected', $this->entry->fresh()->status);
    }

    public function test_an_entry_has_at_most_10_files(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->upload($this->owner, UploadedFile::fake()->create("f$i.pdf", 1))->assertCreated();
        }
        $this->upload($this->owner, UploadedFile::fake()->create('f10.pdf', 1))
            ->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_files_leave_the_disk_with_the_file_entry_skill_and_pdp(): void
    {
        $paths = fn () => PdpProgressFile::query()->pluck('path')->all();

        $one = PdpProgressFile::findOrFail($this->upload($this->owner, UploadedFile::fake()->create('one.pdf', 1))->json('id'));
        $this->actingAs($this->owner)->deleteJson('/progress-files/'.$one->id.'.json')->assertNoContent();
        Storage::disk('local')->assertMissing($one->path);

        $this->upload($this->owner, UploadedFile::fake()->create('two.pdf', 1));
        [$two] = $paths();
        $this->actingAs($this->owner)
            ->deleteJson("/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$this->entry->id}.json")
            ->assertNoContent();
        Storage::disk('local')->assertMissing($two);

        // A whole PDP
        $entry = PdpSkillCriterionProgress::create([
            'pdp_skill_id' => $this->skill->id, 'criterion_index' => 0, 'user_id' => $this->owner->id, 'note' => 'n', 'status' => 'pending',
        ]);
        $this->upload($this->owner, UploadedFile::fake()->create('three.pdf', 1), $entry);
        [$three] = $paths();
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}.json")->assertNoContent();
        Storage::disk('local')->assertMissing($three);
        $this->assertSame(0, PdpProgressFile::count());
    }

    public function test_a_removed_criterion_takes_its_files(): void
    {
        $this->upload($this->owner, UploadedFile::fake()->create('a.pdf', 1));
        [$path] = PdpProgressFile::query()->pluck('path')->all();

        $this->actingAs($this->owner)->putJson("/pdps/{$this->pdp->id}/skills/{$this->skill->id}.json", ['criteria' => '[]'])->assertOk();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_annex_lists_files_of_approved_entries(): void
    {
        $this->upload($this->owner, UploadedFile::fake()->create('report.pdf', 1));
        $this->entry->update(['status' => 'approved', 'approved' => true]);

        $this->actingAs($this->owner)->getJson("/pdps/{$this->pdp->id}/annex.json")
            ->assertOk()
            ->assertJsonPath('skills.0.criteria.0.entries.0.files.0.name', 'report.pdf');
    }

    public function test_deleting_the_account_removes_the_files_of_its_pdps(): void
    {
        $this->upload($this->owner, UploadedFile::fake()->create('mine.pdf', 1));
        [$path] = PdpProgressFile::query()->pluck('path')->all();

        $this->actingAs($this->owner)->delete('/settings')->assertRedirect('/login');

        Storage::disk('local')->assertMissing($path);
    }
}
