<script setup lang="ts">
// "› ✓ Completed N  closed PDPs are read-only": folds the closed PDPs at the end
// of a PDP List tab. id="completed" is where the dashboard's "View" scrolls to.
import { Check, ChevronRight } from 'lucide-vue-next';

defineProps<{
    count: number;
    /** id of the list it shows and hides */
    controls: string;
}>();
const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <h3 id="completed" class="scroll-mt-4 pt-3">
        <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-md py-1 pr-2 text-sm hover:bg-muted/60"
            :aria-expanded="open"
            :aria-controls="controls"
            @click="open = !open"
        >
            <ChevronRight
                class="size-4 text-muted-foreground transition-transform"
                :class="open ? 'rotate-90' : ''"
                aria-hidden="true"
            />
            <Check class="size-4 text-primary" aria-hidden="true" />
            <span class="font-semibold">Completed</span>
            <span
                class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                >{{ count }}</span
            >
            <span class="text-xs font-normal text-muted-foreground"
                >closed PDPs are read-only</span
            >
        </button>
    </h3>
</template>
