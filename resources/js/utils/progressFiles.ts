// Images and files of progress entries: limits (same as PdpProgressFileController),
// labels and the upload request.

export const FILE_MAX_BYTES = 10 * 1024 * 1024;
export const FILES_PER_ENTRY = 10;
export const FILE_EXTENSIONS = [
    'png',
    'jpg',
    'jpeg',
    'gif',
    'webp',
    'pdf',
    'doc',
    'docx',
    'xls',
    'xlsx',
    'ppt',
    'pptx',
    'csv',
    'txt',
    'json',
    'html',
    'htm',
    'zip',
    'mp4',
    'mov',
    'webm',
];
export const FILE_ACCEPT = FILE_EXTENSIONS.map((e) => '.' + e).join(',');

export interface ProgressFile {
    id: number;
    name: string;
    mime: string;
    size: number;
    url: string;
    is_image: boolean;
    /** An HTML report: opens at `${url}/view`, sandboxed */
    is_html?: boolean;
    /** A real PDF: opens in a new tab */
    is_pdf?: boolean;
    /** JSON or plain text: opens in a new tab as text */
    is_text?: boolean;
}

/** Where a click on a file that isn't an image goes, and whether in a new tab */
export function fileLink(f: ProgressFile): { href: string; tab: boolean } {
    // The same order as the server (PdpProgressFileController::show): the content first
    if (f.is_pdf || f.is_text) return { href: f.url, tab: true };
    if (f.is_html) return { href: `${f.url}/view`, tab: true };
    return { href: `${f.url}?download=1`, tab: false };
}

/** Shown with an entry's files in the image viewer: "Helen · 2026-11-03 14:00" */
export function entryCaption(
    author: string | null | undefined,
    when: string,
): string {
    return `${author || 'Deleted user'} · ${when}`;
}

export function fileExt(name: string): string {
    const m = name.match(/\.([a-z0-9]+)$/i);
    return m ? m[1].toLowerCase() : '';
}

/** "37 KB", "1.2 MB" */
export function formatSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1).replace(/\.0$/, '')} MB`;
}

/** Why a file can't be attached, or '' */
export function fileProblem(file: File): string {
    if (!FILE_EXTENSIONS.includes(fileExt(file.name)))
        return `“${file.name}” can’t be attached: this file type isn’t supported`;
    if (file.size > FILE_MAX_BYTES)
        return `“${file.name}” is larger than 10 MB`;
    return '';
}

/** A pasted screenshot comes as "image.png": give it a readable, unique name */
export function namePasted(file: File): File {
    if (!/^image\.(png|jpe?g|gif|webp)$/i.test(file.name)) return file;
    const d = new Date();
    const p = (n: number) => String(n).padStart(2, '0');
    const stamp = `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}.${p(d.getMinutes())}.${p(d.getSeconds())}`;
    return new File([file], `Screenshot ${stamp}.${fileExt(file.name)}`, {
        type: file.type,
    });
}

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/** The server's reason ("A file can be up to 10 MB"), or a short fallback */
async function errorText(res: Response): Promise<string> {
    try {
        const body = await res.json();
        const first = Object.values(body?.errors ?? {})[0] as
            | string[]
            | undefined;
        return first?.[0] || body?.message || `Error ${res.status}`;
    } catch {
        return res.status === 413
            ? 'The file is too large'
            : `Error ${res.status}`;
    }
}

/** Uploads one file to an entry; throws with the reason */
export async function uploadEntryFile(
    pdpId: number,
    skillId: number,
    index: number,
    entryId: number,
    file: File,
    /** Keep a returned entry returned (it is resubmitted with its text later) */
    hold = false,
): Promise<ProgressFile> {
    const body = new FormData();
    body.append('file', file);
    const res = await fetch(
        `/pdps/${pdpId}/skills/${skillId}/criteria/${index}/progress/${entryId}/files.json${hold ? '?hold=1' : ''}`,
        {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
            body,
        },
    );
    if (!res.ok) throw new Error(await errorText(res));
    return res.json();
}

export async function deleteEntryFile(
    fileId: number,
    hold = false,
): Promise<void> {
    const res = await fetch(
        `/progress-files/${fileId}.json${hold ? '?hold=1' : ''}`,
        {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
        },
    );
    if (!res.ok) throw new Error(await errorText(res));
}

/** Saves the owner's new text of an entry; a returned entry goes back to the mentor */
export async function patchEntryNote(
    pdpId: number,
    skillId: number,
    index: number,
    entryId: number,
    note: string,
): Promise<void> {
    const res = await fetch(
        `/pdps/${pdpId}/skills/${skillId}/criteria/${index}/progress/${entryId}.json`,
        {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
            body: JSON.stringify({ note }),
        },
    );
    if (!res.ok) throw new Error(await errorText(res));
}

/** The mentor returns an entry to its author with what should be changed */
export async function returnEntry(
    pdpId: number,
    skillId: number,
    index: number,
    entryId: number,
    comment: string,
): Promise<void> {
    const res = await fetch(
        `/pdps/${pdpId}/skills/${skillId}/criteria/${index}/progress/${entryId}/comment.json`,
        {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
            body: JSON.stringify({ comment }),
        },
    );
    if (!res.ok)
        // The status tells a lasting refusal (4xx: approved, returned or deleted
        // meanwhile) from one worth retrying
        throw Object.assign(new Error(await errorText(res)), {
            status: res.status,
        });
}

/** The mentor approves an entry: it goes to the annex */
export async function approveEntry(
    pdpId: number,
    skillId: number,
    index: number,
    entryId: number,
): Promise<void> {
    const res = await fetch(
        `/pdps/${pdpId}/skills/${skillId}/criteria/${index}/progress/${entryId}/approve.json`,
        {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
            },
        },
    );
    if (!res.ok)
        throw Object.assign(new Error(await errorText(res)), {
            status: res.status,
        });
}
