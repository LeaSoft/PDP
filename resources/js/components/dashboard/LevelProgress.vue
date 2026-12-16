<script setup lang="ts">
// "Professional level" strip of the dashboard: your level → the next one and how
// many skills are closed toward it.
import HelpTip from '@/components/common/HelpTip.vue';
import { fetchJson } from '@/lib/csrf';
import { ArrowRight, Award } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type ProLevel = {
    title: string;
    index: number;
    current_threshold: number;
    next_threshold: number | null;
    remaining_to_next: number | null;
    at_max: boolean;
    levels?: { key: string; title: string; threshold: number }[];
};

const level = ref<ProLevel | null>(null);
async function loadLevel() {
    try {
        level.value = await fetchJson('/profile/pro-level.json');
    } catch {
        level.value = null;
    }
}
onMounted(() => {
    window.addEventListener('pro-level:updated', loadLevel);
    loadLevel();
});
onBeforeUnmount(() =>
    window.removeEventListener('pro-level:updated', loadLevel),
);

const nextTitle = computed(
    () => level.value?.levels?.[level.value.index + 1]?.title ?? '',
);
// "4 of 10 skills closed toward Middle"
const levelSpan = computed(() => {
    const l = level.value;
    if (!l || l.at_max || l.next_threshold == null) return null;
    const span = Math.max(1, l.next_threshold - l.current_threshold);
    const done = Math.min(
        span,
        Math.max(0, span - Number(l.remaining_to_next ?? span)),
    );
    return { span, done, percent: Math.round((100 * done) / span) };
});
// No levels configured: the server says "Unranked, at max"; that isn't a top level
const hasLevels = computed(() => !!level.value?.levels?.length);
const reachedTop = computed(() => !!level.value?.at_max && hasLevels.value);
const plural = (n: number) => `${n} ${n === 1 ? 'skill' : 'skills'}`;
// The "?" next to the strip (a tap opens it too): what closes a skill and how many move you up
const helpText = computed(() => {
    const base = 'A skill is closed when all its win criteria are done.';
    const span = levelSpan.value;
    const left = level.value?.remaining_to_next;
    if (span && nextTitle.value)
        return `${base} When you close ${plural(span.span)} in all your PDPs${left ? ` (${left} more)` : ''}, you can move to ${nextTitle.value}. Skills of drafts and deleted PDPs don’t count.`;
    if (reachedTop.value) return `${base} You’ve reached the highest level.`;
    return `${base} Close skills in your PDPs to grow your level. Skills of drafts and deleted PDPs don’t count.`;
});
</script>

<template>
    <div
        data-tour="level"
        class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border px-5 py-3.5"
    >
        <div class="flex flex-col gap-1">
            <span
                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >Professional level</span
            >
            <div v-if="level" class="flex items-center gap-2">
                <span
                    class="inline-flex items-center gap-1 rounded-md bg-blue-50 px-2 py-1 text-sm font-medium text-blue-700 dark:bg-blue-900/30 dark:text-blue-300"
                >
                    <Award class="size-3.5" aria-hidden="true" />
                    {{ level.title }}
                </span>
                <template v-if="!level.at_max && nextTitle">
                    <ArrowRight
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="font-semibold text-muted-foreground">{{
                        nextTitle
                    }}</span>
                </template>
            </div>
        </div>
        <div v-if="levelSpan" class="min-w-56 flex-1">
            <div class="flex justify-between gap-3 text-sm">
                <span
                    ><b>{{ levelSpan.done }}</b> of {{ levelSpan.span }} skills
                    closed toward {{ nextTitle }}</span
                >
                <span class="text-muted-foreground"
                    >{{ level?.remaining_to_next }} more to
                    {{ nextTitle }}</span
                >
            </div>
            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                <div
                    class="h-full rounded-full bg-green-600"
                    :style="{ width: levelSpan.percent + '%' }"
                ></div>
            </div>
        </div>
        <p
            v-else-if="reachedTop"
            class="flex-1 text-sm text-green-700 dark:text-green-400"
        >
            You’ve reached the highest level
        </p>
        <HelpTip :text="helpText" align="right" data-test="level-help" />
    </div>
</template>
