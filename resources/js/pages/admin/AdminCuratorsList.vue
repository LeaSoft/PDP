<script setup lang="ts">
import AdminTable from '@/components/admin/AdminTable.vue';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { formatKyivDateTime } from '@/utils/date';
import { Head, Link, router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

type Row = {
    curator_id: number;
    curator_name: string;
    total_assigned_users: number;
    pending_entries_count: number;
    avg_approval_time_days: number;
    /** The last nudge, from any admin (ISO); the next one waits nudgeCooldownHours */
    last_nudged_at: string | null;
};

const loading = ref(false);
const rows = ref<Row[]>([]);
const total = ref(0);
const nudgeCooldownHours = ref(24);
const pageNum = ref(1);
const perPage = ref(20);
const sortBy = ref('pending_entries_count');
const sortDir = ref<'asc' | 'desc'>('desc');
const nudgingCuratorId = ref<number | null>(null);

// Only "overloaded only" (from Overview); there is no other filter value
const overloaded = ref<number | null>(
    new URLSearchParams(location.search).get('overloaded') === '1' ? 1 : null,
);

const columns = [
    { key: 'curator_name', label: 'Mentor', sortable: true },
    { key: 'total_assigned_users', label: 'Assigned Users', sortable: true },
    { key: 'pending_entries_count', label: 'Pending Entries', sortable: true },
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

// The empty table's text, for the filters of the last load
const emptyText = ref('No data');

async function load() {
    loading.value = true;
    try {
        const qs = toQuery().toString();
        const res = await fetchJson(`/admin/curators.json?${qs}`);
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
        nudgeCooldownHours.value = Number(
            res?.meta?.nudge_cooldown_hours || nudgeCooldownHours.value,
        );
        // Said for what was loaded (not the field being typed in); a page past
        // the end isn't "no data"
        const shown = new URLSearchParams(qs);
        emptyText.value = total.value
            ? 'No rows on this page.'
            : shown.get('overloaded') === '1'
              ? 'No overloaded mentors.'
              : 'No mentors assigned yet.';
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

/** Nudged less than nudgeCooldownHours ago: the server would refuse another one */
function recentlyNudged(row: Row): boolean {
    if (!row.last_nudged_at) return false;
    const at = new Date(row.last_nudged_at).getTime();
    return Date.now() - at < nudgeCooldownHours.value * 3600 * 1000;
}

async function nudge(row: Row) {
    if (nudgingCuratorId.value === row.curator_id || recentlyNudged(row))
        return;

    nudgingCuratorId.value = row.curator_id;
    try {
        await fetchJson(`/admin/curators/${row.curator_id}/nudge.json`, {
            method: 'POST',
        });
        row.last_nudged_at = new Date().toISOString();
        notifySuccess(`Nudge sent to mentor: ${row.curator_name}`);
    } catch (e: any) {
        notifyError(jsonErrorMessage(e, 'Couldn’t nudge the mentor'));
    } finally {
        nudgingCuratorId.value = null;
    }
}
</script>

<template>
    <Head title="Admin · Mentors" />
    <AdminLayout>
        <!-- Overview → "Mentors — Overloaded" opens the tab with this filter -->
        <p
            v-if="overloaded === 1"
            class="mb-4 flex items-center gap-2 text-xs text-muted-foreground"
        >
            Overloaded mentors only
            <button
                type="button"
                class="text-primary underline-offset-2 hover:underline"
                @click="
                    overloaded = null;
                    pageNum = 1;
                    syncUrl();
                    load();
                "
            >
                Show all
            </button>
        </p>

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
            <template #cell:pending_entries_count="{ row }">
                <Link
                    v-if="row.pending_entries_count > 0"
                    :href="`/admin/entries?status=pending&curator_id=${row.curator_id}`"
                    class="text-primary underline-offset-2 hover:underline"
                    :aria-label="`${row.pending_entries_count} entries waiting for ${row.curator_name}`"
                    >{{ row.pending_entries_count }}</Link
                >
                <span v-else>0</span>
            </template>
            <template #cell:actions="{ row }">
                <div class="flex items-center justify-end gap-2">
                    <span
                        v-if="row.last_nudged_at"
                        class="text-xs text-muted-foreground"
                        data-test="last-nudged"
                        >Nudged
                        {{ formatKyivDateTime(row.last_nudged_at) }}</span
                    >
                    <button
                        type="button"
                        class="rounded-md border bg-background px-2.5 py-1 text-xs font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                        :aria-label="`Nudge ${row.curator_name}`"
                        :title="
                            recentlyNudged(row)
                                ? `One nudge in ${nudgeCooldownHours} hours`
                                : undefined
                        "
                        :disabled="
                            nudgingCuratorId === row.curator_id ||
                            recentlyNudged(row)
                        "
                        @click="nudge(row)"
                    >
                        {{
                            nudgingCuratorId === row.curator_id
                                ? 'Sending...'
                                : 'Nudge'
                        }}
                    </button>
                </div>
            </template>
        </AdminTable>
    </AdminLayout>
</template>
