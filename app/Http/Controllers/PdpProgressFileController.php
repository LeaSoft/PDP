<?php

namespace App\Http\Controllers;

use App\Models\Pdp;
use App\Models\PdpProgressFile;
use App\Models\PdpSkill;
use App\Models\PdpSkillCriterionProgress;
use App\Support\ProgressFiles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Images and files of a progress entry. The owner attaches them while the entry is
 * not approved yet; the owner and the PDP's mentors open them. Files are kept on
 * the private disk and served only through here.
 */
class PdpProgressFileController extends Controller
{
    public const MAX_KB = 10240;

    public const MAX_PER_ENTRY = 10;

    /** What can be attached (by extension; files are only ever downloaded or shown as images). */
    public const EXTENSIONS = [
        'png', 'jpg', 'jpeg', 'gif', 'webp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'json', 'zip',
        'mp4', 'mov', 'webm',
    ];

    public function store(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry)
    {
        $this->authorizeOwnerChange($request, $pdp, $skill, $index, $entry);
        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KB, 'extensions:'.implode(',', self::EXTENSIONS)],
        ], [
            'file.max' => 'A file can be up to 10 MB',
            'file.extensions' => 'This file type can’t be attached',
        ]);
        $file = $request->file('file');

        $saved = DB::transaction(function () use ($request, $entry, $file) {
            // The entry row is locked: two uploads at once can't pass the limit together
            // (a FOR UPDATE count over no rows takes only gap locks, which deadlock)
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            $this->resubmit($locked);
            $count = PdpProgressFile::query()->where('progress_id', $entry->id)->count();
            if ($count >= self::MAX_PER_ENTRY) {
                throw ValidationException::withMessages(['file' => 'An entry can have up to '.self::MAX_PER_ENTRY.' files']);
            }
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs('progress/'.$entry->id, Str::uuid()->toString().($ext !== '' ? '.'.$ext : ''), ProgressFiles::DISK);
            if ($path === false) {
                abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'The file could not be saved');
            }
            DB::afterRollBack(fn () => Storage::disk(ProgressFiles::DISK)->delete($path));

            return PdpProgressFile::create([
                'progress_id' => $entry->id,
                'user_id' => $request->user()->id,
                'name' => mb_substr($this->cleanName($file->getClientOriginalName()), 0, 255),
                'path' => $path,
                // Detected from the content, not the browser's word for it
                'mime' => mb_substr((string) ($file->getMimeType() ?: 'application/octet-stream'), 0, 127),
                'size' => (int) $file->getSize(),
            ]);
        });

        return response()->json($saved, Response::HTTP_CREATED);
    }

    /** The owner and the PDP's mentors open a file: images inline, the rest as a download. */
    public function show(Request $request, PdpProgressFile $file)
    {
        $pdp = $this->pdpOf($file);
        $me = (int) $request->user()->id;
        abort_unless((int) $pdp->user_id === $me || $pdp->curators()->where('users.id', $me)->exists(), Response::HTTP_NOT_FOUND);

        $disk = Storage::disk(ProgressFiles::DISK);
        abort_unless($disk->exists($file->path), Response::HTTP_NOT_FOUND);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            // Checked again on every view: a removed mentor loses access at once
            'Cache-Control' => 'private, no-cache',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];
        if ($file->is_image && ! $request->boolean('download')) {
            return $disk->response($file->path, $file->name, $headers + ['Content-Type' => $file->mime], 'inline');
        }

        return $disk->download($file->path, $file->name, $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public function destroy(Request $request, PdpProgressFile $file)
    {
        $entry = $file->progress;
        $skill = $entry->skill;
        $this->authorizeOwnerChange($request, $skill->pdp, $skill, (int) $entry->criterion_index, $entry);
        DB::transaction(function () use ($file, $entry) {
            $this->resubmit(PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first());
            DB::afterCommit(fn () => Storage::disk(ProgressFiles::DISK)->delete($file->path));
            $file->delete();
        });

        return response()->noContent();
    }

    /**
     * A returned entry whose files changed goes back to the mentor, as when its text
     * is edited (PdpSkillCriterionProgressRepository::updateNote).
     */
    private function resubmit(?PdpSkillCriterionProgress $entry): void
    {
        if ($entry && $entry->status === 'rejected') {
            $entry->status = 'pending';
            $entry->save();
        }
    }

    /** Only the owner adds or removes files, on an open PDP, while the entry is not approved. */
    private function authorizeOwnerChange(Request $request, Pdp $pdp, PdpSkill $skill, int $index, PdpSkillCriterionProgress $entry): void
    {
        abort_unless((int) $pdp->user_id === (int) $request->user()->id && ! $pdp->is_draft, Response::HTTP_FORBIDDEN);
        abort_unless((int) $skill->pdp_id === (int) $pdp->id, Response::HTTP_FORBIDDEN);
        abort_unless((int) $entry->pdp_skill_id === (int) $skill->id && (int) $entry->criterion_index === $index, Response::HTTP_NOT_FOUND);
        abort_if($pdp->status === 'Done', Response::HTTP_UNPROCESSABLE_ENTITY, 'The PDP is closed');
        abort_if($entry->status === 'approved', Response::HTTP_UNPROCESSABLE_ENTITY, 'An approved entry can’t be changed');
    }

    private function pdpOf(PdpProgressFile $file): Pdp
    {
        return $file->progress->skill->pdp;
    }

    /** The name as shown and downloaded: no path, no control characters. */
    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $name))) ?? '');

        return $name !== '' ? $name : 'file';
    }
}
