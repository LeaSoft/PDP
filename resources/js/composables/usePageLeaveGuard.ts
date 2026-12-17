// A page with a form: leaving it with unsaved changes (a link, the sidebar, Log
// out, Cancel, closing or reloading the tab) asks first. `goTo` is for the page's
// own links and buttons; `leave` is for a visit after a save (nothing is asked).
// The browser's Back button is not caught: Inertia restores the previous page
// from history without a visit event.
import type { Method, VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

type Pending = { url: string; method: Method; data: VisitOptions['data'] };

export function usePageLeaveGuard(isDirty: () => boolean, fallback: string) {
    const discardOpen = ref(false);
    let pending: Pending | null = null;
    let leaving = false;
    let removeBefore: (() => void) | null = null;

    function onBeforeUnload(e: BeforeUnloadEvent) {
        if (isDirty() && !leaving) e.preventDefault();
    }

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);
        removeBefore = router.on('before', (event) => {
            if (leaving || !isDirty()) return;
            const visit = event.detail.visit;
            // Partial reloads, prefetches and async requests stay on this page
            if (
                visit.only.length ||
                visit.except.length ||
                visit.prefetch ||
                visit.async
            )
                return;
            pending = {
                url: visit.url.pathname + visit.url.search + visit.url.hash,
                method: visit.method,
                data: visit.data,
            };
            discardOpen.value = true;
            return false;
        });
    });
    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onBeforeUnload);
        removeBefore?.();
    });

    function goTo(url: string) {
        if (isDirty() && !leaving) {
            pending = { url, method: 'get', data: {} };
            discardOpen.value = true;
            return;
        }
        leave(url);
    }
    /** replace: the page is not kept in history (after a save, Back would show the old form) */
    function leave(url: string, options: { replace?: boolean } = {}) {
        leaving = true;
        router.visit(url, { replace: options.replace });
    }
    function discard() {
        discardOpen.value = false;
        leaving = true;
        // The visit that was stopped, as it was (e.g. Log out is a POST)
        const p = pending ?? {
            url: fallback,
            method: 'get' as Method,
            data: {},
        };
        router.visit(p.url, { method: p.method, data: p.data });
    }

    return { discardOpen, goTo, leave, discard };
}
