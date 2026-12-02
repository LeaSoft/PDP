import { notifySuccess } from '@/composables/useNotify';
import { fetchJson } from '@/lib/csrf';
import type { User } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { TOUR_STEPS, type TourStep } from './steps';

// Module-level state: shared by the overlay, the offer and the sidebar button.
const active = ref(false);
const index = ref(0);
const pdpId = ref<number | null>(null);
let starting = false;

const step = computed<TourStep | null>(() =>
    active.value ? (TOUR_STEPS[index.value] ?? null) : null,
);

async function firstId(path: string): Promise<number | null> {
    try {
        const list = await fetchJson(path);
        const id = Array.isArray(list) ? Number(list[0]?.id) : NaN;
        return Number.isFinite(id) ? id : null;
    } catch {
        return null;
    }
}

async function start(): Promise<void> {
    if (active.value || starting) return;
    const user = (usePage().props.auth as { user: User | null } | undefined)
        ?.user;
    if (!user || user.pro_level_key === null) return;

    starting = true; // a double click must not start the tour twice
    try {
        const own = await firstId('/pdps.json');
        pdpId.value = own ?? (await firstId('/pdps.shared.json'));
        index.value = 0;
        active.value = true;
    } finally {
        starting = false;
    }
}

function next(): void {
    if (!active.value) return;
    if (index.value >= TOUR_STEPS.length - 1) end(true);
    else index.value++;
}

function back(): void {
    if (active.value && index.value > 0) index.value--;
}

async function markSeen(): Promise<void> {
    try {
        await fetchJson('/profile/tour-seen.json', { method: 'POST' });
        router.reload({ only: ['auth'] });
    } catch {
        // Ignored: the offer may reappear next time.
    }
}

function end(finished: boolean): void {
    if (!active.value) return;
    active.value = false;
    index.value = 0; // so a restart changes only `active` and shows step 1 once
    void markSeen();
    if (finished) {
        notifySuccess('Tour finished · start it again from “Product tour”');
    }
}

export function useTour() {
    return { active, index, step, pdpId, start, next, back, end, markSeen };
}
