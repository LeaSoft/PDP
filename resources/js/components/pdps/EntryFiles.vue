<script setup lang="ts">
// Files of a progress entry: an image shows a preview, any other file a type badge;
// a click opens the image or downloads the file.
import { fileExt, formatSize, type ProgressFile } from '@/utils/progressFiles';
import { X } from 'lucide-vue-next';

defineProps<{
    files: ProgressFile[];
    /** The owner, while the entry is not approved */
    canRemove?: boolean;
    /** A file being removed */
    removingId?: number | null;
}>();
const emit = defineEmits<{ (e: 'remove', f: ProgressFile): void }>();
</script>

<template>
    <ul
        v-if="files.length"
        class="mt-2 flex flex-wrap gap-2"
        data-test="entry-files"
    >
        <li
            v-for="f in files"
            :key="f.id"
            class="group/file relative flex max-w-full items-center gap-2 rounded-lg border bg-background py-1.5 pr-3 pl-1.5"
        >
            <a
                :href="f.is_image ? f.url : `${f.url}?download=1`"
                :target="f.is_image ? '_blank' : undefined"
                rel="noopener"
                class="flex min-w-0 items-center gap-2 hover:underline"
                :title="f.name"
            >
                <img
                    v-if="f.is_image"
                    :src="f.url"
                    alt=""
                    loading="lazy"
                    class="size-9 shrink-0 rounded-md border object-cover"
                />
                <span
                    v-else
                    class="grid size-9 shrink-0 place-items-center rounded-md bg-blue-50 text-[10px] font-bold text-blue-700 uppercase dark:bg-blue-950/50 dark:text-blue-300"
                    aria-hidden="true"
                    >{{ fileExt(f.name).slice(0, 4) || 'FILE' }}</span
                >
                <span class="min-w-0 truncate text-sm font-medium">{{
                    f.name
                }}</span>
                <span class="shrink-0 text-xs text-muted-foreground">{{
                    formatSize(f.size)
                }}</span>
            </a>
            <button
                v-if="canRemove"
                type="button"
                class="grid size-6 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive disabled:opacity-50"
                :aria-label="`Remove ${f.name}`"
                title="Remove file"
                :disabled="removingId === f.id"
                @click="emit('remove', f)"
            >
                <X class="size-3.5" />
            </button>
        </li>
    </ul>
</template>
