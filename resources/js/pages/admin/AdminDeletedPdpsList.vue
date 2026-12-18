<script setup lang="ts">
// Admin panel → Deleted: PDPs removed with "Delete PDP", with who, when and why.
// Restore brings one back for its owner and mentors as it was.
import AdminTable from '@/components/admin/AdminTable.vue';
import { confirmDialog } from '@/composables/useConfirm';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { formatKyivDate, formatKyivDateTime } from '@/utils/date';
import { Head } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

type Person = { id: number; name: string | null; email: string } | null;
type Row = {
    id: number;
    title: string;
    status: string;
    owner: Person;
    mentors: NonNullable<Person>[];
    deleted_at: string | null;
    deleted_by: Person;
    reason: string | null;
    comment: string | null;
    skills_count: number;
};

const loading = ref(false);
const rows = ref<Row[]>([]);
const total = ref(0);
const pageNum = ref(1);
const perPage = ref(20);
const restoringId = ref<number | null>(null);

const columns = [
    { key: 'title', label: 'PDP' },
    { key: 'owner', label: 'PDP for' },
    { key: 'mentors', label: 'Mentors' },
    { key: 'deleted_by', label: 'Deleted by' },
    { key: 'deleted_at', label: 'Date' },
    { key: 'reason', label: 'Reason' },
    { key: 'comment', label: 'Comment' },
    { key: 'actions', label: '', width: '100px' },
];

const who = (p: Person) => (p ? p.name || p.email : 'Deleted user');
const mentorList = (r: Row) =>
    r.mentors.length ? r.mentors.map(who).join(', ') : '—';

// Only the latest answer is shown
let seq = 0;
async function load() {
    const mine = ++seq;
    loading.value = true;
    try {
        const res = await fetchJson(
            `/admin/deleted-pdps.json?page=${pageNum.value}&per_page=${perPage.value}`,
        );
        if (mine !== seq) return;
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
    } catch (e) {
        if (mine === seq)
            notifyError(jsonErrorMessage(e, 'Couldn’t load deleted PDPs'));
    } finally {
        if (mine === seq) loading.value = false;
    }
}
watch([pageNum, perPage], load);
onMounted(load);

async function restore(r: Row) {
    if (restoringId.value) return;
    // Asked first: a restore clears who deleted it and why
    const ok = await confirmDialog(
        `“${r.title}” comes back for ${who(r.owner)} and the mentors, with its skills and progress entries.`,
        { title: 'Restore PDP?', confirmLabel: 'Restore' },
    );
    if (!ok) return;
    restoringId.value = r.id;
    let restored = false;
    try {
        await fetchJson(`/admin/deleted-pdps/${r.id}/restore.json`, {
            method: 'POST',
        });
        restored = true;
        notifySuccess(`“${r.title}” restored`);
    } catch (e) {
        notifyError(jsonErrorMessage(e, 'Couldn’t restore the PDP'));
    } finally {
        restoringId.value = null;
    }
    // The last row of a page restored: step back a page
    if (restored && rows.value.length === 1 && pageNum.value > 1)
        pageNum.value--;
    else await load();
}
</script>

<template>
    <Head title="Admin · Deleted" />
    <AdminLayout>
        <p class="mb-4 text-xs text-muted-foreground">
            PDPs deleted by their owners. Progress entries are kept, so a PDP
            can be restored.
        </p>

        <AdminTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="pageNum"
            :per-page="perPage"
            sort-by="deleted_at"
            sort-dir="desc"
            :loading="loading"
            empty-text="No deleted PDPs."
            @update:page="pageNum = $event"
            @update:perPage="
                perPage = $event;
                pageNum = 1;
            "
        >
            <template #cell:title="{ row }">
                <div class="min-w-0">
                    <div class="break-words">{{ row.title }}</div>
                    <div class="text-[11px] text-muted-foreground">
                        {{ row.skills_count }}
                        {{ row.skills_count === 1 ? 'skill' : 'skills' }}
                    </div>
                </div>
            </template>
            <template #cell:owner="{ row }">
                <span class="break-all">{{ who(row.owner) }}</span>
            </template>
            <template #cell:mentors="{ row }">
                <span class="break-all">{{ mentorList(row) }}</span>
            </template>
            <template #cell:deleted_by="{ row }">
                <span class="break-all">{{ who(row.deleted_by) }}</span>
            </template>
            <template #cell:deleted_at="{ row }">
                <span
                    class="whitespace-nowrap tabular-nums"
                    :title="
                        row.deleted_at ? formatKyivDateTime(row.deleted_at) : ''
                    "
                    >{{
                        row.deleted_at ? formatKyivDate(row.deleted_at) : '—'
                    }}</span
                >
            </template>
            <template #cell:reason="{ row }">
                <div data-test="deleted-reason">
                    <span
                        v-if="row.reason"
                        class="inline-block rounded bg-red-100 px-1.5 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-900/30 dark:text-red-300"
                        >{{ row.reason }}</span
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </div>
            </template>
            <template #cell:comment="{ row }">
                <div data-test="deleted-comment">
                    <p
                        v-if="row.comment"
                        class="max-w-xs break-words whitespace-pre-line"
                    >
                        {{ row.comment }}
                    </p>
                    <span v-else class="text-muted-foreground">—</span>
                </div>
            </template>
            <template #cell:actions="{ row }">
                <div class="text-right">
                    <button
                        type="button"
                        class="rounded-md border bg-background px-2.5 py-1 text-xs font-medium hover:bg-muted disabled:opacity-60"
                        :disabled="restoringId !== null"
                        :aria-label="`Restore ${row.title}`"
                        :data-test="`restore-${row.id}`"
                        @click="restore(row)"
                    >
                        {{ restoringId === row.id ? 'Restoring…' : 'Restore' }}
                    </button>
                </div>
            </template>
        </AdminTable>
    </AdminLayout>
</template>
