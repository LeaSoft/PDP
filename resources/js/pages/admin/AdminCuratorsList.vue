<script setup lang="ts">
import AdminTable from '@/components/admin/AdminTable.vue';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson } from '@/lib/csrf';
import { Head, router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

type Row = {
    curator_id: number;
    curator_name: string;
    total_assigned_users: number;
    pending_entries_count: number;
    avg_approval_time_days: number;
};

const loading = ref(false);
const rows = ref<Row[]>([]);
const total = ref(0);
const pageNum = ref(1);
const perPage = ref(20);
const sortBy = ref('pending_entries_count');
const sortDir = ref<'asc' | 'desc'>('desc');
const nudgingCuratorId = ref<number | null>(null);

const overloaded = ref<number | null>(
    new URLSearchParams(location.search).get('overloaded')
        ? Number(new URLSearchParams(location.search).get('overloaded'))
        : null,
);

const columns = [
    { key: 'curator_name', label: 'Mentor', sortable: true },
    { key: 'total_assigned_users', label: 'Assigned Users', sortable: true },
    { key: 'pending_entries_count', label: 'Pending Entries', sortable: true },
    {
        key: 'avg_approval_time_days',
        label: 'Avg Approval (days)',
        sortable: true,
    },
    { key: 'actions', label: '', width: '120px' },
];

function toQuery() {
    const p = new URLSearchParams();
    if (overloaded.value != null) p.set('overloaded', String(overloaded.value));
    p.set('page', String(pageNum.value));
    p.set('per_page', String(perPage.value));
    p.set('sort_by', sortBy.value);
    p.set('sort_dir', sortDir.value);
    return p;
}

async function load() {
    loading.value = true;
    try {
        const qs = toQuery().toString();
        const res = await fetchJson(`/admin/curators.json?${qs}`);
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
    } catch (e: any) {
        notifyError(e?.message || 'Failed to load mentors');
    } finally {
        loading.value = false;
    }
}

function syncUrl() {
    const q = toQuery().toString();
    router.visit(`/admin/curators?${q}`, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: [],
    });
}

watch([pageNum, perPage, sortBy, sortDir], () => {
    syncUrl();
    load();
});

onMounted(() => {
    const url = new URL(location.href);
    pageNum.value = Number(url.searchParams.get('page') || 1);
    perPage.value = Number(url.searchParams.get('per_page') || 20);
    sortBy.value = url.searchParams.get('sort_by') || 'pending_entries_count';
    sortDir.value = (url.searchParams.get('sort_dir') as any) || 'desc';
    load();
});

function rowClass(r: Row) {
    if (r.pending_entries_count > 0) return 'bg-rose-50 dark:bg-rose-950/35';
    return '';
}

async function nudge(row: Row) {
    if (nudgingCuratorId.value === row.curator_id) return;

    nudgingCuratorId.value = row.curator_id;
    try {
        await fetchJson(`/admin/curators/${row.curator_id}/nudge.json`, {
            method: 'POST',
        });
        notifySuccess(`Nudge sent to mentor: ${row.curator_name}`);
    } catch (e: any) {
        notifyError(e?.message || 'Failed to nudge mentor');
    } finally {
        nudgingCuratorId.value = null;
    }
}
</script>

<template>
    <Head title="Admin · Mentors" />
    <AdminLayout>
        <div class="mb-4 flex md:justify-end">
            <!-- Filters: caption above the field; they wrap on narrow screens -->
            <div class="flex flex-wrap items-end gap-3 text-xs">
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Overloaded only
                    <select
                        class="rounded border border-border/80 bg-background px-2 py-1 text-foreground"
                        v-model.number="overloaded"
                        @change="
                            pageNum = 1;
                            syncUrl();
                            load();
                        "
                    >
                        <option :value="null">All</option>
                        <option :value="1">Yes</option>
                        <option :value="0">No</option>
                    </select>
                </label>
            </div>
        </div>

        <AdminTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="pageNum"
            :per-page="perPage"
            :sort-by="sortBy"
            default-sort-by="pending_entries_count"
            :sort-dir="sortDir as any"
            :loading="loading"
            :row-class="rowClass"
            @update:page="pageNum = $event"
            @update:perPage="
                perPage = $event;
                pageNum = 1;
            "
            @update:sort="
                (s) => {
                    sortBy = s.by;
                    sortDir = s.dir;
                    pageNum = 1;
                }
            "
        >
            <template #cell:actions="{ row }">
                <button
                    class="rounded-md border border-primary/40 bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary hover:text-primary-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 dark:border-primary/50 dark:bg-primary/15"
                    :disabled="nudgingCuratorId === row.curator_id"
                    @click="nudge(row)"
                >
                    {{
                        nudgingCuratorId === row.curator_id
                            ? 'Sending...'
                            : 'Nudge'
                    }}
                </button>
            </template>
        </AdminTable>
    </AdminLayout>
</template>
