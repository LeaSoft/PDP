<script setup lang="ts">
import PersonOption from '@/components/common/PersonOption.vue';
import { Link } from '@inertiajs/vue3';
import { Pencil, Share2 } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

type Curator = {
    id: number;
    name?: string;
    email: string;
    level?: string | null;
};

// Row above the PDP tabs: "Mentors: <chips>" (read-only: they are changed in Edit PDP)
// and Share PDP (owner only).
const props = defineProps<{
    curators: Curator[];
    curatorEmail: string;
    userOptions: Curator[];
    /** False while the search for the current query is still running. */
    optionsReady?: boolean;
    readOnly?: boolean;
    /** A draft isn't shared before it is published. */
    hideShare?: boolean;
    /** You: left out of "Share PDP". */
    meId?: number | null;
}>();

// What the open picker lists: sharing with yourself makes no sense
const options = computed(() =>
    props.userOptions.filter((u) => u.id !== props.meId),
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

const emit = defineEmits<{
    (e: 'shareToUser', u: Curator): void;
    /** "Change": mentors are added and removed in Edit PDP */
    (e: 'editMentors'): void;
    (e: 'update:curatorEmail', val: string): void;
    /** A picker opened: load the people list. */
    (e: 'open'): void;
}>();

// "Share PDP" opens a user search; picking a user shares the copy
const picker = ref<'share' | null>(null);
const pickerRef = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

async function openPicker(kind: 'share') {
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
    const first = options.value[0];
    if (first) pick(first);
}

function pick(u: Curator) {
    emit('shareToUser', u);
    picker.value = null;
}

// Click outside closes the picker
function onDocClick(e: MouseEvent) {
    const el = pickerRef.value;
    const target = e.target as Node | null;
    // A confirm opened from the picker is not "outside": the picker stays open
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
            class="inline-flex items-center gap-1 rounded-[10px] border bg-muted px-2.5 py-0.5 text-[12.5px] font-medium"
            :title="c.email"
            data-test="mentor-chip"
        >
            {{ c.name || c.email }}
        </span>
        <span
            v-if="!props.curators.length"
            class="text-[13.5px] text-muted-foreground"
            >none</span
        >

        <template v-if="!readOnly">
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[12.5px] font-medium text-primary hover:bg-muted"
                title="Mentors are added and removed in Edit PDP"
                data-test="edit-mentors"
                @click="emit('editMentors')"
            >
                <Pencil class="size-3" aria-hidden="true" />
                Change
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
            <div class="mb-1 text-sm font-semibold" data-test="share-pdp-title">
                Share a copy of this PDP with
            </div>
            <p class="mb-2 text-xs text-muted-foreground">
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
                aria-label="Search people to share this PDP with"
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
                    {{
                        optionsReady === false
                            ? 'Searching…'
                            : 'No people found'
                    }}
                </li>
            </ul>
        </div>
    </div>
</template>
