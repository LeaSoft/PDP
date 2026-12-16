<script setup lang="ts">
// Dashboard: "My growth" (your own PDPs) and "My Mentees" (the PDPs you mentor).
// The tabs show for someone with both; who only mentors sees the mentor view
// (with "Mentors grow too"), who only has PDPs sees "My growth". The tab you pick is kept.
import DashboardWelcome from '@/components/dashboard/DashboardWelcome.vue';
import GrowthTab from '@/components/dashboard/GrowthTab.vue';
import MenteesTab, {
    type MenteePdp,
} from '@/components/dashboard/MenteesTab.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { fetchJson } from '@/lib/csrf';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    hasOwnPdps: boolean;
    hasMenteePdps: boolean;
    hasDrafts?: boolean;
}>();
const showWelcome = computed(
    () => !props.hasOwnPdps && !props.hasMenteePdps && !props.hasDrafts,
);

const page = usePage();
const userName = computed(
    () =>
        (page.props.auth as { user: { name: string } | null } | undefined)?.user
            ?.name ?? '',
);

type Tab = 'growth' | 'mentees';
const TAB_KEY = 'dashboard.tab';
const showTabs = computed(() => props.hasMenteePdps && props.hasOwnPdps);
function initialTab(): Tab {
    if (!props.hasMenteePdps) return 'growth';
    if (!props.hasOwnPdps) return 'mentees';
    // ?tab= opens a tab (the product tour uses it), without becoming your choice
    const asked = new URLSearchParams(location.search).get('tab');
    if (asked === 'growth' || asked === 'mentees') return asked;
    let saved: string | null = null;
    try {
        saved = localStorage.getItem(TAB_KEY);
    } catch {
        // storage blocked
    }
    if (saved === 'growth' || saved === 'mentees') return saved;
    return props.hasOwnPdps ? 'growth' : 'mentees';
}
const tab = ref<Tab>(initialTab());
watch(
    () => [props.hasOwnPdps, props.hasMenteePdps],
    () => (tab.value = initialTab()),
);
function setTab(t: Tab) {
    tab.value = t;
    try {
        localStorage.setItem(TAB_KEY, t);
    } catch {
        // storage blocked
    }
}
const tabRefs = ref<Record<Tab, HTMLButtonElement | null>>({
    growth: null,
    mentees: null,
});
// Arrow keys move between the tabs (WAI-ARIA tabs)
function onTabKey(e: KeyboardEvent) {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
    e.preventDefault();
    const next: Tab =
        e.key === 'Home'
            ? 'growth'
            : e.key === 'End'
              ? 'mentees'
              : tab.value === 'growth'
                ? 'mentees'
                : 'growth';
    setTab(next);
    nextTick(() => tabRefs.value[next]?.focus());
}

const pageTitle = computed(() =>
    showWelcome.value ? `Welcome, ${userName.value}` : 'Dashboard',
);
const pageDescription = computed(() => {
    if (showWelcome.value)
        return 'PDP Tracker helps you plan your growth and support the colleagues you mentor.';
    return tab.value === 'mentees'
        ? 'Your mentees’ progress and the entries waiting for your approval.'
        : 'Your level, PDP progress and entries waiting for your mentor.';
});

// Mentees' PDPs load with the page: the "!" on the tab needs their count
const mentees = ref<MenteePdp[] | null>(null);
const menteesFailed = ref(false);
async function loadMentees() {
    menteesFailed.value = false;
    try {
        const res = await fetchJson('/dashboard/mentees.json');
        mentees.value = Array.isArray(res?.pdps) ? res.pdps : [];
    } catch {
        menteesFailed.value = true;
    }
}
const waitingForMe = computed(
    () => mentees.value?.reduce((n, p) => n + p.waiting, 0) ?? 0,
);

function start() {
    if (props.hasMenteePdps) loadMentees();
}
onMounted(() => {
    // Back/forward restores this page from history, so the flags can be stale
    if (showWelcome.value)
        router.reload({ only: ['hasOwnPdps', 'hasMenteePdps', 'hasDrafts'] });
    else start();
});
watch(showWelcome, (welcome) => {
    if (!welcome) start();
});
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :title="pageTitle" :description="pageDescription">
        <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
            <DashboardWelcome v-if="showWelcome" />
            <template v-else>
                <div
                    v-if="showTabs"
                    role="tablist"
                    aria-label="Dashboard"
                    class="inline-flex w-fit gap-1 rounded-lg border p-1"
                    @keydown="onTabKey"
                >
                    <button
                        v-for="t in ['growth', 'mentees'] as Tab[]"
                        :id="`dashboard-tab-${t}`"
                        :key="t"
                        :ref="(el) => (tabRefs[t] = el as HTMLButtonElement)"
                        type="button"
                        role="tab"
                        :aria-selected="tab === t"
                        :aria-controls="`dashboard-panel-${t}`"
                        :tabindex="tab === t ? 0 : -1"
                        class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium"
                        :class="
                            tab === t
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :data-test="`dashboard-tab-${t}`"
                        @click="setTab(t)"
                    >
                        {{ t === 'growth' ? 'My growth' : 'My Mentees' }}
                        <span
                            v-if="t === 'mentees' && waitingForMe"
                            class="grid size-4 place-items-center rounded-full bg-amber-500 text-[10px] font-bold text-white"
                            :title="`${waitingForMe} ${waitingForMe === 1 ? 'entry waits' : 'entries wait'} for your approval`"
                            data-test="mentees-waiting-marker"
                            >!</span
                        >
                        <span
                            v-if="t === 'mentees' && waitingForMe"
                            class="sr-only"
                            >({{ waitingForMe }} waiting for your
                            approval)</span
                        >
                    </button>
                </div>

                <div
                    v-if="tab === 'growth'"
                    id="dashboard-panel-growth"
                    :role="showTabs ? 'tabpanel' : undefined"
                    :aria-labelledby="
                        showTabs ? 'dashboard-tab-growth' : undefined
                    "
                >
                    <GrowthTab />
                </div>
                <div
                    v-else
                    id="dashboard-panel-mentees"
                    :role="showTabs ? 'tabpanel' : undefined"
                    :aria-labelledby="
                        showTabs ? 'dashboard-tab-mentees' : undefined
                    "
                >
                    <MenteesTab
                        :pdps="mentees"
                        :failed="menteesFailed"
                        :has-own-pdps="hasOwnPdps"
                        :has-drafts="hasDrafts"
                        @retry="loadMentees"
                    />
                </div>
            </template>
        </div>
    </AppLayout>
</template>
