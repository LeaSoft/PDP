<script setup lang="ts">
import CriterionLinkChips from '@/components/pdps/CriterionLinkChips.vue';
import { parseCriteriaItems } from '@/utils/criteria';
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';

type Skill = {
    id: number;
    pdp_id: number;
    criteria?: string;
    /** Entries waiting for a mentor's approval, by criterion index */
    pending?: Record<string, number>;
    /** All progress entries, by criterion index */
    entries?: Record<string, number>;
};

// Win criteria as checkboxes: tick = done (row turns green), text opens the progress entries.
const props = defineProps<{
    skill: Skill;
    canEdit: boolean;
    unseenByCriterion?: Record<string, unknown>;
    /** You are a mentor of this PDP: pending entries are yours to approve */
    approver?: boolean;
}>();

const emit = defineEmits<{
    (e: 'toggle', index: number, done: boolean): void;
    (e: 'open', index: number): void;
}>();

const items = computed(() => parseCriteriaItems(props.skill.criteria));
</script>

<template>
    <div v-if="items.length">
        <div
            v-for="(c, i) in items"
            :key="i"
            class="mb-[3px] -ml-2 flex items-start gap-[9px] rounded-[7px] px-2 py-[5px]"
            :class="c.done ? 'bg-[#e8f6ee] dark:bg-[#11281c]' : ''"
            data-test="criterion"
        >
            <button
                type="button"
                role="checkbox"
                :aria-checked="Boolean(c.done)"
                :aria-label="`${c.done ? 'Done — click to undo' : 'Mark as done'}: ${c.text}`"
                :title="c.done ? 'Done — click to undo' : 'Mark as done'"
                :disabled="!canEdit"
                class="relative mt-px grid size-[19px] flex-none place-items-center rounded-[5px] border-2 transition-colors after:absolute after:-inset-1 after:content-[''] enabled:cursor-pointer"
                :class="
                    c.done
                        ? 'border-primary bg-primary text-white'
                        : 'border-[#d4d4d4] bg-background enabled:hover:border-primary dark:border-[#333]'
                "
                @click="emit('toggle', i, !c.done)"
            >
                <Check v-if="c.done" class="size-3.5" :stroke-width="3" />
            </button>
            <div class="min-w-0">
                <button
                    type="button"
                    class="min-w-0 cursor-pointer text-left text-sm leading-[1.4] break-words decoration-border underline-offset-2 hover:underline"
                    title="Open progress entries"
                    @click="emit('open', i)"
                >
                    {{ c.text }}
                    <!-- unseen mentor action on this criterion -->
                    <span
                        v-if="
                            unseenByCriterion &&
                            unseenByCriterion[
                                `${skill.pdp_id}:${skill.id}:${i}`
                            ]
                        "
                        class="relative ml-1 inline-flex size-2 align-middle"
                        title="New mentor activity"
                    >
                        <span
                            class="absolute inline-flex size-2 animate-ping rounded-full bg-amber-400 opacity-75"
                        ></span>
                        <span
                            class="relative inline-flex size-2 rounded-full bg-amber-500"
                        ></span>
                    </span>
                    <span
                        v-if="skill.entries?.[i]"
                        class="ml-1 text-xs whitespace-nowrap text-muted-foreground"
                        >·
                        {{
                            skill.entries[i] === 1
                                ? '1 entry'
                                : `${skill.entries[i]} entries`
                        }}</span
                    >
                    <span
                        v-if="skill.pending?.[i]"
                        class="ml-1.5 inline-flex rounded-full px-1.5 py-px align-middle text-[11px] font-semibold whitespace-nowrap"
                        :class="
                            approver
                                ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-100'
                                : 'bg-muted text-muted-foreground'
                        "
                        :data-test="`pending-${i}`"
                        >{{
                            approver
                                ? `${skill.pending[i]} to approve`
                                : 'waiting for approval'
                        }}</span
                    >
                    <span
                        v-if="c.comment"
                        class="ml-1 text-xs text-muted-foreground"
                        title="Has a comment"
                        >· comment</span
                    >
                </button>
                <CriterionLinkChips :links="c.links" />
            </div>
        </div>
    </div>
    <span v-else class="text-sm text-muted-foreground">No criteria</span>
</template>
