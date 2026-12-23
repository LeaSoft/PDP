// Win criteria of a template skill in the Create/Edit Skill Template editors:
// each criterion has a text and optional links ({title, url}).
import { parseCriteriaItems, safeUrl } from '@/utils/criteria';

export interface EditorLink {
    title: string;
    url: string;
}
export interface EditorCriterion {
    text: string;
    links: EditorLink[];
}

export const WHY_MAX = 1000;
/** Links per criterion: the server keeps at most this many (CriterionLinks::MAX). */
export const LINKS_MAX = 10;

export function criteriaToEditor(json?: string | null): EditorCriterion[] {
    return parseCriteriaItems(json ?? '').map((c) => ({
        text: c.text,
        links: (c.links ?? []).map((l) => ({ title: l.title, url: l.url })),
    }));
}

// A real host name: labels of letters, digits and inner hyphens, with or without dots
// ("wiki.leasoft.co", an intranet "wiki", localhost, 10.0.0.1) or an IPv6 address.
// The same rule as CriterionLinks::validHost() on the server
const WEB_HOST =
    /^((?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?\.)*[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?|\[[0-9a-f:.]+\])$/iu;

/** A typed address without a scheme ("wiki.leasoft.co/…") becomes https://… */
export function normalizeUrl(raw: string): string | null {
    const s = raw.trim();
    if (!s) return null;
    // "scheme:" is kept as typed (mailto:, javascript: are then rejected), but
    // "host:8443/…" is a host with a port, not a scheme
    const url = safeUrl(
        /^[a-z][a-z0-9+.-]*:(?!\d)/i.test(s) ? s : `https://${s}`,
    );
    // new URL() accepts "https://not a url" as the host "not%20a%20url": not a web address
    return url && WEB_HOST.test(new URL(url).hostname) ? url : null;
}

/**
 * Criteria JSON for the template ({text, links?}[]), or the first problem to show.
 * Empty criteria and empty link rows are skipped.
 */
export function criteriaFromEditor(
    list: EditorCriterion[],
    skillLabel: string,
): { json: string | null; error?: string } {
    const items: { text: string; links?: EditorLink[] }[] = [];
    for (const c of list) {
        const text = c.text.trim();
        const links: EditorLink[] = [];
        for (const l of c.links) {
            const title = l.title.trim();
            if (!l.url.trim() && !title) continue;
            const url = normalizeUrl(l.url);
            // Longer addresses are dropped by the server (CriterionLinks::URL_MAX)
            if (!url || url.length > 2048)
                return {
                    json: null,
                    error: `${skillLabel}: enter a valid web address for the link${title ? ` “${title}”` : ''} (https://…)`,
                };
            links.push({ title, url });
        }
        if (links.length > LINKS_MAX)
            return {
                json: null,
                error: `${skillLabel}: a criterion can have at most ${LINKS_MAX} links`,
            };
        if (!text) {
            if (links.length)
                return {
                    json: null,
                    error: `${skillLabel}: a criterion with links needs a text`,
                };
            continue;
        }
        items.push(links.length ? { text, links } : { text });
    }
    return { json: items.length ? JSON.stringify(items) : null };
}
