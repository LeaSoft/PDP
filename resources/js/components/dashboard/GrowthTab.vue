<script setup lang="ts">
// Dashboard → "My growth": your level, the progress of one of your PDPs (focus
// skills first), your PDPs and your latest progress entries.
import LevelProgress from '@/components/dashboard/LevelProgress.vue';
import { fetchJson } from '@/lib/csrf';
import { formatKyivDate } from '@/utils/date';
import { etaIsOverdue, formatEta } from '@/utils/eta';
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    Check,
    ChevronRight,
    Paperclip,
    Plus,
    Undo2,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

type Skill = {
    id: number;
    skill: string;
    status: string;
    priority: string;
    eta: string | null;
    total: number;
    closed: number;
};
type GrowthPdp = {
    id: number;
    title: string;
    status: string;
    eta: string | null;
    mentors: string[];
    total: number;
    closed: number;
    skills: Skill[];
};
type Entry = {
    id: number;
    note: string;
    status: 'pending' | 'approved' | 'rejected';
    comment: string | null;
    /** On a closed PDP: neither waiting nor to be changed */
    closed: boolean;
    returned_by: string | null;
    returned_at: string | null;
    created_at: string | null;
    pdp_id: number;
    skill_id: number;
    skill: string;
    criterion_index: number;
    criterion: string | null;
    mentors: string[];
    /** How many attachments (images included) the entry has: “N files” */
    files: number;
};

const data = ref<{
    pdps: GrowthPdp[];
    entries: Entry[];
    returned: number;
    waiting: number;
} | null>(null);
const failed = ref(false);
const selectedId = ref<number | null>(null);
const showDone = ref(false);
// More than FOCUS_LIMIT open skills: the rest behind "Show N more skills"
const FOCUS_LIMIT = 9;
const showAllFocus = ref(false);

async function load() {
    failed.value = false;
    try {
        data.value = await fetchJson('/dashboard/growth.json');
        const ids = data.value?.pdps.map((p) => p.id) ?? [];
        if (!selectedId.value || !ids.includes(selectedId.value))
            selectedId.value = ids[0] ?? null;
    } catch {
        failed.value = true;
    }
}
onMounted(load);

const selected = computed(
    () => data.value?.pdps.find((p) => p.id === selectedId.value) ?? null,
);
watch(selectedId, () => {
    showDone.value = false;
    showAllFocus.value = false;
});

// "My PDPs" lists the open ones; closed (Done) PDPs are counted under "Completed PDPs"
const activePdps = computed(() =>
    (data.value?.pdps ?? []).filter((p) => p.status !== 'Done'),
);
const completedCount = computed(
    () => (data.value?.pdps.length ?? 0) - activePdps.value.length,
);

const PRIORITY: Record<string, number> = { High: 0, Medium: 1, Low: 2 };
// Overdue, blocked and in progress first, then by priority
function rank(s: Skill) {
    if (etaIsOverdue(s.eta)) return 0;
    if (s.status === 'Blocked') return 1;
    if (s.status === 'In Progress') return 2;
    return 3;
}
const focusSkills = computed(() =>
    (selected.value?.skills ?? [])
        .filter((s) => s.status !== 'Done')
        .sort(
            (a, b) =>
                rank(a) - rank(b) ||
                (PRIORITY[a.priority] ?? 3) - (PRIORITY[b.priority] ?? 3),
        ),
);
// One card over the limit is just shown: a button for it would take as much room
const hiddenFocus = computed(() => {
    const extra = focusSkills.value.length - FOCUS_LIMIT;
    return extra > 1 ? extra : 0;
});
const visibleFocus = computed(() =>
    showAllFocus.value || !hiddenFocus.value
        ? focusSkills.value
        : focusSkills.value.slice(0, FOCUS_LIMIT),
);
const focusGrid = ref<HTMLElement | null>(null);
// "Show fewer" shrinks the grid above the button: bring the grid back into view
function toggleFocus() {
    showAllFocus.value = !showAllFocus.value;
    if (!showAllFocus.value)
        nextTick(() => focusGrid.value?.scrollIntoView({ block: 'nearest' }));
}
const doneSkills = computed(() =>
    (selected.value?.skills ?? []).filter((s) => s.status === 'Done'),
);

const pct = (closed: number, total: number) =>
    total ? Math.min(100, Math.round((100 * closed) / total)) : 0;

const STATUS_BAR: Record<string, string> = {
    Planned: 'border-l-slate-400',
    'In Progress': 'border-l-blue-600',
    Done: 'border-l-green-600',
    Blocked: 'border-l-red-600',
};
const STATUS_BADGE: Record<string, string> = {
    Planned:
        'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    'In Progress':
        'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
    Done: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300',
    Blocked: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
};
const PRIORITY_DOT: Record<string, string> = {
    High: 'bg-red-500',
    Medium: 'bg-amber-500',
    Low: 'bg-blue-500',
};
const PRIORITY_TEXT: Record<string, string> = {
    High: 'text-red-600 dark:text-red-400',
    Medium: 'text-amber-600 dark:text-amber-400',
    Low: 'text-blue-600 dark:text-blue-400',
};

const entryLink = (e: Entry) =>
    `/pdps/${e.pdp_id}?skill=${e.skill_id}&criterion=${e.criterion_index}`;
const mentorsText = (list: string[]) => list.join(', ');
</script>

<template>
    <div class="space-y-6">
        <LevelProgress />

        <p v-if="failed" class="text-sm text-destructive" role="alert">
            Couldn’t load your PDPs.
            <button type="button" class="font-medium underline" @click="load">
                Try again
            </button>
        </p>

        <!-- No PDP of your own -->
        <div
            v-else-if="data && !data.pdps.length"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed px-5 py-4 text-sm"
            data-test="growth-empty"
        >
            <span
                ><b>No PDP of your own yet.</b> Create one to plan your growth
                and track it here.</span
            >
            <Link
                href="/pdps/new"
                class="inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
            >
                <Plus class="size-4" aria-hidden="true" /> Add PDP
            </Link>
        </div>

        <template v-else-if="data">
            <!-- PDP Progress -->
            <section
                data-tour="pdp-progress"
                class="rounded-xl border p-5"
                aria-labelledby="growth-progress-title"
            >
                <div
                    class="mb-4 flex flex-wrap items-center justify-between gap-3"
                >
                    <h3
                        id="growth-progress-title"
                        class="text-base font-semibold"
                    >
                        PDP Progress
                    </h3>
                    <!-- The select shrinks (a long PDP title must not widen the card or the page),
                         so "Open PDP" stays inside the card -->
                    <div
                        class="flex w-full min-w-0 items-center gap-2 sm:w-auto"
                    >
                        <label
                            for="growth-pdp"
                            class="text-sm text-muted-foreground"
                            >PDP:</label
                        >
                        <select
                            id="growth-pdp"
                            v-model.number="selectedId"
                            class="w-full max-w-72 min-w-0 flex-1 rounded-md border bg-background px-3 py-1.5 text-sm sm:flex-initial"
                        >
                            <option
                                v-for="p in data.pdps"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.title
                                }}{{ p.status === 'Done' ? ' · closed' : '' }}
                            </option>
                        </select>
                        <Link
                            v-if="selected"
                            :href="`/pdps/${selected.id}`"
                            class="rounded-md border px-3 py-1.5 text-sm font-medium whitespace-nowrap hover:bg-muted"
                            >Open PDP →</Link
                        >
                    </div>
                </div>

                <template v-if="selected">
                    <div class="grid grid-cols-3 gap-4">
                        <div
                            class="rounded-xl border border-t-4 border-t-slate-400 p-4"
                        >
                            <div class="text-xs text-muted-foreground">
                                Total criteria
                            </div>
                            <div class="mt-1 text-3xl font-bold tabular-nums">
                                {{ selected.total }}
                            </div>
                        </div>
                        <div
                            class="rounded-xl border border-t-4 border-t-green-600 p-4"
                        >
                            <div class="text-xs text-muted-foreground">
                                Closed
                            </div>
                            <div
                                class="mt-1 text-3xl font-bold text-green-600 tabular-nums dark:text-green-400"
                            >
                                {{ Math.min(selected.closed, selected.total) }}
                            </div>
                        </div>
                        <div
                            class="rounded-xl border border-t-4 border-t-amber-600 p-4"
                        >
                            <div class="text-xs text-muted-foreground">
                                Remaining
                            </div>
                            <div
                                class="mt-1 text-3xl font-bold text-amber-600 tabular-nums dark:text-amber-400"
                            >
                                {{
                                    Math.max(
                                        0,
                                        selected.total - selected.closed,
                                    )
                                }}
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-5 mb-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                    >
                        <span
                            ><b
                                class="mr-2 font-semibold tracking-wide uppercase"
                                >Focus skills</b
                            >overdue, blocked and in progress first, then by
                            priority · criteria closed / total</span
                        >
                        <span class="flex flex-wrap gap-3">
                            <span
                                v-for="(c, st) in {
                                    Planned: 'bg-slate-400',
                                    'In Progress': 'bg-blue-600',
                                    Done: 'bg-green-600',
                                    Blocked: 'bg-red-600',
                                }"
                                :key="st"
                                class="inline-flex items-center gap-1"
                                ><span
                                    class="size-2.5 rounded-sm"
                                    :class="c"
                                ></span
                                >{{ st }}</span
                            >
                        </span>
                    </div>
                    <div
                        v-if="focusSkills.length"
                        id="growth-focus-skills"
                        ref="focusGrid"
                        class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3"
                        data-test="focus-skills"
                    >
                        <Link
                            v-for="s in visibleFocus"
                            :key="s.id"
                            :href="`/pdps/${selected.id}`"
                            class="rounded-lg border border-l-4 p-3 hover:bg-muted/40"
                            :class="STATUS_BAR[s.status]"
                        >
                            <div class="truncate text-sm font-semibold">
                                {{ s.skill }}
                            </div>
                            <div
                                class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs"
                            >
                                <span
                                    class="rounded px-1.5 py-0.5"
                                    :class="STATUS_BADGE[s.status]"
                                    >{{ s.status }}</span
                                >
                                <span
                                    class="inline-flex items-center gap-1"
                                    :class="PRIORITY_TEXT[s.priority]"
                                    ><span
                                        class="size-2 rounded-full"
                                        :class="PRIORITY_DOT[s.priority]"
                                    ></span
                                    >{{ s.priority }}</span
                                >
                                <span
                                    v-if="s.eta"
                                    class="inline-flex items-center gap-1"
                                    :class="
                                        etaIsOverdue(s.eta)
                                            ? 'text-red-600 dark:text-red-400'
                                            : 'text-muted-foreground'
                                    "
                                    ><CalendarDays
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ formatEta(s.eta)
                                    }}<template v-if="etaIsOverdue(s.eta)">
                                        · overdue</template
                                    ></span
                                >
                                <span
                                    class="ml-auto text-muted-foreground tabular-nums"
                                    >{{ s.closed }} / {{ s.total }}</span
                                >
                            </div>
                            <div
                                class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-blue-600"
                                    :style="{
                                        width: pct(s.closed, s.total) + '%',
                                    }"
                                ></div>
                            </div>
                        </Link>
                    </div>
                    <p
                        v-else-if="selected.skills.length"
                        class="text-sm text-muted-foreground"
                    >
                        All skills of this PDP are done.
                    </p>
                    <p
                        v-else
                        class="text-sm text-muted-foreground"
                        data-test="progress-no-skills"
                    >
                        This PDP has no skills yet.
                        <!-- A closed PDP is read-only: nothing to add there -->
                        <Link
                            v-if="selected.status !== 'Done'"
                            :href="`/pdps/${selected.id}`"
                            class="font-medium text-primary hover:underline"
                            >Add skills</Link
                        >
                    </p>
                    <button
                        v-if="hiddenFocus"
                        type="button"
                        class="mt-3 flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        :aria-expanded="showAllFocus"
                        aria-controls="growth-focus-skills"
                        data-test="focus-more"
                        @click="toggleFocus"
                    >
                        <ChevronRight
                            class="size-4 transition-transform"
                            :class="showAllFocus ? 'rotate-90' : ''"
                            aria-hidden="true"
                        />
                        {{
                            showAllFocus
                                ? 'Show fewer skills'
                                : `Show ${hiddenFocus} more ${hiddenFocus === 1 ? 'skill' : 'skills'}`
                        }}
                    </button>
                    <div v-if="doneSkills.length" class="mt-3">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                            :aria-expanded="showDone"
                            aria-controls="growth-done-skills"
                            @click="showDone = !showDone"
                        >
                            <ChevronRight
                                class="size-4 transition-transform"
                                :class="showDone ? 'rotate-90' : ''"
                                aria-hidden="true"
                            />
                            {{ doneSkills.length }}
                            {{ doneSkills.length === 1 ? 'skill' : 'skills' }}
                            done
                        </button>
                        <ul
                            v-if="showDone"
                            id="growth-done-skills"
                            class="mt-2 space-y-1 pl-5 text-sm text-muted-foreground"
                        >
                            <li v-for="s in doneSkills" :key="s.id">
                                ✓ {{ s.skill }}
                                <span class="tabular-nums"
                                    >· {{ s.closed }} / {{ s.total }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </template>
            </section>

            <!-- grid-cols-1: one column as wide as the screen, so long truncated names shrink instead of widening it -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- My PDPs -->
                <section
                    class="rounded-xl border p-5"
                    aria-labelledby="growth-pdps-title"
                >
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h3
                            id="growth-pdps-title"
                            class="flex items-center gap-2 text-base font-semibold"
                        >
                            My PDPs
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                                >{{ activePdps.length }}</span
                            >
                        </h3>
                        <Link
                            href="/pdps?tab=mine"
                            class="text-sm font-medium text-primary hover:underline"
                            >View all →</Link
                        >
                    </div>
                    <ul class="divide-y">
                        <li
                            v-for="p in activePdps"
                            :key="p.id"
                            class="py-3"
                            data-test="growth-pdp"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <span
                                    class="min-w-0 font-semibold break-words"
                                    >{{ p.title }}</span
                                >
                                <span
                                    class="shrink-0 font-semibold tabular-nums"
                                    >{{ Math.min(p.closed, p.total) }} /
                                    {{ p.total }}</span
                                >
                            </div>
                            <div class="mt-0.5 text-xs text-muted-foreground">
                                {{ p.status
                                }}<template v-if="p.eta">
                                    · ETA {{ formatEta(p.eta) }}</template
                                >
                                · {{ p.skills.length }}
                                {{ p.skills.length === 1 ? 'skill' : 'skills'
                                }}<template v-if="p.mentors.length">
                                    ·
                                    {{
                                        p.mentors.length === 1
                                            ? 'Mentor'
                                            : 'Mentors'
                                    }}: {{ mentorsText(p.mentors) }}</template
                                >
                            </div>
                            <div
                                class="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-green-600"
                                    :style="{
                                        width: pct(p.closed, p.total) + '%',
                                    }"
                                ></div>
                            </div>
                            <div class="mt-2 flex gap-4 text-sm font-medium">
                                <Link
                                    :href="`/pdps/${p.id}`"
                                    class="text-primary hover:underline"
                                    >Skills</Link
                                >
                                <Link
                                    :href="`/pdps/${p.id}?tab=annex`"
                                    class="text-primary hover:underline"
                                    >Progress &amp; Annex</Link
                                >
                            </div>
                        </li>
                    </ul>
                    <p
                        v-if="!activePdps.length"
                        class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm text-muted-foreground"
                    >
                        No active PDPs.
                        <Link
                            href="/pdps/new"
                            class="inline-flex items-center gap-1 rounded-md border px-3 py-1.5 font-medium text-foreground hover:bg-muted"
                        >
                            <Plus class="size-4" aria-hidden="true" /> Add PDP
                        </Link>
                    </p>
                    <p
                        v-if="completedCount"
                        class="mt-2 flex items-center gap-1.5 border-t pt-3 text-sm text-muted-foreground"
                        data-test="growth-completed"
                    >
                        <Check class="size-4" aria-hidden="true" />
                        Completed PDPs: {{ completedCount }} ·
                        <Link
                            href="/pdps?tab=mine#completed"
                            class="font-medium text-primary hover:underline"
                            >View</Link
                        >
                    </p>
                </section>

                <!-- My progress entries -->
                <section
                    class="rounded-xl border p-5"
                    aria-labelledby="growth-entries-title"
                >
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3
                            id="growth-entries-title"
                            class="text-base font-semibold"
                        >
                            My progress entries
                        </h3>
                        <span
                            v-if="data.returned"
                            class="rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-900/30 dark:text-red-300"
                            >{{ data.returned }} returned</span
                        >
                        <span
                            v-if="data.waiting"
                            class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                            >{{ data.waiting }} waiting</span
                        >
                    </div>
                    <ul v-if="data.entries.length" class="space-y-3">
                        <li
                            v-for="e in data.entries"
                            :key="e.id"
                            class="rounded-lg border p-3"
                            data-test="growth-entry"
                        >
                            <Link :href="entryLink(e)" class="block">
                                <div class="text-xs text-muted-foreground">
                                    {{ e.skill
                                    }}<template v-if="e.created_at">
                                        ·
                                        {{
                                            formatKyivDate(e.created_at)
                                        }}</template
                                    >
                                </div>
                                <p
                                    class="mt-1 line-clamp-3 text-sm break-words"
                                >
                                    “{{ e.note }}”
                                </p>
                                <div
                                    v-if="e.status === 'rejected'"
                                    class="mt-2 rounded-md bg-red-50 px-3 py-2 text-sm dark:bg-red-950/40"
                                >
                                    <div
                                        class="flex items-center gap-1 font-semibold text-red-700 dark:text-red-300"
                                    >
                                        <Undo2
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                        Returned<template v-if="e.returned_by">
                                            by {{ e.returned_by }}</template
                                        ><template v-if="e.returned_at">
                                            ·
                                            {{
                                                formatKyivDate(e.returned_at)
                                            }}</template
                                        >
                                    </div>
                                    <p
                                        v-if="e.comment"
                                        class="mt-0.5 break-words whitespace-pre-line"
                                    >
                                        {{ e.comment }}
                                    </p>
                                </div>
                                <div class="mt-2 text-xs">
                                    <span
                                        v-if="e.closed"
                                        class="font-semibold text-muted-foreground"
                                        >Not approved · the PDP is closed</span
                                    >
                                    <span
                                        v-else-if="e.status === 'rejected'"
                                        class="font-semibold text-red-600 dark:text-red-400"
                                        >Needs changes</span
                                    >
                                    <span
                                        v-else-if="e.status === 'pending'"
                                        class="font-semibold text-amber-700 dark:text-amber-300"
                                        >Waiting for approval</span
                                    >
                                    <span
                                        v-else
                                        class="font-semibold text-green-700 dark:text-green-400"
                                        >Approved</span
                                    >
                                    <span
                                        v-if="e.mentors.length"
                                        class="text-muted-foreground"
                                    >
                                        ·
                                        {{
                                            e.mentors.length === 1
                                                ? 'Mentor'
                                                : 'Mentors'
                                        }}: {{ mentorsText(e.mentors) }}</span
                                    >
                                    <span
                                        v-if="e.files"
                                        class="text-muted-foreground"
                                        data-test="growth-entry-files"
                                    >
                                        ·
                                        <Paperclip
                                            class="inline size-3 align-[-2px]"
                                            aria-hidden="true"
                                        />
                                        {{ e.files }}
                                        {{
                                            e.files === 1 ? 'file' : 'files'
                                        }}</span
                                    >
                                </div>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No progress entries yet. Add one to a win criterion on
                        the PDP’s Progress &amp; Annex tab.
                    </p>
                </section>
            </div>
        </template>
        <p v-else class="text-sm text-muted-foreground">Loading…</p>
    </div>
</template>
