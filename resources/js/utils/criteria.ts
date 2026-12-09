export interface CriterionLink {
    title: string;
    url: string;
}
export interface ParsedCriterion {
    text: string;
    comment?: string;
    done?: boolean;
    links?: CriterionLink[];
}

/** An http(s) URL, or null (javascript:, data: and the like are dropped). */
export function safeUrl(raw: unknown): string | null {
    const s = String(raw ?? '').trim();
    if (!s) return null;
    try {
        const u = new URL(s);
        return u.protocol === 'http:' || u.protocol === 'https:'
            ? u.href
            : null;
    } catch {
        return null;
    }
}

/** Links of a criterion: only http(s) URLs; the title falls back to the host. */
export function parseLinks(raw: unknown): CriterionLink[] {
    if (!Array.isArray(raw)) return [];
    const out: CriterionLink[] = [];
    for (const l of raw) {
        const url = safeUrl(l?.url);
        if (!url) continue;
        out.push({ title: String(l?.title ?? '').trim(), url });
    }
    return out;
}

/** Text shown on a link chip: its title, otherwise the host and path. */
export function linkLabel(l: CriterionLink): string {
    if (l.title) return l.title;
    try {
        const u = new URL(l.url);
        return (u.host + u.pathname).replace(/\/$/, '');
    } catch {
        return l.url;
    }
}

export function parseCriteriaItems(text?: string): ParsedCriterion[] {
    if (!text) return [];
    try {
        const parsed = JSON.parse(text);
        if (Array.isArray(parsed)) {
            return parsed
                .map((x: any) => {
                    if (typeof x === 'string') return { text: x, done: false };
                    const item: ParsedCriterion = {
                        text: String(x?.text ?? '').trim(),
                        comment:
                            x?.comment != null &&
                            String(x.comment).trim() !== ''
                                ? String(x.comment)
                                : undefined,
                        done: Boolean(x?.done),
                    };
                    const links = parseLinks(x?.links);
                    if (links.length) item.links = links;
                    return item;
                })
                .filter((i: ParsedCriterion) => i.text);
        }
    } catch {
        // ignore
    }
    return text
        .split(/[\n,;]+/)
        .map((s) => s.trim())
        .filter(Boolean)
        .map((t) => ({ text: t }));
}
