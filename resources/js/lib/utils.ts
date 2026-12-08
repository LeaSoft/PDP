import { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** Path of a URL without query string, hash or trailing slash. */
export function pathOf(url: string | undefined): string {
    return (
        String(url ?? '')
            .split(/[?#]/)[0]
            .replace(/\/+$/, '') || '/'
    );
}

/** Same page, ignoring the query string and hash. */
export function urlIsActive(
    urlToCheck: NonNullable<InertiaLinkProps['href']>,
    currentUrl: string,
) {
    return pathOf(toUrl(urlToCheck)) === pathOf(currentUrl);
}

/**
 * The nav item for the current page: an exact path match, or the longest item
 * path the current page lives under (/pdps/5 → /pdps, but /pdps/templates
 * stays with its own item).
 */
export function activeNavHref(
    hrefs: NonNullable<InertiaLinkProps['href']>[],
    currentUrl: string,
): string | null {
    const current = pathOf(currentUrl);
    let best: string | null = null;
    for (const h of hrefs) {
        const p = pathOf(toUrl(h));
        if (current !== p && !(p !== '/' && current.startsWith(p + '/')))
            continue;
        if (!best || p.length > best.length) best = p;
    }
    return best;
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}
