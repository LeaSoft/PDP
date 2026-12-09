<script setup lang="ts">
import PersonOption from '@/components/common/PersonOption.vue';
import { Link } from '@inertiajs/vue3';
import { Share2, UserPlus, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

type Curator = {
    id: number;
    name?: string;
    email: string;
    level?: string | null;
};

// Row above the PDP tabs: "Mentors: <chips>", Assign mentor and Share PDP (owner only).
const props = defineProps<{
    curators: Curator[];
    curatorEmail: string;
    userOptions: Curator[];
    /** False while the search for the current query is still running. */
    optionsReady?: boolean;
    readOnly?: boolean;
    /** A draft isn't shared before it is published. */
    hideShare?: boolean;
    /** You: listed first as "(you)" in "Assign mentor", left out of "Share PDP". */
    meId?: number | null;
    /** The PDP owner: marked "PDP owner" in "Assign mentor", not selectable. */
    ownerId?: number | null;
}>();

// What the open picker lists: sharing with yourself makes no sense
const options = computed(() =>
    picker.value === 'share'
        ? props.userOptions.filter((u) => u.id !== props.meId)
        : props.userOptions,
);
// "Create a PDP for them": when the search narrowed Share down to one person, they are
// pre-filled in "PDP for" on the Create page
const createForHref = computed(() => {
    // While a search is still running the list is for an older query
    const only =
        props.optionsReady !== false && options.value.length === 1
            ? options.value[0]
            : null;
    return only?.email
        ? '/pdps/new?for=' + encodeURIComponent(only.email)
        : '/pdps/new';
});
const isMentor = (u: Curator) => props.curators.some((c) => c.id === u.id);
const isOwner = (u: Curator) => props.ownerId != null && u.id === props.ownerId;

const emit = defineEmits<{
    (e: 'assignCurator', u: Curator): void;
    (e: 'shareToUser', u: Curator): void;
    (e: 'removeCurator', c: Curator): void;
    (e: 'update:curatorEmail', val: string): void;
    /** A picker opened: load the people list. */
    (e: 'open'): void;
}>();

// "Assign mentor" / "Share PDP" each open a user search; picking a user runs the action
const picker = ref<'assign' | 'share' | null>(null);
const pickerRef = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

async function openPicker(kind: 'assign' | 'share') {
    if (picker.value === kind) {
        picker.value = null;
        return;
    }
    picker.value = kind;
    emit('update:curatorEmail', '');
    emit('open');
    await nextTick();
    searchInput.value?.focus();
}

// Enter picks the first match, but only from results for what is typed now:
// the search is debounced, so right after typing the list is still the old one.
function pickFirst() {
    if (props.optionsReady === false) return;
    const first = options.value.find(
        (u) => picker.value === 'share' || (!isOwner(u) && !isMentor(u)),
    );
    if (first) pick(first);
}

// "Assign mentor" stays open to add several; a picked mentor is removed on a second click
function pick(u: Curator) {
    if (picker.value === 'assign') {
        if (isOwner(u)) return;
        if (isMentor(u)) emit('removeCurator', u);
        else emit('assignCurator', u);
        return;
    }
    if (picker.value === 'share') emit('shareToUser', u);
    picker.value = null;
}

// Click outside closes the picker
function onDocClick(e: MouseEvent) {
    const el = pickerRef.value;
    const target = e.target as Node | null;
    // The confirm for removing a mentor is not "outside": the picker stays open
    if (target instanceof Element && target.closest('[data-confirm-dialog]'))
        return;
    if (el && target && !el.contains(target)) picker.value = null;
}
onMounted(() => document.addEventListener('click', onDocClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocClick));
</script>

<template>
    <div
        ref="pickerRef"
        id="pdp-share"
        data-tour="pdp-share"
        class="relative flex flex-wrap items-center gap-2"
    >
        <span class="text-[13.5px] text-muted-foreground">Mentors:</span>
        <span
            v-for="c in props.curators"
            :key="c.id"
            class="inline-flex items-center gap-1 rounded-[10px] border bg-muted py-0.5 pr-1 pl-2.5 text-[12.5px] font-medium"
            :title="c.email"
        >
            {{ c.name || c.email }}
            <button
                v-if="!readOnly"
                type="button"
                class="grid size-4.5 place-items-center rounded-full text-muted-foreground hover:bg-background hover:text-foreground"
                :aria-label="`Remove mentor ${c.name || c.email}`"
                title="Remove mentor"
                @click="emit('removeCurator', c)"
            >
                <X class="size-3" />
            </button>
        </span>
        <span
            v-if="!props.curators.length"
            class="text-[13.5px] text-muted-foreground"
            >none</span
        >

        <template v-if="!readOnly">
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[13px] font-medium hover:bg-muted"
                :aria-expanded="picker === 'assign'"
                @click="openPicker('assign')"
            >
                <UserPlus class="size-3.5" />
                Assign mentor
            </button>
            <button
                v-if="!hideShare"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[13px] font-medium hover:bg-muted"
                title="Share a copy of this PDP with another user"
                :aria-expanded="picker === 'share'"
                @click="openPicker('share')"
            >
                <Share2 class="size-3.5" />
                Share PDP
            </button>
        </template>

        <div
            v-if="picker"
            class="absolute top-full left-0 z-50 mt-1 w-full rounded-md border bg-background p-2 shadow-md sm:w-[26rem]"
        >
            <div class="mb-1 text-xs text-muted-foreground">
                {{
                    picker === 'assign'
                        ? 'Choose mentors for this PDP. You can add several.'
                        : 'Choose who gets a copy of this PDP'
                }}
            </div>
            <p
                v-if="picker === 'share'"
                class="mb-2 text-xs text-muted-foreground"
            >
                The copy becomes theirs: you won’t see it or their progress.
                Want to stay a mentor?
                <Link
                    :href="createForHref"
                    class="font-medium text-primary underline-offset-2 hover:underline"
                    >Create a PDP for them</Link
                >.
            </p>
            <input
                ref="searchInput"
                :value="curatorEmail"
                type="text"
                placeholder="Search by name or email"
                aria-label="Search users"
                class="w-full rounded border px-2 py-1 text-sm"
                autocomplete="off"
                autocapitalize="none"
                autocorrect="off"
                spellcheck="false"
                @input="
                    emit(
                        'update:curatorEmail',
                        ($event.target as HTMLInputElement).value,
                    )
                "
                @keydown.esc.prevent="picker = null"
                @keydown.enter.prevent="pickFirst"
            />
            <ul class="mt-1 max-h-64 overflow-auto" role="listbox">
                <li v-for="u in options" :key="u.id" role="presentation">
                    <PersonOption
                        :user="u"
                        :is-me="u.id === props.meId"
                        :selected="picker === 'assign' && isMentor(u)"
                        :disabled="picker === 'assign' && isOwner(u)"
                        :note="
                            picker === 'assign' && isOwner(u)
                                ? 'PDP owner'
                                : undefined
                        "
                        @pick="pick(u)"
                    />
                </li>
                <li
                    v-if="props.userOptions.length >= 100"
                    role="presentation"
                    class="px-2 py-1 text-xs text-muted-foreground"
                >
                    Showing the first 100 people. Type a name to find others.
                </li>
                <li
                    v-if="!options.length"
                    role="presentation"
                    class="px-2 py-1 text-xs text-muted-foreground"
                >
                    {{ optionsReady === false ? 'Searching…' : 'No matches' }}
                </li>
            </ul>
        </div>
    </div>
</template>
