<script setup lang="ts">
// Admin panel → Overview: the company's numbers, each opening its tab. Rows that
// need attention (entries waiting, overloaded mentors) are tinted red.
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { Head, Link } from '@inertiajs/vue3';
import { RefreshCw } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type Metrics = {
    users: { total: number; active_last_7_days: number };
    pdps: { total: number; active: number; completed: number; deleted: number };
    entries: { pending: number; pending_over_7_days: number };
    curators: { total: number; overloaded: number };
};

const loading = ref(false);
const error = ref<string | null>(null);
const data = ref<Metrics | null>(null);
const lastUpdatedAt = ref<string | null>(null);
let intervalId: number | null = null;
let seq = 0;

async function load() {
    const mine = ++seq;
    loading.value = true;
    error.value = null;
    try {
        const res = await fetchJson('/admin/dashboard');
        if (mine !== seq) return;
        data.value = res as Metrics;
        lastUpdatedAt.value = new Date().toLocaleTimeString('en-GB');
    } catch (e: unknown) {
        if (mine === seq)
            error.value =
                'Couldn’t load the metrics: ' +
                jsonErrorMessage(e, 'check the connection and press Refresh.');
    } finally {
        if (mine === seq) loading.value = false;
    }
}

onMounted(() => {
    load();
    // Auto-refresh every ~90 seconds
    intervalId = window.setInterval(load, 90_000);
});
onBeforeUnmount(() => {
    if (intervalId) window.clearInterval(intervalId);
});

type MetricRow = {
    label: string;
    value: number;
    href: string;
    /** Needs attention: the row is tinted red */
    problem?: boolean;
};

const rows = computed<MetricRow[]>(() => {
    const d = data.value;
    if (!d) return [];
    const list: MetricRow[] = [
        { label: 'Users — Total', value: d.users.total, href: '/admin/users' },
        {
            label: 'Users — Active (7d)',
            value: d.users.active_last_7_days,
            href: '/admin/users?active_last_days=7',
        },
        { label: 'PDPs — Total', value: d.pdps.total, href: '/admin/pdps' },
        {
            label: 'PDPs — Active',
            value: d.pdps.active,
            href: '/admin/pdps?status=active',
        },
        {
            label: 'PDPs — Completed',
            value: d.pdps.completed,
            href: '/admin/pdps?status=done',
        },
        {
            label: 'Entries — Pending',
            value: d.entries.pending,
            href: '/admin/entries?status=pending',
            problem: d.entries.pending > 0,
        },
        {
            label: 'Entries — Pending > 7d',
            value: d.entries.pending_over_7_days,
            href: '/admin/entries?status=pending&older_than=7',
            problem: d.entries.pending_over_7_days > 0,
        },
        {
            label: 'Mentors — Total',
            value: d.curators.total,
            href: '/admin/curators',
        },
    ];
    // Shown only when there is a problem
    if (d.curators.overloaded > 0)
        list.push({
            label: 'Mentors — Overloaded',
            value: d.curators.overloaded,
            href: '/admin/curators?overloaded=1',
            problem: true,
        });
    list.push({
        label: 'PDPs — Deleted',
        value: d.pdps.deleted,
        href: '/admin/deleted',
    });
    return list;
});
</script>

<template>
    <Head title="Admin panel" />
    <AdminLayout>
        <section
            class="rounded-xl border p-5"
            aria-labelledby="admin-overview-title"
        >
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 id="admin-overview-title" class="text-base font-semibold">
                    Global overview
                </h2>
                <div class="flex items-center gap-3">
                    <span
                        v-if="lastUpdatedAt"
                        class="text-xs text-muted-foreground"
                        data-test="admin-updated"
                        >Last updated at {{ lastUpdatedAt }}</span
                    >
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-sm hover:bg-muted disabled:opacity-60"
                        :disabled="loading"
                        :aria-busy="loading"
                        @click="load"
                    >
                        <RefreshCw
                            class="size-3.5"
                            :class="loading ? 'animate-spin' : ''"
                            aria-hidden="true"
                        />
                        Refresh
                    </button>
                </div>
            </div>

            <p v-if="error" class="mb-3 text-sm text-destructive" role="alert">
                {{ error }}
            </p>
            <p
                v-if="!data && loading"
                class="text-sm text-muted-foreground"
                role="status"
            >
                Loading…
            </p>

            <table v-if="data" class="w-full table-auto text-sm">
                <thead>
                    <tr>
                        <th
                            class="px-2 py-2 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Metric
                        </th>
                        <th
                            class="px-2 py-2 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Value
                        </th>
                        <th class="px-2 py-2">
                            <span class="sr-only">Open</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="row.label"
                        class="border-t"
                        :class="
                            row.problem ? 'bg-red-50 dark:bg-red-950/30' : ''
                        "
                        :data-test="
                            row.problem ? 'admin-metric-problem' : undefined
                        "
                    >
                        <td class="px-2 py-2.5">{{ row.label }}</td>
                        <td
                            class="w-1/3 px-2 py-2.5 font-semibold tabular-nums"
                        >
                            {{ row.value }}
                        </td>
                        <td class="px-2 py-2.5 text-right">
                            <Link
                                :href="row.href"
                                class="inline-block rounded-md border bg-background px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                :aria-label="`Open tab: ${row.label}`"
                            >
                                Open tab
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </AdminLayout>
</template>
