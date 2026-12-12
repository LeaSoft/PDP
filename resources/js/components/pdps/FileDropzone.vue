<script setup lang="ts">
// "Drop images or files here, browse, or paste a screenshot": files picked for a
// new entry, uploaded after the entry is added. Paste works while it is shown.
import {
    FILE_ACCEPT,
    fileExt,
    fileProblem,
    FILES_PER_ENTRY,
    formatSize,
    namePasted,
} from '@/utils/progressFiles';
import { ImageIcon, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const files = defineModel<File[]>({ required: true });
const props = defineProps<{
    disabled?: boolean;
    /** How many can be picked (an entry that has files already has less room) */
    limit?: number;
}>();
const emit = defineEmits<{ (e: 'problem', text: string): void }>();

const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
// dragenter/dragleave also fire on the children: count them, not toggle
let dragDepth = 0;

// Previews of picked images (object URLs, freed once the file leaves the list)
const PREVIEWABLE = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
const previews = ref(new Map<File, string>());
// Images the browser couldn't show (HEIC named .jpg, a damaged file): a chip instead
const broken = new WeakSet<File>();
function onPreviewError(f: File) {
    broken.add(f);
    const url = previews.value.get(f);
    if (url) URL.revokeObjectURL(url);
    previews.value.delete(f);
}
watch(
    files,
    (list) => {
        const map = previews.value;
        for (const [f, url] of map)
            if (!list.includes(f)) {
                URL.revokeObjectURL(url);
                map.delete(f);
            }
        for (const f of list)
            if (
                !map.has(f) &&
                !broken.has(f) &&
                f.type.startsWith('image/') &&
                PREVIEWABLE.includes(fileExt(f.name))
            )
                map.set(f, URL.createObjectURL(f));
    },
    { deep: true, immediate: true },
);
onBeforeUnmount(() => {
    for (const url of previews.value.values()) URL.revokeObjectURL(url);
    previews.value.clear();
});

// Stable keys: the same name can be picked twice
const keys = new WeakMap<File, number>();
let nextKey = 0;
function keyOf(f: File): number {
    if (!keys.has(f)) keys.set(f, ++nextKey);
    return keys.get(f)!;
}

function add(list: Iterable<File>) {
    if (props.disabled) return;
    const problems: string[] = [];
    const next = [...files.value];
    for (const f of list) {
        const problem = fileProblem(f);
        if (problem) problems.push(problem);
        else if (next.includes(f)) continue;
        else if (next.length >= (props.limit ?? FILES_PER_ENTRY))
            problems.push(
                props.limit !== undefined && props.limit < FILES_PER_ENTRY
                    ? `An entry can have up to ${FILES_PER_ENTRY} files: ${props.limit ? `${props.limit} more can be added` : 'remove one to add another'}`
                    : `An entry can have up to ${FILES_PER_ENTRY} files`,
            );
        else next.push(f);
    }
    if (next.length !== files.value.length) files.value = next;
    if (problems.length) emit('problem', [...new Set(problems)].join('. '));
}

function onPick(e: Event) {
    const el = e.target as HTMLInputElement;
    add(Array.from(el.files ?? []));
    el.value = '';
}
function onDragEnter() {
    if (props.disabled) return;
    dragDepth++;
    dragging.value = true;
}
function onDragOver(e: DragEvent) {
    // While uploading the zone doesn't take files: the cursor says so
    if (props.disabled) return;
    e.preventDefault();
}
function onDragLeave() {
    if (props.disabled) return;
    dragDepth = Math.max(0, dragDepth - 1);
    if (!dragDepth) dragging.value = false;
}
function onDrop(e: DragEvent) {
    dragDepth = 0;
    dragging.value = false;
    if (props.disabled) return;
    add(Array.from(e.dataTransfer?.files ?? []));
}
// A screenshot pasted anywhere in the window. Text pasted into a field stays text,
// even when the clipboard also has a picture of it (cells copied from Excel or Word)
function onPaste(e: ClipboardEvent) {
    if (props.disabled) return;
    const data = e.clipboardData;
    const pasted = Array.from(data?.files ?? []);
    if (!pasted.length) return;
    const target = e.target as HTMLElement | null;
    const intoField = !!target?.closest(
        'input, textarea, [contenteditable=""], [contenteditable="true"]',
    );
    if (intoField && data?.types.includes('text/plain')) return;
    e.preventDefault();
    add(pasted.map(namePasted));
}
watch(
    () => props.disabled,
    () => {
        dragDepth = 0;
        dragging.value = false;
    },
);
onMounted(() => document.addEventListener('paste', onPaste));
onBeforeUnmount(() => document.removeEventListener('paste', onPaste));

function remove(i: number) {
    files.value = files.value.filter((_, j) => j !== i);
}
</script>

<template>
    <div>
        <div
            class="rounded-lg border border-dashed px-4 py-4 text-center transition-colors"
            :class="dragging ? 'border-primary bg-primary/5' : ''"
            data-test="file-dropzone"
            @dragenter.prevent="onDragEnter"
            @dragover="onDragOver"
            @dragleave.prevent="onDragLeave"
            @drop.prevent="onDrop"
        >
            <p class="text-sm font-medium">
                <ImageIcon
                    class="mr-1 inline size-4 align-[-3px]"
                    aria-hidden="true"
                />
                Drop images or files here,
                <button
                    type="button"
                    class="font-semibold underline underline-offset-2 hover:text-primary"
                    :disabled="disabled"
                    @click="input?.click()"
                >
                    browse</button
                >, or paste a screenshot (Ctrl/⌘ + V)
            </p>
            <p class="mt-0.5 text-xs text-muted-foreground">
                PNG, JPG, PDF, DOCX, XLSX, MP4 · up to 10 MB each
            </p>
            <input
                ref="input"
                type="file"
                multiple
                class="hidden"
                :accept="FILE_ACCEPT"
                @change="onPick"
            />
        </div>
        <!-- Picked files: an image as a preview tile, any other file as a chip -->
        <ul
            v-if="files.length"
            class="mt-2 flex flex-wrap items-start gap-2"
            data-test="queued-files"
        >
            <li
                v-for="(f, i) in files"
                :key="keyOf(f)"
                :class="
                    previews.get(f)
                        ? 'relative h-[68px] w-24 shrink-0 rounded-lg border bg-muted'
                        : 'flex max-w-full items-center gap-2 rounded-lg border bg-background py-1.5 pr-1.5 pl-1.5'
                "
            >
                <template v-if="previews.get(f)">
                    <img
                        :src="previews.get(f)"
                        alt=""
                        class="size-full rounded-[7px] object-cover"
                        @error="onPreviewError(f)"
                    />
                    <span
                        class="absolute inset-x-0 bottom-0 flex gap-1 rounded-b-[7px] bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white"
                        :title="`${f.name} · ${formatSize(f.size)}`"
                        ><span class="min-w-0 truncate">{{ f.name }}</span
                        ><span class="shrink-0 opacity-80">{{
                            formatSize(f.size)
                        }}</span></span
                    >
                    <button
                        type="button"
                        class="absolute top-1 right-1 grid size-5 place-items-center rounded bg-black/70 text-white hover:bg-black disabled:opacity-50"
                        :aria-label="`Remove ${f.name}`"
                        :disabled="disabled"
                        @click="remove(i)"
                    >
                        <X class="size-3.5" />
                    </button>
                </template>
                <template v-else>
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-md bg-blue-50 text-[10px] font-bold text-blue-700 uppercase dark:bg-blue-950/50 dark:text-blue-300"
                        aria-hidden="true"
                        >{{ fileExt(f.name).slice(0, 4) || 'FILE' }}</span
                    >
                    <span
                        class="min-w-0 truncate text-sm font-medium"
                        :title="f.name"
                        >{{ f.name }}</span
                    >
                    <span class="shrink-0 text-xs text-muted-foreground">{{
                        formatSize(f.size)
                    }}</span>
                    <button
                        type="button"
                        class="grid size-6 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive disabled:opacity-50"
                        :aria-label="`Remove ${f.name}`"
                        :disabled="disabled"
                        @click="remove(i)"
                    >
                        <X class="size-3.5" />
                    </button>
                </template>
            </li>
        </ul>
    </div>
</template>
