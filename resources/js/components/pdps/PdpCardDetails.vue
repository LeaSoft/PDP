<script setup lang="ts">
// A PDP List card's details: status (and why it is blocked), priority (a closed
// PDP: when and by whom it was closed), ETA (red when overdue), skills and mentors, then the "N / M criteria" bar and the
// counters the caller puts in the slot.
import type { Pdp } from '@/components/pdps/PdpsLists.vue';
import { formatKyivDate } from '@/utils/date';
import { etaIsOverdue, formatEta } from '@/utils/eta';
import { statusBadgeClass } from '@/utils/status';
import { computed } from 'vue';

const props = defineProps<{
    pdp: Pdp;
    /** "Mentor: …" (your own PDPs; on a mentee's PDP that is you) */
    showMentors?: boolean;
}>();

const closed = computed(
    () => !props.pdp.is_draft && props.pdp.status === 'Done',
);
const overdue = computed(() => !closed.value && etaIsOverdue(props.pdp.eta));
const total = computed(() => props.pdp.criteria_total ?? 0);
const done = computed(() => props.pdp.criteria_closed ?? 0);
const percent = computed(() =>
    total.value
        ? Math.min(100, Math.round((100 * done.value) / total.value))
        : 0,
);
const mentors = computed(() => props.pdp.mentor_names ?? []);

// Done = closed: grey "Closed", as on the PDP page
const badgeClass = computed(() =>
    closed.value
        ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
        : statusBadgeClass(props.pdp.status),
);
</script>

<template>
    <div
        class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-muted-foreground"
    >
        <span
            class="inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-medium"
            :class="badgeClass"
            >{{ closed ? 'Closed' : pdp.status }}</span
        >
        <span
            v-if="pdp.status === 'Blocked' && pdp.blocked_reason"
            class="max-w-[40ch] truncate text-[#dc2626] dark:text-[#f07575]"
            :title="pdp.blocked_reason"
            data-test="pdp-card-blocked-reason"
            >{{ pdp.blocked_reason }}</span
        >
        <!-- A closed PDP: when and by whom instead of its priority -->
        <span v-if="closed && pdp.closed_at" data-test="pdp-card-closed"
            >{{ formatKyivDate(pdp.closed_at)
            }}<template v-if="pdp.closed_by">
                by {{ pdp.closed_by.name }}</template
            ></span
        >
        <span v-else>{{ pdp.priority }} priority</span>
        <span
            v-if="pdp.eta"
            :class="overdue ? 'text-red-600 dark:text-red-400' : ''"
            :title="overdue ? 'ETA has passed' : undefined"
            data-test="pdp-card-eta"
            >· ETA {{ formatEta(pdp.eta) }}</span
        >
        <span
            >· {{ pdp.skills_count ?? 0 }}
            {{ (pdp.skills_count ?? 0) === 1 ? 'skill' : 'skills' }}</span
        >
        <span v-if="showMentors && mentors.length" class="min-w-0 truncate"
            >· {{ mentors.length === 1 ? 'Mentor' : 'Mentors' }}:
            {{ mentors.join(', ') }}</span
        >
    </div>
    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5">
        <span class="flex items-center gap-2">
            <span
                class="h-1.5 w-40 overflow-hidden rounded-full bg-muted sm:w-56"
                role="progressbar"
                :aria-valuenow="percent"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="`${done} of ${total} criteria closed`"
            >
                <span
                    class="block h-full rounded-full bg-green-600"
                    :style="{ width: percent + '%' }"
                ></span>
            </span>
            <span
                class="text-xs text-muted-foreground tabular-nums"
                data-test="pdp-card-criteria"
                >{{ done }} / {{ total }} criteria</span
            >
        </span>
        <slot />
    </div>
</template>
