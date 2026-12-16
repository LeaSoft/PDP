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

        // JSON opens in a tab as JSON, sandboxed; ?download=1 downloads it
        $res = $this->actingAs($this->mentor)->get('/progress-files/'.$file->id)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('application/json; charset=UTF-8', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $res->headers->get('Content-Security-Policy'));
        $this->actingAs($this->mentor)->get('/progress-files/'.$file->id.'?download=1')
            ->assertDownload('PDP-API.postman_collection.json');

        // A document is only downloaded
        $doc = $this->upload($this->owner, UploadedFile::fake()->create('plan.docx', 3))->assertJsonPath('is_text', false)->json('id');
        $this->actingAs($this->mentor)->get('/progress-files/'.$doc)->assertDownload('plan.docx');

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

    public function test_an_html_report_opens_only_in_a_sandboxed_frame(): void
    {
        $id = $this->upload($this->owner, UploadedFile::fake()->createWithContent('postman-run-report.html', '<html><body><script>1</script>Report</body></html>'))
            ->assertCreated()->assertJsonPath('is_html', true)->json('id');

        // The page of the app: the report in a frame that can't leave it, by a signed link
        $page = $this->actingAs($this->mentor)->get("/progress-files/$id/view")->assertOk()
            ->assertSee('sandbox="allow-scripts"', false);
        $this->assertStringContainsString("frame-src 'self'", (string) $page->headers->get('Content-Security-Policy'));
        $this->assertSame(1, preg_match('/<iframe src="([^"]+)"/', $page->getContent(), $m));
        $src = html_entity_decode($m[1]);
        $this->assertStringContainsString('signature=', $src);

        // In that frame (with the header or, over plain HTTP, without it): inline, sandboxed
        foreach ([['Sec-Fetch-Dest' => 'iframe'], []] as $headers) {
            $res = $this->actingAs($this->mentor)->get($src, $headers)->assertOk();
            $this->assertSame('text/html; charset=UTF-8', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('inline', (string) $res->headers->get('Content-Disposition'));
            $csp = (string) $res->headers->get('Content-Security-Policy');
            $this->assertStringContainsString('sandbox allow-scripts;', $csp);
            $this->assertStringNotContainsString('allow-same-origin', $csp);
            $this->assertStringNotContainsString('https:', $csp);
            $this->assertStringContainsString("connect-src 'none'", $csp);
        }

        // The signed link opened as a page, or the file without a signature: a download
        $this->actingAs($this->mentor)->get($src, ['Sec-Fetch-Dest' => 'document'])->assertDownload('postman-run-report.html');
        $this->actingAs($this->mentor)->get("/progress-files/$id", ['Sec-Fetch-Dest' => 'iframe'])->assertDownload('postman-run-report.html');
        $this->actingAs($this->mentor)->get("/progress-files/$id")->assertDownload('postman-run-report.html');

        // Others get nothing; a file that isn't HTML has no such page
        $this->actingAs(User::factory()->create())->get("/progress-files/$id/view")->assertNotFound();
        $pdf = $this->upload($this->owner, UploadedFile::fake()->create('a.pdf', 1))->json('id');
        $this->actingAs($this->owner)->get("/progress-files/$pdf/view")->assertNotFound();

        // A file gone from the disk: no page
        Storage::disk('local')->delete(PdpProgressFile::findOrFail($id)->path);
        $this->actingAs($this->mentor)->get("/progress-files/$id/view")->assertNotFound();
    }

    public function test_a_pdf_named_html_opens_as_a_pdf_and_text_in_another_encoding_downloads(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $this->upload($this->owner, UploadedFile::fake()->createWithContent('export.html', $pdf))
            ->assertCreated()->assertJsonPath('is_pdf', true)->assertJsonPath('is_html', false);

        $utf = $this->upload($this->owner, UploadedFile::fake()->createWithContent('notes.txt', 'Тест'))->json('id');
        $this->assertSame('text/plain; charset=UTF-8', $this->actingAs($this->mentor)->get('/progress-files/'.$utf)->headers->get('Content-Type'));
        $cp1251 = $this->upload($this->owner, UploadedFile::fake()->createWithContent('old.txt', "\xD2\xE5\xF1\xF2 \xE7\xE0\xEC\xE5\xF2\xEA\xE8"))->json('id');
        $this->actingAs($this->mentor)->get('/progress-files/'.$cp1251)->assertDownload('old.txt');
    }

    public function test_a_pdf_opens_in_the_browser_only_if_it_is_one(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $id = $this->upload($this->owner, UploadedFile::fake()->createWithContent('report.pdf', $pdf))
            ->assertCreated()->assertJsonPath('is_pdf', true)->json('id');
        $res = $this->actingAs($this->mentor)->get('/progress-files/'.$id)->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $res->headers->get('Content-Disposition'));
        $this->actingAs($this->mentor)->get("/progress-files/$id?download=1")->assertDownload('report.pdf');

        // A page named .pdf stays a download
        $fake = $this->upload($this->owner, UploadedFile::fake()->createWithContent('fake.pdf', '<html><script>alert(1)</script></html>'))
            ->assertCreated()->assertJsonPath('is_pdf', false)->json('id');
        $this->actingAs($this->mentor)->get('/progress-files/'.$fake)->assertDownload('fake.pdf');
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

        // "Edit and resubmit" holds it returned while changing files; the text sends it
        PdpSkillCriterionProgress::query()->whereKey($this->entry->id)->update(['status' => 'rejected']);
        $held = $this->actingAs($this->owner)->post(
            "/pdps/{$this->pdp->id}/skills/{$this->skill->id}/criteria/0/progress/{$this->entry->id}/files.json?hold=1",
            ['file' => UploadedFile::fake()->image('plan.png')],
            ['Accept' => 'application/json'],
        )->assertCreated()->json('id');
        $this->actingAs($this->owner)->deleteJson('/progress-files/'.$held.'.json?hold=1')->assertNoContent();
        $this->assertSame('rejected', $this->entry->fresh()->status);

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
        // "Delete PDP" only hides it (an admin can restore it): the files stay
        $this->actingAs($this->owner)->deleteJson("/pdps/{$this->pdp->id}.json", ['reason' => 'duplicate'])->assertNoContent();
        Storage::disk('local')->assertExists($three);
        // Erased for good (e.g. with its owner's account), they leave the disk
        \App\Models\Pdp::withTrashed()->findOrFail($this->pdp->id)->forceDelete();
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
