<script setup lang="ts">
// PDP List: tabs My PDPs · Mentees · Drafts. A clicked tab goes into the URL
// (?tab=mine|mentees|drafts) and the session, so going back to the list from a
// PDP page shows the same tab; an explicit ?tab= wins (the tour uses ?tab=first).
import HelpTip from '@/components/common/HelpTip.vue';
import CompletedToggle from '@/components/pdps/CompletedToggle.vue';
import PdpCardDetails from '@/components/pdps/PdpCardDetails.vue';
import WaitingApprovals from '@/components/pdps/WaitingApprovals.vue';
import { initials } from '@/utils/initials';
import { router } from '@inertiajs/vue3';
import { Lock, Pencil, Plus } from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

export type Pdp = {
    id: number;
    title: string;
    description?: string;
    priority: 'Low' | 'Medium' | 'High';
    eta?: string;
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    /** Why is it blocked? (status Blocked) */
    blocked_reason?: string | null;
    skills_count?: number;
    user?: { id: number; name?: string; email: string };
    is_draft?: boolean;
    draft_owner?: { id: number; name?: string; email: string } | null;
    draft_mentors?: { id: number; name?: string; email: string }[];
    /** Mentees' PDPs: progress entries waiting for your approval */
    pending_count?: number;
    first_pending?: { skill_id: number; criterion_index: number } | null;
    /** Card counts (published PDPs): criteria closed of all, entries returned
     * and waiting for approval, the mentors and the owner's level */
    criteria_total?: number;
    criteria_closed?: number;
    returned_count?: number;
    waiting_count?: number;
    mentor_names?: string[];
    owner_level?: string | null;
    /** "Close PDP": when, by whom and the summary (status Done) */
    closed_at?: string | null;
    closed_by?: { id: number; name: string } | null;
    close_summary?: string | null;
};

export type PdpTab = 'mine' | 'mentees' | 'drafts';

const props = defineProps<{
    pdps: Pdp[];
    sharedPdps: Pdp[];
    selectedPdpId: number | null;
    activeTab: 'Manage' | 'Annex';
    unseenByPdp?: Record<number, { approved: number; commented: number }>;
    meId?: number | null;
    /** Draft being published (its Publish button shows "Publishing…"). */
    publishingId?: number | null;
    /** Progress entries of your mentees waiting for your approval. */
    toApprove?: number;
    /** False until the lists have loaded: counts and empty states wait for it. */
    loaded?: boolean;
    /** The lists could not be loaded: "Try again" emits retry. */
    loadFailed?: boolean;
}>();

const emit = defineEmits<{
    (e: 'selectPdp', id: number): void;
    (e: 'selectPdpFromShared', id: number): void;
    (e: 'openCreatePdp'): void;
    (e: 'openEditPdp', pdp: Pdp): void;
    (e: 'publishDraft', pdp: Pdp): void;
    (e: 'retry'): void;
    (e: 'openApproval', pdp: Pdp): void;
    /** Approved or returned in "Waiting for your approval": counts reload */
    (e: 'approvalsChanged'): void;
}>();

/** An empty tab: a box that says what will appear there */
const EMPTY =
    'rounded-lg border bg-card px-6 py-8 text-center text-sm text-muted-foreground';

const PUBLISH_HELP =
    'The person in “PDP for” and the mentors will see the PDP. Both are required to publish.';

// Your drafts come with your PDPs; they have their own tab
const drafts = computed(() => props.pdps.filter((p) => p.is_draft));
// Closed PDPs (status Done) go to "Completed" at the end of each list
const isClosed = (p: Pdp) => !p.is_draft && p.status === 'Done';
const byClosed = (a: Pdp, b: Pdp) => Number(isClosed(a)) - Number(isClosed(b));
const ownedPdps = computed(() =>
    props.pdps.filter((p) => !p.is_draft).sort(byClosed),
);
// Mentees' PDPs with entries to approve first (the rest keep their order)
const sortedShared = computed(() =>
    [...props.sharedPdps].sort(
        (a, b) =>
            byClosed(a, b) ||
            Number(!!b.pending_count) - Number(!!a.pending_count),
    ),
);
const closedCount = (list: Pdp[]) => list.filter(isClosed).length;
const activeCount = (list: Pdp[]) => list.length - closedCount(list);
// "Completed" (each tab its own) is folded until you open it, or come by the
// dashboard's "Completed … · View" (/pdps?tab=…#completed)
const completedOpen = ref({ mine: false, mentees: false });
/** The active PDPs, then the closed ones (only when there are any) */
const groups = (list: Pdp[]) => {
    const closed = list.filter(isClosed);
    return [
        { closed: false, items: list.filter((p) => !isClosed(p)) },
        ...(closed.length ? [{ closed: true, items: closed }] : []),
    ];
};
/**
 * The tour's "PDP card": the first card shown (the first active one, or the
 * first closed one when Completed is open); null puts it on Completed
 */
const tourCardId = (list: Pdp[], t: 'mine' | 'mentees') =>
    (
        list.find((p) => !isClosed(p)) ??
        (completedOpen.value[t] ? list.find(isClosed) : undefined)
    )?.id ?? null;
const entriesText = (n: number) => `${n} ${n === 1 ? 'entry' : 'entries'}`;

const TABS: PdpTab[] = ['mine', 'mentees', 'drafts'];
const TAB_KEY = 'pdp.listTab';
/**
 * The tab to open: ?tab= first, otherwise the tab you left in this session
 * (Back from a PDP page links to /pdps). ?tab=first (the tour) means your first
 * non-empty list: My PDPs, otherwise Mentees. Read in the browser only (SSR).
 */
function tabFromUrl(): PdpTab | 'first' {
    let t = new URLSearchParams(window.location.search).get('tab');
    if (t === 'first') return 'first';
    if (!t) {
        try {
            t = sessionStorage.getItem(TAB_KEY);
        } catch {
            // storage off
        }
    }
    return TABS.includes(t as PdpTab) ? (t as PdpTab) : 'mine';
}
// The server render and the first browser render both show My PDPs
const tab = ref<PdpTab>('mine');
let wantFirst = false;
onMounted(() => {
    const t = tabFromUrl();
    wantFirst = t === 'first';
    if (!wantFirst) tab.value = t as PdpTab;
    resolveFirst();
});
// ?tab=first: decided once the lists are loaded; the address is left as is,
// so the tour does not reload the page between its steps
function resolveFirst() {
    if (!wantFirst || props.loaded === false) return;
    wantFirst = false;
    tab.value =
        !activeCount(ownedPdps.value) && activeCount(props.sharedPdps)
            ? 'mentees'
            : 'mine';
}
watch(() => props.loaded, resolveFirst);
// /pdps?tab=mine#completed or ?tab=mentees#completed (the dashboard's
// "Completed … · View"): once the list is there, scroll to its Completed heading;
// on the mentees tab once more when the waiting entries above it have loaded
function scrollToCompleted() {
    if (window.location.hash !== '#completed' || props.loaded === false) return;
    if (tab.value === 'mine' || tab.value === 'mentees')
        completedOpen.value[tab.value] = true;
    nextTick(() =>
        document
            .getElementById('completed')
            ?.scrollIntoView({ block: 'start' }),
    );
}
onMounted(scrollToCompleted);
watch(() => props.loaded, scrollToCompleted);
// The address is not rewritten on load: old links (/pdps?tab=annex&pdp=…) are
// redirected by the page, which reads them after this component mounts
const tabEls = ref<Record<string, HTMLButtonElement | null>>({});

function setTab(t: PdpTab, focus = false) {
    tab.value = t;
    try {
        sessionStorage.setItem(TAB_KEY, t);
    } catch {
        // storage off
    }
    const url = new URL(window.location.href);
    url.searchParams.set('tab', t);
    // Through Inertia, so its page URL stays in step with the address
    router.replace({
        url: url.pathname + url.search,
        preserveState: true,
        preserveScroll: true,
    });
    if (focus) nextTick(() => tabEls.value[t]?.focus());
}
// Arrow keys move between tabs (WAI-ARIA tabs pattern)
function onTabKey(e: KeyboardEvent) {
    const i = TABS.indexOf(tab.value);
    let next = -1;
    if (e.key === 'ArrowRight') next = (i + 1) % TABS.length;
    else if (e.key === 'ArrowLeft') next = (i + TABS.length - 1) % TABS.length;
    else if (e.key === 'Home') next = 0;
    else if (e.key === 'End') next = TABS.length - 1;
    if (next < 0) return;
    e.preventDefault();
    setTab(TABS[next], true);
}

// Publishing the last draft: open the tab the PDP moved to — My PDPs when it is
// yours, Mentees when it is for someone you mentor (the lists reload one by one)
let movedId: number | null = null;
watch(
    () => drafts.value.map((d) => d.id),
    (now, before) => {
        if (tab.value !== 'drafts' || now.length || !before?.length) return;
        movedId = before[0];
        followMoved();
    },
);
function followMoved() {
    if (movedId == null || tab.value !== 'drafts') return;
    if (ownedPdps.value.some((p) => p.id === movedId)) setTab('mine');
    else if (props.sharedPdps.some((p) => p.id === movedId)) setTab('mentees');
    else return;
    movedId = null;
}
watch(() => [props.pdps, props.sharedPdps], followMoved);

const tabs = computed(() => [
    // The counts are of active PDPs; closed ones are under "Completed"
    {
        key: 'mine' as const,
        label: 'My PDPs',
        count: activeCount(ownedPdps.value),
    },
    {
        key: 'mentees' as const,
        label: 'Mentees',
        count: activeCount(props.sharedPdps),
    },
    { key: 'drafts' as const, label: 'Drafts', count: drafts.value.length },
]);

const personName = (u?: { id: number; name?: string; email: string } | null) =>
    !u ? '' : u.id === props.meId ? 'you' : u.name || u.email;

function statusColor(status: string) {
    // Done = closed: grey, as its "Closed" badge
    if (status === 'Done') return 'bg-slate-300 dark:bg-slate-600';
    if (status === 'In Progress') return 'bg-blue-500';
    if (status === 'Blocked') return 'bg-red-500';
    return 'bg-slate-400';
}
</script>

<template>
    <div data-tour="pdp-lists">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div
                role="tablist"
                aria-label="PDP List"
                class="inline-flex flex-wrap gap-1 rounded-lg border bg-card p-1"
                @keydown="onTabKey"
            >
                <button
                    v-for="t in tabs"
                    :id="`pdp-tab-${t.key}`"
                    :key="t.key"
                    :ref="(el) => (tabEls[t.key] = el as HTMLButtonElement)"
                    type="button"
                    role="tab"
                    :aria-selected="tab === t.key"
                    :aria-controls="
                        tab === t.key ? `pdp-panel-${t.key}` : undefined
                    "
                    :tabindex="tab === t.key ? 0 : -1"
                    :data-test="`pdp-tab-${t.key}`"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                    :class="
                        tab === t.key
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="setTab(t.key)"
                >
                    {{ t.label }}
                    <span
                        class="inline-flex min-w-[20px] items-center justify-center rounded-full px-1.5 py-0.5 text-[11px] leading-none font-medium"
                        :class="
                            tab === t.key
                                ? 'bg-white/25 text-primary-foreground'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ loaded === false ? '…' : t.count }}</span
                    >
                    <span
                        v-if="t.key === 'mentees' && toApprove"
                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] leading-none font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                        >{{ toApprove }} to approve</span
                    >
                </button>
            </div>
            <button
                v-if="activeTab !== 'Annex'"
                data-tour="add-pdp"
                class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground shadow-sm hover:opacity-90"
                @click="emit('openCreatePdp')"
            >
                <Plus class="size-4" />
                Add PDP
            </button>
        </div>

        <p v-if="loadFailed" class="text-sm text-destructive" role="alert">
            Couldn’t load the PDPs.
            <button
                type="button"
                class="underline underline-offset-2"
                @click="emit('retry')"
            >
                Try again
            </button>
        </p>
        <p
            v-else-if="loaded === false"
            class="text-sm text-muted-foreground"
            role="status"
        >
            Loading…
        </p>

        <!-- My PDPs -->
        <div
            v-else-if="tab === 'mine'"
            id="pdp-panel-mine"
            role="tabpanel"
            aria-labelledby="pdp-tab-mine"
        >
            <div v-if="ownedPdps.length" class="space-y-2">
                <template
                    v-for="g in groups(ownedPdps)"
                    :key="g.closed ? 'closed' : 'active'"
                >
                    <p
                        v-if="!g.closed && !g.items.length"
                        class="text-sm text-muted-foreground"
                    >
                        No active PDPs.
                    </p>
                    <CompletedToggle
                        v-if="g.closed"
                        v-model:open="completedOpen.mine"
                        :count="g.items.length"
                        controls="completed-mine"
                        :data-tour="
                            tourCardId(ownedPdps, 'mine') == null
                                ? 'pdp-card'
                                : undefined
                        "
                        data-test="pdp-completed-mine"
                    />
                    <div
                        v-if="!g.closed || completedOpen.mine"
                        :id="g.closed ? 'completed-mine' : undefined"
                        class="space-y-2"
                    >
                        <div
                            v-for="p in g.items"
                            :key="p.id"
                            role="link"
                            tabindex="0"
                            :aria-label="`Open ${p.title}`"
                            :data-tour="
                                p.id === tourCardId(ownedPdps, 'mine')
                                    ? 'pdp-card'
                                    : undefined
                            "
                            :data-test="`my-pdp-${p.id}`"
                            class="group relative w-full cursor-pointer overflow-hidden rounded-lg border bg-card py-3 pr-3 pl-4 text-left text-sm transition-colors"
                            :class="
                                selectedPdpId === p.id
                                    ? 'border-primary/60 bg-primary/5'
                                    : 'border-border hover:border-foreground/25'
                            "
                            @click="emit('selectPdp', p.id)"
                            @keydown.enter.self.prevent="
                                emit('selectPdp', p.id)
                            "
                        >
                            <!-- Status accent bar -->
                            <div
                                class="absolute top-0 left-0 h-full w-1 rounded-l-lg"
                                :class="statusColor(p.status)"
                            ></div>

                            <div class="flex items-start gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="truncate font-semibold transition-colors group-hover:text-primary"
                                            >{{ p.title }}</span
                                        >
                                        <!-- Unseen badges -->
                                        <template
                                            v-if="
                                                unseenByPdp && unseenByPdp[p.id]
                                            "
                                        >
                                            <span
                                                v-if="
                                                    unseenByPdp[p.id].approved
                                                "
                                                class="inline-flex items-center gap-1 rounded-full bg-green-100 px-1.5 py-0.5 text-[10px] text-green-700 dark:bg-green-900/30 dark:text-green-300"
                                            >
                                                <svg
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                    class="h-3 w-3"
                                                >
                                                    <path
                                                        fill-rule="evenodd"
                                                        d="M16.704 5.29a1 1 0 010 1.414l-7.5 7.5a1 1 0 01-1.414 0l-3-3a1 1 0 111.414-1.414l2.293 2.293 6.793-6.793a1 1 0 011.414 0z"
                                                        clip-rule="evenodd"
                                                    />
                                                </svg>
                                                {{ unseenByPdp[p.id].approved }}
                                            </span>
                                            <span
                                                v-if="
                                                    unseenByPdp[p.id].commented
                                                "
                                                class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                            >
                                                <svg
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                    class="h-3 w-3"
                                                >
                                                    <path
                                                        d="M18 10c0 3.866-3.582 7-8 7a9.225 9.225 0 01-2.9-.46L4 17l.46-3.1A7.827 7.827 0 013 10c0-3.866 3.582-7 8-7s7 3.134 7 7z"
                                                    />
                                                </svg>
                                                {{
                                                    unseenByPdp[p.id].commented
                                                }}
                                            </span>
                                        </template>
                                    </div>
                                    <PdpCardDetails :pdp="p" show-mentors>
                                        <span
                                            v-if="p.returned_count"
                                            class="rounded bg-red-100 px-1.5 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-900/30 dark:text-red-300"
                                            :data-test="`returned-${p.id}`"
                                            >{{
                                                entriesText(p.returned_count)
                                            }}
                                            returned</span
                                        >
                                        <span
                                            v-if="p.waiting_count"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                            :data-test="`waiting-${p.id}`"
                                            >{{
                                                entriesText(p.waiting_count)
                                            }}
                                            waiting for approval</span
                                        >
                                    </PdpCardDetails>
                                </div>
                                <button
                                    v-if="!isClosed(p)"
                                    type="button"
                                    class="grid size-8 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    :aria-label="`Edit ${p.title}`"
                                    title="Edit PDP"
                                    @click.stop="emit('openEditPdp', p)"
                                    @keydown.enter.stop
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            <p v-else :class="EMPTY" data-test="pdp-empty-mine">
                You have no PDPs yet. Add PDP to start tracking your
                growth<template v-if="drafts.length"
                    >, or publish one of your
                    <button
                        type="button"
                        class="font-medium text-primary hover:underline"
                        @click="setTab('drafts')"
                    >
                        drafts
                    </button></template
                >.
            </p>
        </div>

        <!-- Mentees' PDPs -->
        <div
            v-else-if="tab === 'mentees'"
            id="pdp-panel-mentees"
            data-tour="mentee-approvals"
            role="tabpanel"
            aria-labelledby="pdp-tab-mentees"
        >
            <WaitingApprovals
                v-if="loaded"
                @changed="emit('approvalsChanged')"
                @loaded="scrollToCompleted"
            />
            <div v-if="sharedPdps.length" class="space-y-2">
                <template
                    v-for="g in groups(sortedShared)"
                    :key="g.closed ? 'closed' : 'active'"
                >
                    <p
                        v-if="!g.closed && !g.items.length"
                        class="text-sm text-muted-foreground"
                    >
                        No active PDPs.
                    </p>
                    <CompletedToggle
                        v-if="g.closed"
                        v-model:open="completedOpen.mentees"
                        :count="g.items.length"
                        controls="completed-mentees"
                        :data-tour="
                            tourCardId(sortedShared, 'mentees') == null
                                ? 'pdp-card'
                                : undefined
                        "
                        data-test="pdp-completed-mentees"
                    />
                    <div
                        v-if="!g.closed || completedOpen.mentees"
                        :id="g.closed ? 'completed-mentees' : undefined"
                        class="space-y-2"
                    >
                        <div
                            v-for="p in g.items"
                            :key="'s-' + p.id"
                            role="link"
                            tabindex="0"
                            :aria-label="`Open ${p.user ? `${p.user.name || p.user.email}: ` : ''}${p.title}`"
                            :data-tour="
                                p.id === tourCardId(sortedShared, 'mentees')
                                    ? 'pdp-card'
                                    : undefined
                            "
                            :data-test="`mentee-pdp-${p.id}`"
                            class="group relative w-full cursor-pointer overflow-hidden rounded-lg border bg-card py-3 pr-3 pl-4 text-left text-sm transition-colors"
                            :class="
                                selectedPdpId === p.id
                                    ? 'border-primary/60 bg-primary/5'
                                    : p.pending_count
                                      ? 'border-amber-300 bg-amber-50/40 hover:border-amber-400 dark:border-amber-700/70 dark:bg-amber-950/20'
                                      : 'border-border hover:border-foreground/25'
                            "
                            @click="emit('selectPdpFromShared', p.id)"
                            @keydown.enter.self.prevent="
                                emit('selectPdpFromShared', p.id)
                            "
                        >
                            <div
                                class="absolute top-0 left-0 h-full w-1 rounded-l-lg"
                                :class="statusColor(p.status)"
                            ></div>

                            <div class="flex items-start gap-3">
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-full border bg-muted text-xs font-semibold"
                                    aria-hidden="true"
                                    >{{
                                        initials(p.user ?? { email: '?' })
                                    }}</span
                                >
                                <div class="min-w-0 flex-1">
                                    <div class="truncate">
                                        <span
                                            class="font-semibold"
                                            :title="p.user?.email"
                                            >{{
                                                p.user
                                                    ? p.user.name ||
                                                      p.user.email
                                                    : 'Deleted user'
                                            }}</span
                                        ><span
                                            v-if="p.owner_level"
                                            class="text-xs text-muted-foreground"
                                        >
                                            · {{ p.owner_level }}</span
                                        >
                                    </div>
                                    <div
                                        class="truncate text-sm font-medium text-muted-foreground transition-colors group-hover:text-primary"
                                    >
                                        {{ p.title }}
                                    </div>
                                    <PdpCardDetails :pdp="p">
                                        <button
                                            v-if="p.pending_count"
                                            type="button"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 hover:bg-amber-200 dark:bg-amber-900/30 dark:text-amber-200 dark:hover:bg-amber-900/60"
                                            :title="`Open the ${p.pending_count === 1 ? 'entry' : 'first entry'} waiting for your approval`"
                                            :data-test="`approve-${p.id}`"
                                            @click.stop="
                                                emit('openApproval', p)
                                            "
                                            @keydown.enter.stop
                                        >
                                            {{ entriesText(p.pending_count) }}
                                            waiting for approval →
                                        </button>
                                    </PdpCardDetails>
                                </div>
                                <button
                                    v-if="!isClosed(p)"
                                    type="button"
                                    class="grid size-8 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    :aria-label="`Edit ${p.title}`"
                                    title="Edit PDP"
                                    @click.stop="emit('openEditPdp', p)"
                                    @keydown.enter.stop
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            <p v-else :class="EMPTY" data-test="pdp-empty-mentees">
                You have no mentees yet. When someone assigns you as a mentor,
                their PDPs appear here.
            </p>
        </div>

        <!-- Drafts: only you see them -->
        <div
            v-else
            id="pdp-panel-drafts"
            role="tabpanel"
            aria-labelledby="pdp-tab-drafts"
            data-test="pdp-drafts"
        >
            <p class="mb-3 text-[13px] text-muted-foreground">
                Only you can see drafts. Publish a draft to share it with the
                person and the mentors.
            </p>
            <div v-if="drafts.length" class="space-y-2">
                <div
                    v-for="(p, i) in drafts"
                    :key="'d-' + p.id"
                    role="link"
                    tabindex="0"
                    :data-tour="i === 0 ? 'pdp-card' : undefined"
                    :aria-label="`Open draft ${p.title}`"
                    class="group relative flex w-full cursor-pointer flex-wrap items-center gap-3 rounded-lg border border-l-4 border-dashed border-amber-400/80 bg-card py-3 pr-3 pl-4 text-left text-sm transition-colors hover:border-amber-500 dark:border-amber-500/60"
                    @click="emit('selectPdp', p.id)"
                    @keydown.enter.self.prevent="emit('selectPdp', p.id)"
                >
                    <div class="min-w-0 flex-1">
                        <span
                            class="block truncate font-semibold transition-colors group-hover:text-primary"
                            >{{ p.title }}</span
                        >
                        <div
                            class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[11px] text-muted-foreground"
                        >
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                ><Lock class="size-3" aria-hidden="true" />
                                Draft · only you</span
                            >
                            <span
                                >PDP for:
                                <template v-if="p.draft_owner">{{
                                    personName(p.draft_owner)
                                }}</template>
                                <i v-else>not chosen</i></span
                            >
                            <span
                                >· Mentors:
                                <template v-if="p.draft_mentors?.length">{{
                                    p.draft_mentors
                                        .map((m) => personName(m))
                                        .join(', ')
                                }}</template>
                                <i v-else>none</i></span
                            >
                            <span>· {{ p.skills_count ?? 0 }} skills</span>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            class="rounded-md bg-primary px-2.5 py-1 text-xs font-medium text-primary-foreground hover:opacity-90 disabled:opacity-60"
                            :disabled="props.publishingId === p.id"
                            :data-test="`publish-draft-${p.id}`"
                            @click.stop="emit('publishDraft', p)"
                            @keydown.enter.stop
                        >
                            {{
                                props.publishingId === p.id
                                    ? 'Publishing…'
                                    : 'Publish'
                            }}
                        </button>
                        <HelpTip :text="PUBLISH_HELP" />
                        <button
                            type="button"
                            class="grid size-7 place-items-center rounded-md hover:bg-muted"
                            :aria-label="`Edit draft ${p.title}`"
                            title="Edit draft"
                            @click.stop="emit('openEditPdp', p)"
                            @keydown.enter.stop
                        >
                            <Pencil class="size-3.5" />
                        </button>
                    </div>
                </div>
            </div>
            <p v-else :class="EMPTY" data-test="pdp-empty-drafts">
                No drafts. On Create PDP, “Save as draft” keeps a plan visible
                only to you until you publish it.
            </p>
        </div>
    </div>
</template>
