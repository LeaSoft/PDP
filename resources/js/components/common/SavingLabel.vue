<script setup lang="ts">
// Button content: the label, or a spinner with "Saving…" while busy.
import { LoaderCircle } from 'lucide-vue-next';

withDefaults(defineProps<{ saving: boolean; busyText?: string }>(), {
    busyText: 'Saving…',
});
</script>

<template>
    <span class="inline-flex items-center justify-center gap-1.5">
        <template v-if="saving">
            <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
            {{ busyText }}
        </template>
        <slot v-else />
    </span>
</template>
