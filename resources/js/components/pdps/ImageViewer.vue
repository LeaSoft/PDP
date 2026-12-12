<script setup lang="ts">
// "Image": the images of one entry, one at a time, with ← → (buttons or keys),
// the file's name, size and place in the list, the entry's author and date, and Download.
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { formatSize, type ProgressFile } from '@/utils/progressFiles';
import { ChevronLeft, ChevronRight, Download } from 'lucide-vue-next';
import { computed, watch } from 'vue';

const open = defineModel<boolean>('open', { required: true });
const index = defineModel<number>('index', { required: true });
const props = defineProps<{
    images: ProgressFile[];
    /** "Helen · 03.11.2026" */
    caption?: string;
}>();

const current = computed(
    () => props.images[Math.min(index.value, props.images.length - 1)],
);
const many = computed(() => props.images.length > 1);

// Escape closes only the viewer: windows share one Escape handler (the topmost closes),
// so without this it would close the Progress window under it
useEscapableModal(open, () => (open.value = false));

// The list can change while open (entries reloaded): stay on a real image, or close
watch(
    () => props.images.length,
    (n) => {
        if (!n) open.value = false;
        else if (index.value > n - 1) index.value = n - 1;
    },
);

function step(by: number) {
    const n = props.images.length;
    if (n > 1) index.value = (index.value + by + n) % n;
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowLeft') step(-1);
    else if (e.key === 'ArrowRight') step(1);
    else return;
    e.preventDefault();
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-if="current"
            class="gap-3 sm:max-w-2xl"
            data-test="image-viewer"
            @keydown="onKey"
        >
            <DialogTitle>Image</DialogTitle>
            <div
                class="relative grid min-h-48 place-items-center overflow-hidden rounded-lg bg-muted"
            >
                <img
                    :key="current.id"
                    :src="current.url"
                    :alt="current.name"
                    class="max-h-[60vh] w-auto max-w-full object-contain"
                />
                <template v-if="many">
                    <button
                        type="button"
                        class="absolute top-1/2 left-2 grid size-9 -translate-y-1/2 place-items-center rounded-md border bg-background/90 shadow-sm hover:bg-background"
                        aria-label="Previous image"
                        @click="step(-1)"
                    >
                        <ChevronLeft class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="absolute top-1/2 right-2 grid size-9 -translate-y-1/2 place-items-center rounded-md border bg-background/90 shadow-sm hover:bg-background"
                        aria-label="Next image"
                        @click="step(1)"
                    >
                        <ChevronRight class="size-4" />
                    </button>
                </template>
            </div>
            <DialogDescription as="div" class="space-y-0.5">
                <div
                    class="truncate text-sm text-foreground"
                    :title="current.name"
                >
                    {{ current.name }} · {{ formatSize(current.size) }}
                    <template v-if="many">
                        · {{ index + 1 }} of {{ images.length }}</template
                    >
                </div>
                <div v-if="caption" class="text-xs">{{ caption }}</div>
            </DialogDescription>
            <DialogFooter class="border-t pt-3">
                <Button variant="outline" @click="open = false">Close</Button>
                <Button as-child>
                    <a
                        :href="`${current.url}?download=1`"
                        data-test="image-download"
                    >
                        <Download class="size-4" aria-hidden="true" />
                        Download
                    </a>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
