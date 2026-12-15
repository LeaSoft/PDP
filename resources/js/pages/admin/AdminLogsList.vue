<script setup lang="ts">
// Who did what: approvals, returns, deletions… A super admin acting through
// "Login as" is shown on the row, so it is never taken for the person themself.
import AdminTable from '@/components/admin/AdminTable.vue';
import { notifyError } from '@/composables/useNotify';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { formatKyivDateTime } from '@/utils/date';
import { Head, router } from '@inertiajs/vue3';
import { ShieldAlert } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';

type Row = {
    id: number;
    created_at: string;
    user_email: string | null;
    impersonator_email: string | null;
    action: string;
    description: string;
    details: string | null;
};

const params = new URLSearchParams(location.search);
const loading = ref(false);
const rows = ref<Row[]>([]);
const actions = ref<string[]>([]);
const total = ref(0);
const keepMonths = ref(2);
const pageNum = ref(Number(params.get('page') || 1));
const perPage = ref(Number(params.get('per_page') || 50));
const email = ref(params.get('email') || '');
const action = ref(params.get('action') || '');
const loginAsOnly = ref(params.get('login_as') === '1');

const columns = [
    { key: 'created_at', label: 'When', width: '140px' },
    { key: 'who', label: 'Who' },
    { key: 'description', label: 'Action' },
    { key: 'details', label: 'Details' },
];

function toQuery() {
    const p = new URLSearchParams();
    if (email.value.trim()) p.set('email', email.value.trim());
    if (action.value) p.set('action', action.value);
    if (loginAsOnly.value) p.set('login_as', '1');
    p.set('page', String(pageNum.value));
    p.set('per_page', String(perPage.value));
    return p;
}

// Only the latest answer is shown (filters change while one is loading)
let seq = 0;
async function load() {
    const mine = ++seq;
    loading.value = true;
    try {
        const res = await fetchJson(`/admin/logs.json?${toQuery()}`);
        if (mine !== seq) return;
        rows.value = Array.isArray(res?.data) ? res.data : [];
        actions.value = Array.isArray(res?.actions) ? res.actions : [];
        total.value = Number(res?.meta?.total || 0);
        keepMonths.value = Number(res?.meta?.keep_months || 2);
    } catch (e) {
        if (mine === seq)
            notifyError(jsonErrorMessage(e, 'Couldn’t load the log'));
    } finally {
        if (mine === seq) loading.value = false;
    }
}

function syncUrl() {
    router.visit(`/admin/logs?${toQuery()}`, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: [],
    });
}
function applyFilters() {
    pageNum.value = 1;
    syncUrl();
    load();
}

let typing: ReturnType<typeof setTimeout> | undefined;
watch(email, () => {
    clearTimeout(typing);
    typing = setTimeout(applyFilters, 350);
});
watch([pageNum, perPage], () => {
    syncUrl();
    load();
});
onMounted(load);

function rowClass(r: Row) {
    return r.impersonator_email ? 'bg-amber-50 dark:bg-amber-950/30' : '';
}
</script>

<template>
    <Head title="Admin · Logs" />
    <AdminLayout>
        <div
            class="mb-4 flex flex-wrap items-end justify-between gap-3 text-xs"
        >
            <p class="max-w-xl text-muted-foreground">
                Who did what in the app. Rows done by an admin through “Log in
                as” are highlighted. Entries older than {{ keepMonths }} months
                are removed automatically.
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Email
                    <input
                        v-model="email"
                        type="search"
                        placeholder="name@leasoft.org"
                        class="w-52 rounded border border-border/80 bg-background px-2 py-1 text-foreground"
                        data-test="logs-email"
                    />
                </label>
                <label class="flex flex-col gap-1 text-muted-foreground"
                    >Action
                    <select
                        v-model="action"
                        class="rounded border border-border/80 bg-background px-2 py-1 text-foreground"
                        @change="applyFilters"
                    >
                        <option value="">Any</option>
                        <option v-for="a in actions" :key="a" :value="a">
                            {{ a }}
                        </option>
                    </select>
                </label>
                <label
                    class="flex items-center gap-1.5 self-center pt-4 text-foreground"
                >
                    <input
                        v-model="loginAsOnly"
                        type="checkbox"
                        data-test="logs-login-as"
                        @change="applyFilters"
                    />
                    Only “Log in as”
                </label>
            </div>
        </div>

        <AdminTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="pageNum"
            :per-page="perPage"
            sort-by="created_at"
            sort-dir="desc"
            :loading="loading"
            :row-class="rowClass"
            empty-text="Nothing logged yet"
            @update:page="pageNum = $event"
            @update:perPage="
                perPage = $event;
                pageNum = 1;
            "
        >
            <template #cell:created_at="{ row }">
                <span class="whitespace-nowrap tabular-nums">{{
                    formatKyivDateTime(row.created_at)
                }}</span>
            </template>
            <template #cell:who="{ row }">
                <div class="min-w-0">
                    <div class="break-all">
                        {{ row.user_email || 'Deleted user' }}
                    </div>
                    <div
                        v-if="row.impersonator_email"
                        class="mt-1 inline-flex items-center gap-1 rounded bg-amber-200/70 px-1.5 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-900/50 dark:text-amber-100"
                        :title="`Done by ${row.impersonator_email} while logged in as ${row.user_email}`"
                        data-test="log-impersonated"
                    >
                        <ShieldAlert class="size-3" aria-hidden="true" />
                        by admin {{ row.impersonator_email }}
                    </div>
                </div>
            </template>
            <template #cell:description="{ row }">
                <span class="font-medium">{{ row.description }}</span>
            </template>
            <template #cell:details="{ row }">
                <span class="text-muted-foreground">{{
                    row.details || '—'
                }}</span>
            </template>
        </AdminTable>
    </AdminLayout>
</template>
