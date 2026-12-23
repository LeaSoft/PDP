/**
 * Two letters for an avatar, the same everywhere: the first and the last word of the name
 * ("QA Mentee Petro" → "QP", "Oleh Shevchuk" → "OS"), the first two letters of a one-word name
 * ("Admin" → "AD"); without a name, from the email ("helen.k@x.org" → "HK").
 */
export function initials(u: {
    name?: string | null;
    email?: string | null;
}): string {
    const name = (u.name || '').trim();
    if (name) {
        const words = name.split(/\s+/);
        const letters =
            words.length >= 2
                ? words[0][0] + words[words.length - 1][0]
                : name.slice(0, 2);
        return letters.toUpperCase();
    }
    const local = (u.email || '').trim().split('@')[0];
    const parts = local.split(/[._-]+/).filter(Boolean);
    const letters =
        parts.length >= 2
            ? parts[0][0] + parts[parts.length - 1][0]
            : local.slice(0, 2);
    return letters.toUpperCase();
}
