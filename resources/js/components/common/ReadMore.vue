<script setup lang="ts">
// A long text clamped to a few lines with "Read more" / "Show less" under it.
// The button is shown only when the text is really cut off: measured after
// render, when the web font has loaded (it wraps the text differently) and
// whenever the box changes size (window resize, sidebar toggle).
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        text: string;
        /** Lines shown while clamped */
        lines?: number;
        /** Classes of the text itself (font, colour, width) */
        textClass?: string;
    }>(),
    { lines: 5, textClass: '' },
);

const el = ref<HTMLElement | null>(null);
const open = ref(false);
const overflows = ref(false);
const id = useId();

function measure() {
    const node = el.value;
    // Open: the clamp is off, so keep what was measured while clamped
    if (!node || open.value) return;
    overflows.value = node.scrollHeight > node.clientHeight + 1;
}

let observer: ResizeObserver | null = null;
onMounted(() => {
    measure();
    document.fonts?.ready.then(() => measure());
    if (typeof ResizeObserver !== 'undefined' && el.value) {
        observer = new ResizeObserver(() => measure());
        observer.observe(el.value);
    }
});
onBeforeUnmount(() => observer?.disconnect());

// Another text (e.g. after an edit) or line count: clamped again and measured anew
watch(
    () => [props.text, props.lines],
    () => {
        open.value = false;
        nextTick(measure);
    },
);

function toggle() {
    open.value = !open.value;
    if (!open.value) nextTick(measure);
}
</script>

<template>
    <div>
        <p
            :id="id"
            ref="el"
            class="break-words whitespace-pre-line"
            :class="props.textClass"
            :style="
                open
                    ? undefined
                    : {
                          display: '-webkit-box',
                          WebkitBoxOrient: 'vertical',
                          WebkitLineClamp: props.lines,
                          overflow: 'hidden',
                      }
            "
            data-test="read-more-text"
        >
            {{ props.text }}
        </p>
        <button
            v-if="overflows || open"
            type="button"
            class="mt-0.5 text-sm font-medium text-primary underline-offset-2 hover:underline"
            :aria-expanded="open"
            :aria-controls="id"
            data-test="read-more"
            @click.stop="toggle"
        >
            {{ open ? 'Show less' : 'Read more' }}
        </button>
    </div>
</template>
