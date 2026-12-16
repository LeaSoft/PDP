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
use Illuminate\Support\Facades\URL;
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

    /**
     * What can be attached (by extension). Images are shown inline, an HTML report only
     * inside the sandboxed frame of view(), everything else is downloaded: don't add a
     * type that a browser runs (svg, xml, xhtml) without serving it the same way.
     */
    public const EXTENSIONS = [
        'png', 'jpg', 'jpeg', 'gif', 'webp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'json', 'html', 'htm', 'zip',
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

        // By the bytes of the file (finfo), never by its name or the browser's word: an image
        // or a PDF is opened in the browser only when it really is one
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: 'application/octet-stream');

        $saved = DB::transaction(function () use ($request, $entry, $file, $mime) {
            // The entry row is locked: two uploads at once can't pass the limit together
            // (a FOR UPDATE count over no rows takes only gap locks, which deadlock)
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            if (! $request->boolean('hold')) {
                $this->resubmit($locked);
            }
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
                'mime' => mb_substr($mime, 0, 127),
                'size' => (int) $file->getSize(),
            ]);
        });

        return response()->json($saved, Response::HTTP_CREATED);
    }

    private const REPORT_CSP = "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; "
        ."style-src 'unsafe-inline'; img-src data: blob:; font-src data:; media-src data: blob:; "
        ."connect-src 'none'; form-action 'none'; frame-src 'none'; base-uri 'none'; frame-ancestors 'self'";

    /**
     * An HTML report, opened from the entry: a page of the app with the report in a
     * sandboxed frame. The frame can't navigate this tab (no allow-top-navigation) nor
     * itself anywhere off the app (frame-src 'self'), open popups or submit forms.
     */
    public function view(Request $request, PdpProgressFile $file)
    {
        $this->authorizeOpen($request, $file);
        abort_unless($file->is_html, Response::HTTP_NOT_FOUND);

        $name = e($file->name);
        $download = e($file->url.'?download=1');
        // A short-lived signed link: the report is served inline only to this frame
        $src = e(URL::temporarySignedRoute('progress-files.show', now()->addMinutes(10), ['file' => $file->id], false));
        $html = <<<HTML
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$name}</title>
<style>
html,body{margin:0;height:100%;font:14px system-ui,sans-serif;color:#111}
body{display:flex;flex-direction:column}
header{display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px;padding:8px 16px;border-bottom:1px solid #e5e7eb;background:#f9fafb}
header b{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
header span{color:#6b7280;font-size:12px}
a{color:#fff;background:#16a34a;border-radius:6px;padding:6px 12px;text-decoration:none;font-weight:500}
iframe{display:block;flex:1;min-height:0;width:100%;border:0;background:#fff}
</style></head>
<body><header><b title="{$name}">{$name}</b><span>Opened in a sandbox: external styles and scripts aren’t loaded</span><a href="{$download}">Download</a></header>
<iframe src="{$src}" sandbox="allow-scripts" referrerpolicy="no-referrer" title="{$name}"></iframe></body></html>
HTML;

        return response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }

    /**
     * The owner and the PDP's mentors open a file: an image, a PDF, JSON or text inline, an HTML report inside
     * the frame of view() only, anything else (or with ?download=1) as a download.
     */
    public function show(Request $request, PdpProgressFile $file)
    {
        $this->authorizeOpen($request, $file);
        $disk = Storage::disk(ProgressFiles::DISK);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            // Checked again on every view: a removed mentor loses access at once
            'Cache-Control' => 'private, no-cache',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];
        if ($file->is_image && ! $request->boolean('download')) {
            return $disk->response($file->path, $file->name, $headers + ['Content-Type' => $file->mime], 'inline');
        }
        // A PDF opens in the browser's own viewer (a CSP sandbox would break it). Only a
        // file whose content is a PDF: as application/pdf + nosniff it can't run as a page
        // (Chrome and Firefox run a PDF's own scripts, if any, in their viewer's sandbox)
        if ($file->is_pdf && ! $request->boolean('download')) {
            return $disk->response($file->path, $file->name, [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-cache',
                'Content-Type' => 'application/pdf',
                'Content-Security-Policy' => "frame-ancestors 'none'",
                'Referrer-Policy' => 'no-referrer',
            ], 'inline');
        }
        // JSON or text opens in a tab as it is: sent as JSON / plain text with nosniff and
        // a sandbox, so even a "page" inside is shown as text, never run
        // (JSON is UTF-8 by definition; a note in another encoding is downloaded, an editor
        // finds its encoding: a browser would be told UTF-8 and show it garbled)
        $json = strtolower(pathinfo($file->name, PATHINFO_EXTENSION)) === 'json';
        if ($file->is_text && ! $request->boolean('download') && ($json || $this->charset($disk->path($file->path)))) {
            return $disk->response($file->path, $file->name, $headers + [
                'Content-Type' => ($json ? 'application/json' : 'text/plain').'; charset=UTF-8',
                'Referrer-Policy' => 'no-referrer',
            ], 'inline');
        }
        // An HTML report runs only inside the sandboxed frame of view(), by its short-lived
        // signed link; opened directly (a link, a new tab) it is downloaded, so it never is a
        // page of the app's own. Browsers that say where a request goes must say "iframe"
        // (no such header over plain HTTP or in older Safari: the signature is enough there)
        $dest = $request->header('Sec-Fetch-Dest');
        $charset = $file->is_html ? $this->charset($disk->path($file->path), true) : null;
        if ($file->is_html && $charset && ! $request->boolean('download') && $request->hasValidRelativeSignature()
            && ($dest === null || $dest === 'iframe')) {
            return $disk->response($file->path, $file->name, [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-cache',
                'Content-Type' => 'text/html; charset='.$charset,
                // An opaque origin (no session, cookies or storage); nothing loaded or sent
                // anywhere: inline styles, scripts and data: images only
                'Content-Security-Policy' => self::REPORT_CSP,
                'Referrer-Policy' => 'no-referrer',
            ], 'inline');
        }

        return $disk->download($file->path, $file->name, $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public function destroy(Request $request, PdpProgressFile $file)
    {
        $entry = $file->progress;
        $skill = $entry->skill;
        $this->authorizeOwnerChange($request, $this->pdpOf($file), $skill, (int) $entry->criterion_index, $entry);
        DB::transaction(function () use ($request, $file, $entry) {
            $locked = PdpSkillCriterionProgress::query()->whereKey($entry->id)->lockForUpdate()->first();
            if (! $request->boolean('hold')) {
                $this->resubmit($locked);
            }
            DB::afterCommit(fn () => Storage::disk(ProgressFiles::DISK)->delete($file->path));
            $file->delete();
        });

        return response()->noContent();
    }

    /**
     * A returned entry whose files changed goes back to the mentor, as when its text
     * is edited (PdpSkillCriterionProgressRepository::updateNote). With ?hold=1 it stays
     * returned: "Edit and resubmit" changes the files first and sends it with the text last.
     */
    private function resubmit(?PdpSkillCriterionProgress $entry): void
    {
        if ($entry && $entry->status === 'rejected') {
            $entry->status = 'pending';
            $entry->save();
        }
    }

    /** The owner and the PDP's mentors; 404 for anyone else or a file gone from the disk. */
    private function authorizeOpen(Request $request, PdpProgressFile $file): void
    {
        $pdp = $this->pdpOf($file);
        $me = (int) $request->user()->id;
        abort_unless((int) $pdp->user_id === $me || $pdp->curators()->where('users.id', $me)->exists(), Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk(ProgressFiles::DISK)->exists($file->path), Response::HTTP_NOT_FOUND);
    }

    /**
     * The encoding to send text in: UTF-8 (or ASCII), an HTML report's own <meta charset>,
     * or null when unknown (a response always names one: Symfony adds UTF-8 otherwise).
     */
    private function charset(string $path, bool $html = false): ?string
    {
        $enc = strtolower((string) (new \finfo(FILEINFO_MIME_ENCODING))->file($path));
        if (in_array($enc, ['utf-8', 'us-ascii'], true)) {
            return 'UTF-8';
        }
        if ($html && preg_match('/<meta[^>]+charset=["\']?([\w-]{2,40})/i', (string) file_get_contents($path, false, null, 0, 4096), $m)) {
            return $m[1];
        }

        return null;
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
        // A deleted PDP (soft deleted) is gone for everyone but admins: no file of it is served
        $pdp = $file->progress?->skill?->pdp;
        abort_unless($pdp, Response::HTTP_NOT_FOUND);

        return $pdp;
    }

    /** The name as shown and downloaded: no path, no control characters. */
    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $name))) ?? '');

        return $name !== '' ? $name : 'file';
    }
}
