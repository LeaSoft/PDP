// ETA is free text: "31.03.2026", "2026-03-31", "Q1 2026", "Jan 2027", "2027".
// The deadline is the last day of that period.
const MONTHS = [
    'jan',
    'feb',
    'mar',
    'apr',
    'may',
    'jun',
    'jul',
    'aug',
    'sep',
    'oct',
    'nov',
    'dec',
];

function endOfMonth(year: number, month: number): Date {
    return new Date(year, month + 1, 0); // month is 0-based; day 0 = last day of `month`
}

/** A real calendar date, or null for impossible ones like 31.02 or month 13. */
function exactDate(year: number, month: number, day: number): Date | null {
    const d = new Date(year, month - 1, day);
    return d.getFullYear() === year &&
        d.getMonth() === month - 1 &&
        d.getDate() === day
        ? d
        : null;
}

export function etaDeadline(eta?: string | null): Date | null {
    const s = String(eta ?? '').trim();
    if (!s) return null;
    let m = s.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
    if (m) return exactDate(+m[3], +m[2], +m[1]);
    m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
    if (m) return exactDate(+m[1], +m[2], +m[3]);
    m = s.match(/^Q([1-4])\s*(\d{4})$/i);
    if (m) return endOfMonth(+m[2], +m[1] * 3 - 1);
    m = s.match(/^([a-z]{3})[a-z]*\.?\s+(\d{4})$/i);
    if (m && MONTHS.includes(m[1].toLowerCase())) {
        return endOfMonth(+m[2], MONTHS.indexOf(m[1].toLowerCase()));
    }
    m = s.match(/^(\d{4})$/);
    if (m) return new Date(+m[1], 11, 31);
    return null;
}

/** True when the ETA period has fully passed (the deadline day itself is not overdue). */
export function etaIsOverdue(eta?: string | null, today = new Date()): boolean {
    const d = etaDeadline(eta);
    if (!d) return false;
    const t = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    return d < t;
}

/** "2026-03-31" → "31.03.2026"; other formats are shown as written. */
export function formatEta(eta?: string | null): string {
    const s = String(eta ?? '').trim();
    const m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
    if (m) return `${m[3].padStart(2, '0')}.${m[2].padStart(2, '0')}.${m[1]}`;
    return s;
}
