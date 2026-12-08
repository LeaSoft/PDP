<script setup lang="ts">
import { Share2, UserPlus, X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

type Curator = { id: number; name?: string; email: string };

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
}>();

const emit = defineEmits<{
    (e: 'assignCurator', u: Curator): void;
    (e: 'shareToUser', u: Curator): void;
    (e: 'removeCurator', c: Curator): void;
    (e: 'update:curatorEmail', val: string): void;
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
    await nextTick();
    searchInput.value?.focus();
}

// Enter picks the first match, but only from results for what is typed now:
// the search is debounced, so right after typing the list is still the old one.
function pickFirst() {
    if (props.optionsReady === false) return;
    const first = props.userOptions[0];
    if (first) pick(first);
}

function pick(u: Curator) {
    if (picker.value === 'assign') emit('assignCurator', u);
    if (picker.value === 'share') emit('shareToUser', u);
    picker.value = null;
}

// Click outside closes the picker
function onDocClick(e: MouseEvent) {
    const el = pickerRef.value;
    const target = e.target as Node | null;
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
            class="absolute top-full left-0 z-50 mt-1 w-full rounded-md border bg-background p-2 shadow sm:w-[22rem]"
        >
            <div class="mb-1 text-xs text-muted-foreground">
                {{
                    picker === 'assign'
                        ? 'Choose a mentor for this PDP'
                        : 'Choose who gets a copy of this PDP'
                }}
            </div>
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
            <ul class="mt-1 max-h-56 overflow-auto">
                <li v-for="u in userOptions" :key="u.id">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded px-2 py-1 text-left text-sm hover:bg-muted"
                        @click="pick(u)"
                    >
                        <span class="font-medium">{{ u.name || u.email }}</span>
                        <span
                            v-if="u.name"
                            class="ml-2 text-xs text-muted-foreground"
                            >{{ u.email }}</span
                        >
                    </button>
                </li>
                <li
                    v-if="!userOptions.length"
                    class="px-2 py-1 text-xs text-muted-foreground"
                >
                    {{ optionsReady === false ? 'Searching…' : 'No matches' }}
                </li>
            </ul>
        </div>
    </div>
</template>
