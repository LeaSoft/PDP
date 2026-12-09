<script setup lang="ts">
// "Why it matters" of a skill: the default slot (name, description), then a
// "Why it matters" toggle right under it that opens an amber note.
// Without a text only the slot is shown.
import { Lightbulb } from 'lucide-vue-next';
import { ref, useId } from 'vue';

const props = defineProps<{
    text?: string | null;
    /** Extra classes for the toggle row, e.g. an indent to line up with the text */
    toggleClass?: string;
}>();
const open = ref(false);
const id = useId();
</script>

<template>
    <div v-if="props.text?.trim()">
        <slot />
        <div :class="props.toggleClass">
            <button
                type="button"
                class="mt-1 inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-xs font-medium transition-colors"
                :class="
                    open
                        ? 'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-600 dark:bg-amber-950/40 dark:text-amber-200'
                        : 'border-amber-300/70 text-amber-700 hover:bg-amber-50 dark:border-amber-700/60 dark:text-amber-300 dark:hover:bg-amber-950/40'
                "
                :aria-expanded="open"
                :aria-controls="id"
                @click.stop="open = !open"
            >
                <Lightbulb class="size-3.5" aria-hidden="true" />
                Why it matters
            </button>
            <div
                v-if="open"
                :id="id"
                class="mt-1.5 rounded-md border-l-4 border-amber-400 bg-amber-50 px-3 py-2 text-[13px] leading-relaxed whitespace-pre-line text-amber-950 dark:border-amber-600 dark:bg-amber-950/40 dark:text-amber-100"
            >
                {{ props.text }}
            </div>
        </div>
    </div>
    <slot v-else />
</template>
