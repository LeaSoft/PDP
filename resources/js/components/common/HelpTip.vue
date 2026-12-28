<script setup lang="ts">
// A round "?" button that explains something on hover or keyboard focus.
// A named group (group/help), so a hover on a surrounding .group card does not open it.
import { useId } from 'vue';

defineProps<{ text: string; align?: 'left' | 'right' }>();
const id = useId();
</script>

<template>
    <span class="group/help relative inline-grid shrink-0">
        <button
            type="button"
            class="grid size-5.5 cursor-help place-items-center rounded-full border text-xs font-bold text-muted-foreground hover:text-foreground"
            aria-label="Help"
            :aria-describedby="id"
            @click.stop
            @keydown.enter.stop
        >
            ?
        </button>
        <span
            :id="id"
            role="tooltip"
            class="pointer-events-none absolute top-full z-30 mt-2 hidden w-60 rounded-lg bg-neutral-900 px-2.5 py-2 text-left text-[12.5px] font-normal text-white shadow-lg group-focus-within/help:block group-hover/help:block dark:border dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-100"
            :class="align === 'left' ? 'left-0' : 'right-0'"
            >{{ text }}</span
        >
    </span>
</template>
