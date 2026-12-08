<script setup lang="ts">
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AppLayout from '@/layouts/AppLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

type Row = {
    user_id: number;
    name: string;
    email: string;
    pro_level_key: string | null;
    current_level_key: string | null;
};

type ProLevel = {
    key: string;
    title: string;
};

const loading = ref(false);
const rows = ref<Row[]>([]);
const levels = ref<ProLevel[]>([]);
const total = ref(0);
const pageNum = ref(1);
const perPage = ref(20);
const search = ref('');
const changingLevelFor = ref<Set<number>>(new Set());

const currentUserId = computed<number | null>(() => {
    const auth = usePage().props.auth as { user?: { id?: number } | null };
    return auth?.user?.id ?? null;
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil((total.value || 0) / (perPage.value || 1))),
);

const levelTitles = computed<Record<string, string>>(() => {
    const map: Record<string, string> = {};
    for (const lvl of levels.value) map[lvl.key] = lvl.title;
    return map;
});

function levelLabel(key: string | null): string {
    if (!key) return '—';
    return levelTitles.value[key] || key;
}

async function loadLevels() {
    try {
        const res = await fetchJson('/profile/pro-level.json');
        const list = Array.isArray(res?.levels) ? res.levels : [];
        levels.value = list.map((it: any) => ({
            key: String(it?.key),
            title: String(it?.title),
        }));
    } catch {
        levels.value = [];
        notifyError('Could not load levels');
    }
}

let loadSeq = 0;

async function load() {
    const seq = ++loadSeq;
    loading.value = true;
    try {
        const p = new URLSearchParams();
        p.set('q', search.value.trim());
        p.set('page', String(pageNum.value));
        p.set('per_page', String(perPage.value));
        const res = await fetchJson(`/users/levels.json?${p.toString()}`);
        if (seq !== loadSeq) return;
        rows.value = Array.isArray(res?.data) ? res.data : [];
        total.value = Number(res?.meta?.total || 0);
    } catch (e: any) {
        if (seq !== loadSeq) return;
        rows.value = [];
        total.value = 0;
        notifyError(jsonErrorMessage(e, 'Could not load users'));
    } finally {
        if (seq === loadSeq) loading.value = false;
    }
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(search, () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        if (pageNum.value === 1) load();
        else pageNum.value = 1;
    }, 300);
});

watch([pageNum, perPage], load);

function onPerPageChange(e: Event) {
    perPage.value = Number((e.target as HTMLSelectElement).value);
    pageNum.value = 1;
}

async function setStartLevel(row: Row, e: Event) {
    const select = e.target as HTMLSelectElement;
    const levelKey = select.value;
    const previous = row.pro_level_key ?? '';
    const userId = row.user_id;
    if (!levelKey || levelKey === previous) return;
    changingLevelFor.value = new Set(changingLevelFor.value).add(userId);
    try {
        const res = await fetchJson(`/users/${userId}/pro-level.json`, {
            method: 'PUT',
            body: JSON.stringify({ level_key: levelKey }),
        });
        const current = rows.value.find((r) => r.user_id === userId);
        if (current) {
            current.pro_level_key = levelKey;
            current.current_level_key =
                typeof res?.key === 'string'
                    ? res.key
                    : current.current_level_key;
        }
        notifySuccess(`${row.name}: starting level ${levelLabel(levelKey)}`);
        if (userId === currentUserId.value) {
            router.reload({ only: ['auth'] });
            window.dispatchEvent(new CustomEvent('pro-level:updated'));
        }
    } catch (err) {
        const current = rows.value.find((r) => r.user_id === userId);
        const el = select.isConnected ? select : null;
        if (el) el.value = current?.pro_level_key ?? '';
        notifyError(jsonErrorMessage(err, 'Could not update the level'));
    } finally {
        const next = new Set(changingLevelFor.value);
        next.delete(userId);
        changingLevelFor.value = next;
    }
}

onMounted(() => {
    loadLevels();
    load();
});

onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
    <Head title="User Levels" />
    <AppLayout title="User Levels">
        <div class="p-4 md:p-6">
            <div class="mb-4 flex flex-wrap items-center justify-end gap-2">
                <input
                    v-model="search"
                    type="search"
                    class="w-full rounded border border-border/80 bg-background px-2 py-1 text-sm sm:w-64"
                    placeholder="Search by name or email"
                    aria-label="Search by name or email"
                />
            </div>

            <div class="overflow-hidden rounded-md border">
                <div class="overflow-x-auto">
                    <!-- Phones: rows become cards (table-cards in app.css) -->
                    <table class="table-cards w-full table-auto text-sm">
                        <thead class="bg-muted/40">
                            <tr>
                                <th
                                    class="px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                                >
                                    Name
                                </th>
                                <th
                                    class="px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                                >
                                    Email
                                </th>
                                <th
                                    class="px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                                >
                                    Start level
                                </th>
                                <th
                                    class="px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                                >
                                    Current level
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="loading">
                                <td
                                    colspan="4"
                                    class="px-3 py-6 text-center text-muted-foreground"
                                >
                                    Loading…
                                </td>
                            </tr>
                            <tr v-else-if="rows.length === 0">
                                <td
                                    colspan="4"
                                    class="px-3 py-6 text-center text-muted-foreground"
                                >
                                    No users found.
                                </td>
                            </tr>
                            <tr
                                v-for="row in rows"
                                v-else
                                :key="row.user_id"
                                class="border-t"
                            >
                                <td
                                    class="px-3 py-2 align-top"
                                    data-label="Name"
                                >
                                    {{ row.name }}
                                </td>
                                <td
                                    class="px-3 py-2 align-top"
                                    data-label="Email"
                                >
                                    {{ row.email }}
                                </td>
                                <td
                                    class="px-3 py-2 align-top"
                                    data-label="Start level"
                                >
                                    <select
                                        class="w-full rounded border border-border/80 bg-background px-2 py-1 text-xs text-foreground"
                                        :aria-label="`Starting level of ${row.name}`"
                                        :value="row.pro_level_key ?? ''"
                                        :disabled="
                                            changingLevelFor.has(row.user_id) ||
                                            levels.length === 0
                                        "
                                        @change="setStartLevel(row, $event)"
                                    >
                                        <option
                                            v-if="!row.pro_level_key"
                                            value=""
                                            disabled
                                        >
                                            Not set
                                        </option>
                                        <option
                                            v-for="lvl in levels"
                                            :key="lvl.key"
                                            :value="lvl.key"
                                        >
                                            {{ lvl.title }}
                                        </option>
                                    </select>
                                </td>
                                <td
                                    class="px-3 py-2 align-top"
                                    data-label="Current level"
                                >
                                    {{ levelLabel(row.current_level_key) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t px-3 py-2 text-xs"
                >
                    <div class="flex items-center gap-2">
                        <span>Rows per page</span>
                        <select
                            class="rounded border px-2 py-1"
                            :value="perPage"
                            @change="onPerPageChange"
                        >
                            <option :value="10">10</option>
                            <option :value="20">20</option>
                            <option :value="50">50</option>
                        </select>
                        <span class="text-muted-foreground"
                            >Total: {{ total }}</span
                        >
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            class="rounded border px-2 py-1"
                            :disabled="pageNum <= 1"
                            @click="pageNum = Math.max(1, pageNum - 1)"
                        >
                            Prev
                        </button>
                        <span class="whitespace-nowrap"
                            >Page {{ pageNum }} / {{ totalPages }}</span
                        >
                        <button
                            class="rounded border px-2 py-1"
                            :disabled="pageNum >= totalPages"
                            @click="pageNum = Math.min(totalPages, pageNum + 1)"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
