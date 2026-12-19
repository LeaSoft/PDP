<script setup lang="ts">
// Select of users: chips (initials + name + ×) and a dropdown with search.
// Several people by default; `single` keeps one (picking another replaces it).
import PersonOption from '@/components/common/PersonOption.vue';
import { initials } from '@/utils/initials';
import { ChevronDown, X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type PickedUser = {
    id: number;
    name?: string;
    email: string;
    /** Professional level title, e.g. "Senior" (from the user search). */
    level?: string | null;
};

const props = defineProps<{
    modelValue: PickedUser[];
    /** Search by name or email; an empty query lists the first users. */
    search: (q: string) => Promise<PickedUser[]>;
    invalid?: boolean;
    disabled?: boolean;
    inputId?: string;
    placeholder?: string;
    single?: boolean;
    /** The current user, listed first as "you" (taken from the search when it returns them). */
    me?: PickedUser | null;
    /** Users not offered at all. */
    excludeIds?: number[];
    /** The PDP owner: listed but not selectable, marked "PDP owner" (mentors list). */
    ownerId?: number | null;
    /** Label for aria and the chip remove button, e.g. "mentor". */
    noun?: string;
}>();
const emit = defineEmits<{
    (e: 'update:modelValue', v: PickedUser[]): void;
}>();

const open = ref(false);
const query = ref('');
const results = ref<PickedUser[]>([]);
const loading = ref(false);
// The last search failed: said so instead of "No people found"
const searchFailed = ref(false);
const rootRef = ref<HTMLElement | null>(null);
const searchRef = ref<HTMLInputElement | null>(null);

let timer: number | null = null;
let seq = 0;
function runSearch() {
    if (timer) clearTimeout(timer);
    // Until the debounced search answers, the list is for the old text: Enter waits
    loading.value = true;
    timer = window.setTimeout(async () => {
        const my = ++seq;
        searchFailed.value = false;
        try {
            const q = query.value.trim();
            const found = await props.search(q);
            const me = props.me;
            // You first: the search's own row (it has your level), else the given one
            const meRow = me ? (found.find((u) => u.id === me.id) ?? me) : null;
            const meMatches =
                meRow &&
                (found.some((u) => u.id === meRow.id) ||
                    !q ||
                    `${meRow.name ?? ''} ${meRow.email} you`
                        .toLowerCase()
                        .includes(q.toLowerCase()));
            const list = [
                ...(meMatches ? [meRow] : []),
                ...found.filter((u) => u.id !== me?.id),
            ].filter((u) => !(props.excludeIds ?? []).includes(u.id));
            if (my === seq) results.value = list;
        } catch {
            if (my === seq) {
                results.value = [];
                searchFailed.value = true;
            }
        } finally {
            if (my === seq) loading.value = false;
        }
    }, 200);
}
watch(query, runSearch);

// The search returns at most this many people (see the users search endpoint)
const SEARCH_LIMIT = 100;

async function toggle() {
    if (props.disabled) return;
    open.value = !open.value;
    if (open.value) {
        query.value = '';
        runSearch();
        await nextTick();
        searchRef.value?.focus();
    }
}

const isPicked = (u: PickedUser) => props.modelValue.some((x) => x.id === u.id);

function pick(u: PickedUser) {
    if (isOwner(u)) return;
    if (props.single) {
        emit('update:modelValue', [u]);
        closeAndFocus();
        return;
    }
    if (isPicked(u)) {
        remove(u);
        return;
    }
    emit('update:modelValue', [...props.modelValue, u]);
    query.value = '';
    searchRef.value?.focus();
}

function remove(u: PickedUser) {
    emit(
        'update:modelValue',
        props.modelValue.filter((x) => x.id !== u.id),
    );
}

function pickFirst() {
    if (loading.value) return;
    const first = results.value.find((u) => !isPicked(u) && !isOwner(u));
    if (first) pick(first);
}

const isMe = (u: PickedUser) => !!props.me && u.id === props.me.id;
const isOwner = (u: PickedUser) =>
    !props.single && props.ownerId != null && u.id === props.ownerId;

function closeAndFocus() {
    open.value = false;
    rootRef.value?.querySelector<HTMLElement>('[role="combobox"]')?.focus();
}

// Esc closes only the dropdown, not the dialog around it
function onEsc(e: KeyboardEvent) {
    if (!open.value) return;
    e.preventDefault();
    e.stopPropagation();
    closeAndFocus();
}

function onDocClick(e: MouseEvent) {
    const el = rootRef.value;
    if (el && e.target instanceof Node && !el.contains(e.target))
        open.value = false;
}
onMounted(() => document.addEventListener('mousedown', onDocClick));
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocClick);
    if (timer) clearTimeout(timer);
});
</script>

<template>
    <div ref="rootRef" class="relative" @keydown.esc="onEsc">
        <div
            class="flex min-h-[42px] w-full cursor-pointer items-center gap-1.5 rounded-md border bg-transparent py-1 pr-2 pl-1.5"
            :class="[
                props.invalid ? 'border-destructive' : '',
                props.disabled ? 'cursor-not-allowed opacity-60' : '',
            ]"
            role="combobox"
            :aria-expanded="open"
            :aria-invalid="props.invalid || undefined"
            tabindex="0"
            :id="props.inputId"
            @click="toggle"
            @keydown.enter.prevent="toggle"
            @keydown.space.prevent="toggle"
        >
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                <span
                    v-for="u in props.modelValue"
                    :key="u.id"
                    class="inline-flex items-center gap-1.5 rounded-full border bg-muted py-0.5 pr-1 pl-0.5 text-sm"
                    :title="u.email"
                >
                    <span
                        class="grid size-6 place-items-center rounded-full bg-background text-[10px] font-semibold"
                        aria-hidden="true"
                        >{{ initials(u) }}</span
                    >
                    {{ u.name || u.email }}
                    <small v-if="isMe(u)" class="text-xs text-muted-foreground"
                        >(you)</small
                    >
                    <button
                        v-if="!props.disabled"
                        type="button"
                        class="grid size-5 place-items-center rounded-full text-muted-foreground hover:bg-background hover:text-foreground"
                        :aria-label="`Remove ${props.noun ?? 'mentor'} ${u.name || u.email}`"
                        @keydown.enter.stop
                        @keydown.space.stop
                        @click.stop="remove(u)"
                    >
                        <X class="size-3.5" />
                    </button>
                </span>
                <span
                    v-if="!props.modelValue.length"
                    class="px-1.5 text-sm text-muted-foreground"
                    >{{ props.placeholder ?? 'Choose mentors' }}</span
                >
            </div>
            <ChevronDown
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
        </div>

        <div
            v-if="open"
            class="absolute top-full left-0 z-50 mt-1 w-full rounded-md border bg-background p-2 shadow-md"
        >
            <input
                ref="searchRef"
                v-model="query"
                type="text"
                placeholder="Search by name or email"
                aria-label="Search users"
                class="w-full rounded border bg-transparent px-2 py-1 text-sm"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
                @keydown.enter.prevent="pickFirst"
            />
            <ul class="mt-1 max-h-64 overflow-auto" role="listbox">
                <li v-for="u in results" :key="u.id" role="presentation">
                    <PersonOption
                        :user="u"
                        :is-me="isMe(u)"
                        :selected="isPicked(u)"
                        :disabled="isOwner(u)"
                        :note="isOwner(u) ? 'PDP owner' : undefined"
                        :hint="
                            isOwner(u) ? 'This person owns the PDP' : undefined
                        "
                        @pick="pick(u)"
                    />
                </li>
                <li
                    v-if="results.length >= SEARCH_LIMIT"
                    role="presentation"
                    class="px-2 py-1 text-xs text-muted-foreground"
                >
                    Showing the first {{ SEARCH_LIMIT }} people. Type a name to
                    find others.
                </li>
                <li
                    v-if="!results.length"
                    role="presentation"
                    class="px-2 py-1 text-xs text-muted-foreground"
                >
                    {{
                        loading
                            ? 'Searching…'
                            : searchFailed
                              ? 'Couldn’t search people. Try again.'
                              : 'No people found'
                    }}
                </li>
            </ul>
        </div>
    </div>
</template>
