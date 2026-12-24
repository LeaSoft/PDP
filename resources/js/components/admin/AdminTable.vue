<script setup lang="ts">
import { computed } from 'vue';

type Column = {
    key: string;
    label: string;
    sortable?: boolean;
    width?: string;
    align?: 'left' | 'center' | 'right';
};

interface Props {
    columns: Column[];
    rows: any[];
    total: number;
    page: number;
    perPage: number;
    sortBy: string;
    sortDir: 'asc' | 'desc';
    loading?: boolean;
    emptyText?: string;
    rowClass?: (row: any) => string | undefined;
    /** The page's default sort field when it is not a column (e.g. created_at) */
    defaultSortBy?: string;
}

const props = withDefaults(defineProps<Props>(), {
    rows: () => [],
    loading: false,
    emptyText: 'No data',
    rowClass: undefined,
    defaultSortBy: undefined,
});

const emit = defineEmits<{
    (e: 'update:page', value: number): void;
    (e: 'update:perPage', value: number): void;
    (e: 'update:sort', value: { by: string; dir: 'asc' | 'desc' }): void;
}>();

const sortableColumns = computed(() => props.columns.filter((c) => c.sortable));

// Fields offered in the phone "Sort by" select: the page default, if it is
// not a column, stays available so it can be picked again.
const defaultSortKey = computed(() => {
    const key = props.defaultSortBy ?? props.sortBy;
    return props.columns.some((c) => c.sortable && c.key === key) ? null : key;
});

// Phone select: a new column starts ascending, like a click on a desktop header
function changeSortBy(e: Event) {
    const by = (e.target as HTMLSelectElement).value;
    emit('update:sort', {
        by,
        dir: by === props.sortBy ? props.sortDir : 'asc',
    });
}

const totalPages = computed(() =>
    Math.max(1, Math.ceil((props.total || 0) / (props.perPage || 1))),
);

function toggleSort(col: Column) {
    if (!col.sortable) return;
    const dir =
        props.sortBy === col.key
            ? props.sortDir === 'asc'
                ? 'desc'
                : 'asc'
            : 'asc';
    emit('update:sort', { by: col.key, dir });
}

function toPage(p: number) {
    const clamped = Math.min(Math.max(1, p), totalPages.value);
    emit('update:page', clamped);
}

function changePerPage(e: Event) {
    const v = Number((e.target as HTMLSelectElement).value);
    emit('update:perPage', v);
}
</script>

<template>
    <div class="overflow-hidden rounded-md border">
        <!-- Desktop / tablet: table -->
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full table-auto text-sm">
                <thead class="bg-muted/40">
                    <tr>
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            :style="{ width: col.width || undefined }"
                            class="px-3 py-2 text-left text-xs font-medium text-muted-foreground select-none"
                        >
                            <button
                                v-if="col.sortable"
                                class="inline-flex items-center gap-1"
                                @click="toggleSort(col)"
                            >
                                <span>{{ col.label }}</span>
                                <span v-if="sortBy === col.key">{{
                                    sortDir === 'asc' ? '▲' : '▼'
                                }}</span>
                            </button>
                            <span v-else>{{ col.label }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="loading">
                        <td
                            :colspan="columns.length"
                            class="px-3 py-6 text-center text-muted-foreground"
                        >
                            Loading…
                        </td>
                    </tr>
                    <tr v-else-if="rows.length === 0">
                        <td
                            :colspan="columns.length"
                            class="px-3 py-6 text-center text-muted-foreground"
                        >
                            {{ emptyText }}
                        </td>
                    </tr>
                    <tr
                        v-else
                        v-for="(row, idx) in rows"
                        :key="idx"
                        :class="rowClass ? rowClass(row) : ''"
                        class="border-t"
                    >
                        <td
                            v-for="col in columns"
                            :key="col.key"
                            class="px-3 py-2 align-top"
                        >
                            <slot :name="`cell:${col.key}`" :row="row">{{
                                (row as any)[col.key]
                            }}</slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Phones: one card per row, each value under its column name -->
        <div class="md:hidden" data-test="admin-cards">
            <div
                v-if="sortableColumns.length"
                class="flex items-center gap-2 border-b px-3 py-2 text-xs"
            >
                <label
                    class="flex flex-1 items-center gap-2 text-muted-foreground"
                >
                    Sort by
                    <select
                        class="min-w-0 flex-1 rounded border bg-background px-2 py-1 text-foreground"
                        :value="sortBy"
                        aria-label="Sort by"
                        @change="changeSortBy"
                    >
                        <!-- The page may sort by a field that is not a column (e.g. created_at) -->
                        <option v-if="defaultSortKey" :value="defaultSortKey">
                            Default
                        </option>
                        <option
                            v-for="col in sortableColumns"
                            :key="col.key"
                            :value="col.key"
                        >
                            {{ col.label }}
                        </option>
                    </select>
                </label>
                <button
                    type="button"
                    class="rounded border px-2 py-1"
                    :aria-label="
                        sortDir === 'asc'
                            ? 'Ascending, switch to descending'
                            : 'Descending, switch to ascending'
                    "
                    @click="
                        emit('update:sort', {
                            by: sortBy,
                            dir: sortDir === 'asc' ? 'desc' : 'asc',
                        })
                    "
                >
                    {{ sortDir === 'asc' ? '▲' : '▼' }}
                </button>
            </div>
            <p
                v-if="loading"
                class="px-3 py-6 text-center text-sm text-muted-foreground"
            >
                Loading…
            </p>
            <p
                v-else-if="rows.length === 0"
                class="px-3 py-6 text-center text-sm text-muted-foreground"
            >
                {{ emptyText }}
            </p>
            <div v-else class="space-y-2 p-2">
                <div
                    v-for="(row, idx) in rows"
                    :key="idx"
                    class="rounded-lg border px-3 py-2 text-sm"
                    :class="rowClass ? rowClass(row) : ''"
                >
                    <!-- A column without a name (e.g. actions) takes the full width -->
                    <div
                        v-for="col in columns"
                        :key="col.key"
                        class="grid gap-2 py-1"
                        :class="
                            col.label
                                ? 'grid-cols-[minmax(84px,38%)_1fr]'
                                : 'grid-cols-1'
                        "
                    >
                        <div
                            v-if="col.label"
                            class="text-[11.5px] font-semibold tracking-[.4px] text-muted-foreground uppercase"
                        >
                            {{ col.label }}
                        </div>
                        <div class="min-w-0 break-words">
                            <slot :name="`cell:${col.key}`" :row="row">{{
                                (row as any)[col.key]
                            }}</slot>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-2 border-t px-3 py-2 text-xs"
        >
            <div class="flex items-center gap-2">
                <span>Rows per page</span>
                <select
                    class="rounded border px-2 py-1"
                    :value="perPage"
                    @change="changePerPage"
                >
                    <option :value="10">10</option>
                    <option :value="20">20</option>
                    <option :value="50">50</option>
                    <option :value="100">100</option>
                </select>
                <span class="text-muted-foreground">Total: {{ total }}</span>
            </div>
            <div class="flex items-center gap-2">
                <button
                    class="rounded border px-2 py-1"
                    :disabled="page <= 1"
                    @click="toPage(page - 1)"
                >
                    Prev
                </button>
                <span class="whitespace-nowrap"
                    >Page {{ page }} / {{ totalPages }}</span
                >
                <button
                    class="rounded border px-2 py-1"
                    :disabled="page >= totalPages"
                    @click="toPage(page + 1)"
                >
                    Next
                </button>
            </div>
        </div>
    </div>
</template>
