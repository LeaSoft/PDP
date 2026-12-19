<script setup lang="ts">
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson } from '@/lib/csrf';
import { Head, router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

type Row = {
    entry_id: number;
    user_name: string;
    pdp_title: string;
    skill_name: string;
    status: 'pending' | 'approved' | 'rejected' | string;
    /** Waiting entries only */
    days_pending: number | null;
    /** Returned: the mentor who returned it; otherwise the PDP's mentors */
    mentor_names: string[];
};

const STATUS: Record<string, { label: string; badge: string }> = {
    pending: {
        label: 'Waiting for approval',
        badge: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
    },
    approved: {
        label: 'Approved',
        badge: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300',
    },
    rejected: {
        label: 'Returned',
        badge: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
    },
};

const loading = ref(false);
const rows = ref<Row[]>([]);
const total = ref(0);
const pageNum = ref(1);
const perPage = ref(20);
const sortBy = ref('created_at');
const sortDir = ref<'asc' | 'desc'>('desc');

// Filters from URL
const status = ref<string | null>(
    new URLSearchParams(location.search).get('status'),
);
const olderThan = ref<number | null>(
    new URLSearchParams(location.search).get('older_than')
        ? Number(new URLSearchParams(location.search).get('older_than'))
        : null,
);
// Mentor filter: no field for it, kept when a link opens the tab with it
const curatorId = ref<number | null>(
    new URLSearchParams(location.search).get('curator_id')
        ? Number(new URLSearchParams(location.search).get('curator_id'))
        : null,
);

const columns = [
    { key: 'user_name', label: 'User', sortable: true },
    { key: 'pdp_title', label: 'PDP', sortable: true },
    { key: 'skill_name', label: 'Skill' },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'days_pending', label: 'Days Pending', sortable: true },
    { key: 'mentor_names', label: 'Mentor' },
];

function toQuery() {
    const p = new URLSearchParams();
    if (status.value) p.set('status', status.value);
    if (olderThan.value) p.set('older_than', String(olderThan.value));
    if (curatorId.value) p.set('curator_id', String(curatorId.value));
    p.set('page', String(pageNum.value));
    p.set('per_page', String(perPage.value));
    p.set('sort_by', sortBy.value);
    p.set('sort_dir', sortDir.value);
    return p;
}

// The empty table's text, for the filters of the last load
const emptyText = ref('No data');

async function load() {
    loading.value = true;
    try {
        const qs = toQuery().toString();
        const res = await fetchJson(`/admin/entries.json?${qs}`);
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
        // Said for what was loaded (not the field being typed in); a page past
        // the end isn't "no data"
        const shown = new URLSearchParams(qs);
        emptyText.value = total.value
            ? 'No rows on this page.'
            : ['status', 'older_than', 'curator_id'].some((k) => shown.has(k))
              ? 'No progress entries match the filters.'
              : 'No progress entries yet.';
    } finally {
        loading.value = false;
    }
}

function syncUrl() {
    const q = toQuery().toString();
    router.visit(`/admin/entries?${q}`, {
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
    sortBy.value = url.searchParams.get('sort_by') || 'created_at';
    sortDir.value = (url.searchParams.get('sort_dir') as any) || 'desc';
    load();
});
</script>

<template>
    <Head title="Admin · Entries" />
    <AdminLayout>
        <div class="mb-4">
            <!-- Filters: caption above the field; they wrap on narrow screens -->
            <div class="flex flex-wrap items-end gap-3 text-xs">
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Status
                    <select
                        class="w-40 rounded-md border bg-background px-3 py-2 text-sm text-foreground"
                        v-model="status"
                        @change="
                            pageNum = 1;
                            syncUrl();
                            load();
                        "
                    >
                        <option :value="null">Any</option>
                        <option value="pending">Waiting for approval</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Returned</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Older than (days)
                    <input
                        class="w-28 rounded-md border bg-background px-3 py-2 text-sm text-foreground"
                        type="number"
                        min="0"
                        v-model.number="olderThan"
                        @change="
                            pageNum = 1;
                            syncUrl();
                            load();
                        "
                    />
                </label>
                <p
                    v-if="curatorId"
                    class="flex items-center gap-2 self-end py-2 text-muted-foreground"
                >
                    One mentor’s entries
                    <button
                        type="button"
                        class="text-primary underline-offset-2 hover:underline"
                        @click="
                            curatorId = null;
                            pageNum = 1;
                            syncUrl();
                            load();
                        "
                    >
                        Show all
                    </button>
                </p>
            </div>
        </div>

        <AdminTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="pageNum"
            :per-page="perPage"
            :sort-by="sortBy"
            default-sort-by="created_at"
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
            <template #cell:status="{ row }">
                <span
                    class="inline-block rounded px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap"
                    :class="STATUS[row.status]?.badge ?? 'bg-muted'"
                    >{{ STATUS[row.status]?.label ?? row.status }}</span
                >
            </template>
            <template #cell:days_pending="{ row }">
                <span class="tabular-nums">{{ row.days_pending ?? '—' }}</span>
            </template>
            <template #cell:mentor_names="{ row }">
                {{
                    row.mentor_names.length ? row.mentor_names.join(', ') : '—'
                }}
            </template>
        </AdminTable>
    </AdminLayout>
</template>
