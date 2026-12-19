<script setup lang="ts">
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson } from '@/lib/csrf';
import { Head, router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

type Row = {
    pdp_id: number;
    title: string;
    /** A draft may have no owner yet */
    owner_name: string | null;
    mentor_names: string[];
    status: string;
    is_draft: boolean;
    skills_count: number;
    pending_entries_count: number;
};

// PDP status badge; a closed PDP (Done) reads "Closed", as in the PDP list
function statusBadge(row: Row): { label: string; cls: string } {
    // A draft isn't closed (publishing opens it): an old draft saved as Done
    const status =
        row.is_draft && row.status === 'Done' ? 'In Progress' : row.status;
    switch (status) {
        case 'Done':
            return {
                label: 'Closed',
                cls: 'border bg-background text-foreground',
            };
        case 'In Progress':
            return {
                label: 'In Progress',
                cls: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
            };
        case 'Blocked':
            return {
                label: 'Blocked',
                cls: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
            };
        default:
            return {
                label: status || 'Planned',
                cls: 'bg-muted text-muted-foreground',
            };
    }
}

const loading = ref(false);
const rows = ref<Row[]>([]);
const total = ref(0);
const pageNum = ref(1);
const perPage = ref(20);
const sortBy = ref('pending_entries_count');
const sortDir = ref<'asc' | 'desc'>('desc');

const status = ref<string | null>(
    new URLSearchParams(location.search).get('status'),
);

const columns = [
    { key: 'title', label: 'Title', sortable: true },
    { key: 'owner_name', label: 'Owner', sortable: true },
    { key: 'mentor_names', label: 'Mentor' },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'skills_count', label: 'Skills', sortable: true },
    { key: 'pending_entries_count', label: 'Pending Entries', sortable: true },
];

function toQuery() {
    const p = new URLSearchParams();
    if (status.value) p.set('status', String(status.value));
    p.set('page', String(pageNum.value));
    p.set('per_page', String(perPage.value));
    p.set('sort_by', String(sortBy.value));
    p.set('sort_dir', String(sortDir.value));
    return p;
}

// The empty table's text, for the filters of the last load
const emptyText = ref('No data');

async function load() {
    loading.value = true;
    try {
        const qs = toQuery().toString();
        const res = await fetchJson(`/admin/pdps.json?${qs}`);
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
        // Said for what was loaded (not the field being typed in); a page past
        // the end isn't "no data"
        const shown = new URLSearchParams(qs);
        emptyText.value = total.value
            ? 'No rows on this page.'
            : shown.has('status')
              ? 'No PDPs with this status.'
              : 'No PDPs yet.';
    } finally {
        loading.value = false;
    }
}

function syncUrl() {
    const q = toQuery().toString();
    router.visit(`/admin/pdps?${q}`, {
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
</script>

<template>
    <Head title="Admin · PDPs" />
    <AdminLayout>
        <div class="mb-4">
            <!-- Filters: caption above the field; they wrap on narrow screens -->
            <div class="flex flex-wrap items-end gap-3 text-xs">
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Status
                    <select
                        class="w-32 rounded-md border bg-background px-3 py-2 text-sm text-foreground"
                        v-model="status"
                        @change="
                            pageNum = 1;
                            syncUrl();
                            load();
                        "
                    >
                        <option :value="null">All</option>
                        <option value="active">Active</option>
                        <option value="done">Completed</option>
                        <option value="draft">Draft</option>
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
            :empty-text="emptyText"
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
            <template #cell:title="{ row }">
                {{ row.title }}
                <span
                    v-if="row.is_draft"
                    class="ml-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 align-middle text-[11px] font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-300"
                    >Draft</span
                >
            </template>
            <template #cell:owner_name="{ row }">
                {{ row.owner_name ?? '—' }}
            </template>
            <template #cell:mentor_names="{ row }">
                {{
                    row.mentor_names.length ? row.mentor_names.join(', ') : '—'
                }}
            </template>
            <template #cell:status="{ row }">
                <span
                    class="inline-block rounded px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap"
                    :class="statusBadge(row).cls"
                    >{{ statusBadge(row).label }}</span
                >
            </template>
            <template #cell:skills_count="{ row }">
                {{ row.skills_count }}
                {{ row.skills_count === 1 ? 'skill' : 'skills' }}
            </template>
        </AdminTable>
    </AdminLayout>
</template>
