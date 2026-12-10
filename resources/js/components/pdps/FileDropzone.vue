<script setup lang="ts">
// "Drop images or files here, browse, or paste a screenshot": files picked for a
// new entry, uploaded after the entry is added. Paste works while it is shown.
import {
    FILE_ACCEPT,
    fileProblem,
    FILES_PER_ENTRY,
    formatSize,
    namePasted,
} from '@/utils/progressFiles';
import { ImageIcon, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const files = defineModel<File[]>({ required: true });
const props = defineProps<{ disabled?: boolean }>();
const emit = defineEmits<{ (e: 'problem', text: string): void }>();

const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);

function add(list: Iterable<File>) {
    if (props.disabled) return;
    const problems: string[] = [];
    for (const f of list) {
        const problem = fileProblem(f);
        if (problem) problems.push(problem);
        else if (files.value.length >= FILES_PER_ENTRY)
            problems.push(`An entry can have up to ${FILES_PER_ENTRY} files`);
        else files.value.push(f);
    }
    if (problems.length) emit('problem', [...new Set(problems)].join('. '));
}

function onPick(e: Event) {
    const el = e.target as HTMLInputElement;
    add(Array.from(el.files ?? []));
    el.value = '';
}
function onDrop(e: DragEvent) {
    dragging.value = false;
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
onMounted(() => document.addEventListener('paste', onPaste));
onBeforeUnmount(() => document.removeEventListener('paste', onPaste));

function remove(i: number) {
    files.value.splice(i, 1);
}
</script>

<template>
    <div>
        <div
            class="rounded-lg border border-dashed px-4 py-4 text-center transition-colors"
            :class="dragging ? 'border-primary bg-primary/5' : ''"
            data-test="file-dropzone"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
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
        <ul v-if="files.length" class="mt-2 space-y-1" data-test="queued-files">
            <li
                v-for="(f, i) in files"
                :key="i + ':' + f.name"
                class="flex items-center gap-2 rounded-md bg-muted/50 px-2 py-1 text-sm"
            >
                <span class="min-w-0 flex-1 truncate" :title="f.name">{{
                    f.name
                }}</span>
                <span class="shrink-0 text-xs text-muted-foreground">{{
                    formatSize(f.size)
                }}</span>
                <button
                    type="button"
                    class="grid size-6 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive"
                    :aria-label="`Remove ${f.name}`"
                    :disabled="disabled"
                    @click="remove(i)"
                >
                    <X class="size-3.5" />
                </button>
            </li>
        </ul>
    </div>
</template>
