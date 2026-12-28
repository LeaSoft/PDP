import { router } from '@inertiajs/vue3';
import axios from 'axios';

// The server answers 401 only when there is no session: signed out in another
// tab, the session expired, or a page restored by Back after signing out. Then
// every request of the page fails, so instead of showing load errors the
// browser goes to the sign-in page (once, however many requests fail).
let leaving = false;

function toSignIn(): void {
    if (leaving || window.location.pathname === '/login') return;
    leaving = true;
    // The pages kept in this tab's history are unreadable from now on (config/inertia.php)
    router.clearHistory();
    window.location.replace('/login');
}

function sameOrigin(url: string): boolean {
    try {
        return (
            new URL(url, window.location.href).origin === window.location.origin
        );
    } catch {
        return false;
    }
}

function requestUrl(input: RequestInfo | URL): string {
    if (typeof input === 'string') return input;
    if (input instanceof URL) return input.href;
    return input.url;
}

export function installSessionGuard(): void {
    if (typeof window === 'undefined') return;

    const nativeFetch = window.fetch.bind(window);
    window.fetch = async (input: RequestInfo | URL, init?: RequestInit) => {
        const res = await nativeFetch(input, init);
        if (res.status === 401 && sameOrigin(requestUrl(input))) toSignIn();
        return res;
    };

    axios.interceptors.response.use(undefined, (error) => {
        const url = error?.config?.url;
        if (error?.response?.status === 401 && (!url || sameOrigin(url)))
            toSignIn();
        return Promise.reject(error);
    });

    // A page the browser restored whole on Back (back/forward cache) shows what
    // it had, maybe from before signing out: ask the server for it again
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) window.location.reload();
    });
}
