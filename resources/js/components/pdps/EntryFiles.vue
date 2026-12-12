<script setup lang="ts">
// Files of a progress entry: images as thumbnails that open the viewer; other files
// as rows with the type, name and size (an HTML report opens in a tab, the rest download).
import ImageViewer from '@/components/pdps/ImageViewer.vue';
import {
    fileExt,
    fileLink,
    formatSize,
    type ProgressFile,
} from '@/utils/progressFiles';
import { X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    files: ProgressFile[];
    /** The owner, while the entry is not approved */
    canRemove?: boolean;
    /** A file being removed */
    removingId?: number | null;
    /** Shown in the viewer: "Helen · 03.11.2026" */
    caption?: string;
}>();
const emit = defineEmits<{ (e: 'remove', f: ProgressFile): void }>();

const images = computed(() => props.files.filter((f) => f.is_image));
const others = computed(() => props.files.filter((f) => !f.is_image));

const viewing = ref(false);
const at = ref(0);
function view(f: ProgressFile) {
    at.value = Math.max(0, images.value.indexOf(f));
    viewing.value = true;
}
</script>

<template>
    <div v-if="files.length" class="mt-2 space-y-2" data-test="entry-files">
        <ul v-if="images.length" class="flex flex-wrap gap-2">
            <li
                v-for="f in images"
                :key="f.id"
                class="relative h-20 w-[120px] shrink-0 rounded-lg border bg-muted"
            >
                <button
                    type="button"
                    class="block size-full overflow-hidden rounded-[7px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :aria-label="`Open ${f.name}`"
                    :title="`${f.name} · ${formatSize(f.size)}`"
                    data-test="entry-image"
                    @click="view(f)"
                >
                    <img
                        :src="f.url"
                        alt=""
                        loading="lazy"
                        class="size-full object-cover object-top"
                    />
                    <span
                        class="absolute inset-x-0 bottom-0 truncate rounded-b-[7px] bg-black/60 px-1.5 py-0.5 text-left text-[11px] font-medium text-white"
                        >{{ f.name }}</span
                    >
                </button>
                <button
                    v-if="canRemove"
                    type="button"
                    class="absolute top-1 right-1 grid size-5 place-items-center rounded bg-black/70 text-white hover:bg-black disabled:opacity-50"
                    :aria-label="`Remove ${f.name}`"
                    title="Remove file"
                    :disabled="removingId === f.id"
                    @click="emit('remove', f)"
                >
                    <X class="size-3.5" />
                </button>
            </li>
        </ul>
        <ul v-if="others.length" class="flex flex-wrap gap-2">
            <li
                v-for="f in others"
                :key="f.id"
                class="flex max-w-full items-center gap-2 rounded-lg border bg-background py-1.5 pr-3 pl-1.5"
            >
                <a
                    :href="fileLink(f).href"
                    :target="fileLink(f).tab ? '_blank' : undefined"
                    rel="noopener"
                    class="flex min-w-0 items-center gap-2 hover:underline"
                    :title="
                        fileLink(f).tab
                            ? `Open ${f.name}`
                            : `Download ${f.name}`
                    "
                >
                    <span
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
        <ImageViewer
            v-model:open="viewing"
            v-model:index="at"
            :images="images"
            :caption="caption"
        />
    </div>
</template>
