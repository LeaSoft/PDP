/** Two letters for an avatar: "Oleh Shevchuk" → "OS", "helen@x.org" → "HX". */
export function initials(u: { name?: string | null; email?: string }): string {
    const src = (u.name || u.email || '').trim();
    const parts = src.split(/[\s@._-]+/).filter(Boolean);
    const letters =
        parts.length >= 2 ? parts[0][0] + parts[1][0] : src.slice(0, 2);
    return letters.toUpperCase();
}
