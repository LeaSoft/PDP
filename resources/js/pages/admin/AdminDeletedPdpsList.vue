<script setup lang="ts">
// Admin panel → Deleted: PDPs removed with "Delete PDP", with who, when and why.
// Restore brings one back for its owner and mentors as it was.
import AdminTable from '@/components/admin/AdminTable.vue';
import { confirmDialog } from '@/composables/useConfirm';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { formatKyivDateTime } from '@/utils/date';
import { Head } from '@inertiajs/vue3';
import { RotateCcw } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';

type Person = { id: number; name: string | null; email: string } | null;
type Row = {
    id: number;
    title: string;
    status: string;
    owner: Person;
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
const perPage = ref(25);
const restoringId = ref<number | null>(null);

const columns = [
    { key: 'deleted_at', label: 'Deleted', width: '150px' },
    { key: 'title', label: 'PDP' },
    { key: 'deleted_by', label: 'By' },
    { key: 'reason', label: 'Reason' },
    { key: 'actions', label: '', width: '110px' },
];

const who = (p: Person) => (p ? p.name || p.email : 'Deleted user');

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
        notifySuccess('PDP restored');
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
        <p class="mb-4 max-w-xl text-xs text-muted-foreground">
            PDPs deleted by their owners, with the reason. A deleted PDP is
            hidden for its owner and mentors; Restore brings it back as it was.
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
            empty-text="No deleted PDPs"
            @update:page="pageNum = $event"
            @update:perPage="
                perPage = $event;
                pageNum = 1;
            "
        >
            <template #cell:deleted_at="{ row }">
                <span class="whitespace-nowrap tabular-nums">{{
                    row.deleted_at ? formatKyivDateTime(row.deleted_at) : '—'
                }}</span>
            </template>
            <template #cell:title="{ row }">
                <div class="min-w-0">
                    <div class="font-medium break-words">{{ row.title }}</div>
                    <div class="text-[11px] text-muted-foreground">
                        PDP for {{ who(row.owner) }} · {{ row.skills_count }}
                        skills
                    </div>
                </div>
            </template>
            <template #cell:deleted_by="{ row }">
                <span class="break-all">{{ who(row.deleted_by) }}</span>
            </template>
            <template #cell:reason="{ row }">
                <div class="min-w-0" data-test="deleted-reason">
                    <div class="font-medium">{{ row.reason || '—' }}</div>
                    <p
                        v-if="row.comment"
                        class="mt-0.5 break-words whitespace-pre-line text-muted-foreground"
                    >
                        “{{ row.comment }}”
                    </p>
                </div>
            </template>
            <template #cell:actions="{ row }">
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs font-medium hover:bg-muted disabled:opacity-60"
                    :disabled="restoringId !== null"
                    :data-test="`restore-${row.id}`"
                    @click="restore(row)"
                >
                    <RotateCcw class="size-3.5" aria-hidden="true" />
                    {{ restoringId === row.id ? 'Restoring…' : 'Restore' }}
                </button>
            </template>
        </AdminTable>
    </AdminLayout>
</template>
