<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { fetchJson } from '@/lib/csrf';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Award, Plus } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface ProLevel {
    title: string;
    index: number;
    remaining_to_next: number | null;
    at_max: boolean;
    levels?: {
        key: string;
        title: string;
        description?: string;
        threshold: number;
    }[];
}

const level = ref<ProLevel | null>(null);

const nextTitle = computed(
    () => level.value?.levels?.[level.value.index + 1]?.title ?? '',
);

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

onBeforeUnmount(() => {
    window.removeEventListener('pro-level:updated', loadLevel);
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
                <Badge variant="secondary">
                    <Award />
                    {{ level.title }}
                </Badge>
                <template v-if="!level.at_max">
                    <ArrowRight class="size-4 text-muted-foreground" />
                    <span class="font-semibold text-muted-foreground">{{
                        nextTitle
                    }}</span>
                </template>
            </div>
        </div>

        <!-- min-w: on a narrow screen the hint wraps to its own line instead of a 1–2 word column -->
        <p v-if="level" class="min-w-56 flex-1 text-sm text-muted-foreground">
            <template v-if="!level.at_max"
                >Create a PDP to start growing to {{ nextTitle }}.</template
            >
            <template v-else-if="level.levels?.length"
                >You’ve reached the highest level</template
            >
            <template v-else>Create a PDP to start growing.</template>
        </p>
        <div v-else class="flex-1"></div>

        <div class="flex items-center gap-2">
            <Button size="sm" as-child>
                <Link href="/pdps/new">
                    <Plus />
                    Add PDP
                </Link>
            </Button>
            <TooltipProvider
                v-if="level && !level.at_max && nextTitle"
                :delay-duration="0"
            >
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            aria-label="About professional levels"
                            class="flex size-[22px] items-center justify-center rounded-full border text-xs font-medium text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            ?
                        </button>
                    </TooltipTrigger>
                    <TooltipContent class="max-w-[240px]">
                        A skill is closed when all its win criteria are done.
                        When you close {{ level.remaining_to_next }}
                        {{ level.remaining_to_next === 1 ? 'skill' : 'skills' }}
                        in all your PDPs, you can move to {{ nextTitle }}.
                        Skills of drafts and deleted PDPs don’t count.
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>
        </div>
    </div>
</template>
