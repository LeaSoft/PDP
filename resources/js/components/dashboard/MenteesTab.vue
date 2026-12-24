<script setup lang="ts">
// Dashboard → "My Mentees": how your mentees are doing and the entries waiting
// for your approval (oldest first).
import LevelProgress from '@/components/dashboard/LevelProgress.vue';
import { formatKyivDate } from '@/utils/date';
import { etaIsOverdue } from '@/utils/eta';
import { initials as initialsOf } from '@/utils/initials';
import { Link } from '@inertiajs/vue3';
import { Check, ChevronRight, ListChecks, Plus } from 'lucide-vue-next';
import { computed } from 'vue';

export type MenteePdp = {
    id: number;
    title: string;
    status: string;
    eta: string | null;
    owner: {
        id: number;
        name: string;
        email: string;
        level: string | null;
    } | null;
    total: number;
    closed: number;
    waiting: number;
    oldest_waiting_at: string | null;
    first_waiting: {
        skill_id: number;
        skill: string;
        criterion_index: number;
    } | null;
    last_entry_at: string | null;
};

const props = defineProps<{
    pdps: MenteePdp[] | null;
    failed?: boolean;
    /** No PDP of your own: "Mentors grow too" with Add PDP */
    hasOwnPdps: boolean;
    /** Your own PDP is still a draft: the hint points to it, not to a new one */
    hasDrafts?: boolean;
}>();
const emit = defineEmits<{ (e: 'retry'): void }>();

/** "Waiting" marks entries older than this */
// The same days as the mentors' reminder (RemindWaitingApprovals::STALE_DAYS)
const STALE_DAYS = 7;
const DAY = 24 * 60 * 60 * 1000;

// Tiles and "My mentees" are about the open PDPs; closed ones are only counted
const list = computed(() =>
    (props.pdps ?? []).filter((p) => p.status !== 'Done'),
);
const completedCount = computed(
    () => (props.pdps?.length ?? 0) - list.value.length,
);
const pct = (closed: number, total: number) =>
    total ? Math.min(100, Math.round((100 * closed) / total)) : 0;
const isOverdue = (p: MenteePdp) => p.status !== 'Done' && etaIsOverdue(p.eta);
const daysSince = (iso: string | null) =>
    iso
        ? Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / DAY))
        : 0;
// Older than STALE_DAYS, to the millisecond (7 days and 2 hours is older than 7 days)
const isStale = (iso: string | null) =>
    !!iso && Date.now() - new Date(iso).getTime() > STALE_DAYS * DAY;
const initials = (name: string) => initialsOf({ name });

const waitingTotal = computed(() =>
    list.value.reduce((n, p) => n + p.waiting, 0),
);
const overdueCount = computed(() => list.value.filter(isOverdue).length);
// The mean of the PDPs' progress (those with criteria)
const averageProgress = computed(() => {
    const withCriteria = list.value.filter((p) => p.total > 0);
    if (!withCriteria.length) return 0;
    return Math.round(
        withCriteria.reduce((n, p) => n + pct(p.closed, p.total), 0) /
            withCriteria.length,
    );
});

// "Waiting for your approval": one row per PDP, oldest entry first
const waitingRows = computed(() =>
    list.value
        .filter((p) => p.waiting > 0)
        .sort((a, b) =>
            String(a.oldest_waiting_at).localeCompare(
                String(b.oldest_waiting_at),
            ),
        ),
);
const approvalLink = (p: MenteePdp) =>
    p.first_waiting
        ? `/pdps/${p.id}?skill=${p.first_waiting.skill_id}&criterion=${p.first_waiting.criterion_index}`
        : `/pdps/${p.id}?tab=annex`;

/** What a row needs to be ranked by urgency */
type Urgency = {
    waiting: number;
    overdue: boolean;
    oldest: string | null;
    name: string;
};
// ISO dates, the older first; none goes last
const olderFirst = (a: string | null, b: string | null) =>
    a === b ? 0 : !a ? 1 : !b ? -1 : Date.parse(a) - Date.parse(b);
// Most urgent first, as in the prototype: more entries waiting for you, then an
// overdue PDP, then the longest wait; the rest by name
const byUrgency = (a: Urgency, b: Urgency) =>
    b.waiting - a.waiting ||
    Number(b.overdue) - Number(a.overdue) ||
    olderFirst(a.oldest, b.oldest) ||
    a.name.localeCompare(b.name);
const earliest = (dates: (string | null)[]) =>
    dates.filter((d): d is string => !!d).sort(olderFirst)[0] ?? null;

// "My mentees": one row per person, over all of their PDPs you mentor, most
// urgent first
const mentees = computed(() => {
    const byOwner = new Map<
        number,
        {
            id: number;
            name: string;
            level: string | null;
            pdps: MenteePdp[];
        }
    >();
    for (const p of list.value) {
        if (!p.owner) continue;
        const m = byOwner.get(p.owner.id) ?? {
            id: p.owner.id,
            name: p.owner.name,
            level: p.owner.level,
            pdps: [],
        };
        m.pdps.push(p);
        byOwner.set(p.owner.id, m);
    }
    return [...byOwner.values()]
        .map((m) => {
            // The row opens the most urgent of their PDPs (the titles keep the
            // server's order by title)
            const pdps = m.pdps;
            const target = [...pdps].sort((a, b) =>
                byUrgency(
                    {
                        waiting: a.waiting,
                        overdue: isOverdue(a),
                        oldest: a.oldest_waiting_at,
                        name: a.title,
                    },
                    {
                        waiting: b.waiting,
                        overdue: isOverdue(b),
                        oldest: b.oldest_waiting_at,
                        name: b.title,
                    },
                ),
            );
            const total = pdps.reduce((n, p) => n + p.total, 0);
            const closed = pdps.reduce((n, p) => n + p.closed, 0);
            const last = pdps
                .map((p) => p.last_entry_at)
                .filter((d): d is string => !!d)
                .sort()
                .pop();
            return {
                ...m,
                pdps,
                target: target[0]!,
                percent: pct(closed, total),
                waiting: pdps.reduce((n, p) => n + p.waiting, 0),
                overdue: pdps.some(isOverdue),
                oldest: earliest(pdps.map((p) => p.oldest_waiting_at)),
                last: last ?? null,
            };
        })
        .sort(byUrgency);
});
</script>

<template>
    <div class="space-y-6">
        <div
            v-if="!hasOwnPdps"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed px-5 py-3 text-sm"
            data-test="mentors-grow-too"
        >
            <span class="flex items-center gap-2">
                <ListChecks class="size-4 text-primary" aria-hidden="true" />
                <span v-if="hasDrafts"
                    ><b>Your PDP is still a draft.</b> Mentors grow too —
                    publish it to start tracking your growth.</span
                >
                <span v-else
                    ><b>No PDP of your own yet.</b> Mentors grow too — create a
                    PDP for yourself.</span
                >
            </span>
            <Link
                v-if="hasDrafts"
                href="/pdps?tab=drafts"
                class="inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
            >
                Open drafts
            </Link>
            <Link
                v-else
                href="/pdps/new"
                class="inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
            >
                <Plus class="size-4" aria-hidden="true" /> Add PDP
            </Link>
        </div>

        <!-- Who only mentors has no "My growth": the level is shown here -->
        <LevelProgress v-if="!hasOwnPdps" />

        <p v-if="failed" class="text-sm text-destructive" role="alert">
            Couldn’t load your mentees.
            <button
                type="button"
                class="font-medium underline"
                @click="emit('retry')"
            >
                Try again
            </button>
        </p>
        <p v-else-if="!pdps" class="text-sm text-muted-foreground">Loading…</p>

        <template v-else>
            <!-- KPIs -->
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div
                    class="rounded-xl border border-t-4 border-t-slate-400 p-4"
                >
                    <div class="text-sm text-muted-foreground">Mentees</div>
                    <div class="mt-1 text-3xl font-bold tabular-nums">
                        {{ mentees.length }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        {{ list.length }}
                        {{ list.length === 1 ? 'PDP' : 'PDPs' }}
                    </div>
                </div>
                <div
                    class="rounded-xl border border-t-4 border-t-amber-600 p-4"
                >
                    <div class="text-sm text-muted-foreground">
                        Waiting for your approval
                    </div>
                    <div
                        class="mt-1 text-3xl font-bold text-amber-600 tabular-nums dark:text-amber-400"
                        data-test="kpi-waiting"
                    >
                        {{ waitingTotal }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        progress {{ waitingTotal === 1 ? 'entry' : 'entries' }}
                    </div>
                </div>
                <div class="rounded-xl border border-t-4 border-t-red-600 p-4">
                    <div class="text-sm text-muted-foreground">
                        Overdue PDPs
                    </div>
                    <div
                        class="mt-1 text-3xl font-bold tabular-nums"
                        :class="
                            overdueCount ? 'text-red-600 dark:text-red-400' : ''
                        "
                    >
                        {{ overdueCount }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        ETA has passed
                    </div>
                </div>
                <div
                    class="rounded-xl border border-t-4 border-t-green-600 p-4"
                >
                    <div class="text-sm text-muted-foreground">
                        Average progress
                    </div>
                    <div class="mt-1 text-3xl font-bold tabular-nums">
                        {{ averageProgress }}%
                    </div>
                    <div class="text-xs text-muted-foreground">
                        criteria closed
                    </div>
                </div>
            </div>

            <!-- grid-cols-1: one column as wide as the screen, so long truncated names shrink instead of widening it -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- Waiting for your approval -->
                <section
                    data-tour="pending-approvals"
                    class="rounded-xl border p-5"
                    aria-labelledby="mentees-waiting-title"
                >
                    <h3
                        id="mentees-waiting-title"
                        class="flex items-center gap-2 text-base font-semibold"
                    >
                        Waiting for your approval
                        <span
                            class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                            >{{ waitingTotal }}</span
                        >
                    </h3>
                    <p class="mt-1 mb-3 text-sm text-muted-foreground">
                        Oldest first. Open a PDP to approve or return its
                        entries. “Waiting” marks entries older than
                        {{ STALE_DAYS }} days.
                    </p>
                    <ul v-if="waitingRows.length" class="space-y-2">
                        <li v-for="p in waitingRows" :key="p.id">
                            <Link
                                :href="approvalLink(p)"
                                class="flex items-center gap-3 rounded-lg border px-3 py-2.5 hover:bg-muted/40"
                                :data-test="`waiting-${p.id}`"
                            >
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(p.owner?.name || '?') }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate font-semibold"
                                        >{{
                                            p.owner?.name || 'Deleted user'
                                        }}</span
                                    >
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                        :title="
                                            p.first_waiting
                                                ? `Oldest entry: ${p.first_waiting.skill}`
                                                : undefined
                                        "
                                        >{{
                                            [p.title, p.first_waiting?.skill]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}</span
                                    >
                                </span>
                                <span
                                    class="flex shrink-0 flex-col items-end gap-1"
                                >
                                    <span
                                        class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                        >{{ p.waiting }}
                                        {{
                                            p.waiting === 1
                                                ? 'entry'
                                                : 'entries'
                                        }}</span
                                    >
                                    <span
                                        v-if="isStale(p.oldest_waiting_at)"
                                        class="rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-700 dark:bg-red-900/30 dark:text-red-300"
                                        >Waiting
                                        {{ daysSince(p.oldest_waiting_at) }}
                                        days</span
                                    >
                                </span>
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        All caught up: nothing waits for your approval.
                    </p>
                    <Link
                        v-if="waitingRows.length"
                        href="/pdps?tab=mentees"
                        class="mt-3 inline-block rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
                        >All approvals →</Link
                    >
                </section>

                <!-- My mentees -->
                <section
                    class="rounded-xl border p-5"
                    aria-labelledby="mentees-list-title"
                >
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-x-2 gap-y-1"
                    >
                        <h3
                            id="mentees-list-title"
                            class="flex items-center gap-2 text-base font-semibold whitespace-nowrap"
                        >
                            My mentees
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                                >{{ mentees.length }}</span
                            >
                        </h3>
                        <Link
                            href="/pdps?tab=mentees"
                            class="text-sm font-medium text-primary hover:underline"
                            >All mentees’ PDPs →</Link
                        >
                    </div>
                    <ul v-if="mentees.length" class="divide-y">
                        <li v-for="m in mentees" :key="m.id">
                            <Link
                                :href="
                                    m.target.waiting
                                        ? approvalLink(m.target)
                                        : `/pdps/${m.target.id}`
                                "
                                class="flex items-center gap-3 py-3 hover:bg-muted/30"
                                :data-test="`mentee-${m.id}`"
                            >
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(m.name) }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate font-semibold"
                                        >{{ m.name }}</span
                                    >
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{
                                            [
                                                m.level,
                                                m.pdps
                                                    .map((p) => p.title)
                                                    .join(', '),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            m.last
                                                ? `Last entry ${formatKyivDate(m.last)}`
                                                : 'No entries yet'
                                        }}</span
                                    >
                                </span>
                                <span
                                    class="flex w-24 shrink-0 flex-col gap-1.5 sm:w-40"
                                >
                                    <span class="flex items-center gap-2">
                                        <span
                                            class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                        >
                                            <span
                                                class="block h-full rounded-full bg-green-600"
                                                :style="{
                                                    width: m.percent + '%',
                                                }"
                                            ></span>
                                        </span>
                                        <span
                                            class="w-9 text-right text-xs tabular-nums"
                                            >{{ m.percent }}%</span
                                        >
                                    </span>
                                    <span class="flex flex-wrap gap-1">
                                        <span
                                            v-if="m.waiting"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                            >{{ m.waiting }} to approve</span
                                        >
                                        <span
                                            v-if="m.overdue"
                                            class="rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-700 dark:bg-red-900/30 dark:text-red-300"
                                            >Overdue</span
                                        >
                                    </span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No active mentees’ PDPs.
                    </p>
                    <p
                        v-if="completedCount"
                        class="mt-3 flex items-center gap-1.5 text-sm text-muted-foreground"
                        data-test="mentees-completed"
                    >
                        <Check class="size-4 text-primary" aria-hidden="true" />
                        Completed mentees’ PDPs: {{ completedCount }} ·
                        <Link
                            href="/pdps?tab=mentees#completed"
                            class="font-medium text-primary hover:underline"
                            >View</Link
                        >
                    </p>
                </section>
            </div>
        </template>
    </div>
</template>
