<script setup lang="ts">
import ReadMore from '@/components/common/ReadMore.vue';
import CriteriaChecklist from '@/components/pdps/CriteriaChecklist.vue';
import WhyItMatters from '@/components/pdps/WhyItMatters.vue';
import { parseCriteriaItems } from '@/utils/criteria';
import { etaIsOverdue, formatEta } from '@/utils/eta';
import { statusBadgeClass } from '@/utils/status';
import { Link } from '@inertiajs/vue3';
import { Calendar, Check, Layers, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

export type Pdp = {
    id: number;
    title: string;
    description?: string;
    priority: 'Low' | 'Medium' | 'High';
    eta?: string;
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    skills_count?: number;
    user?: { id: number; name?: string; email: string };
};

export type PdpSkill = {
    id: number;
    pdp_id: number;
    skill: string;
    description?: string;
    why?: string | null;
    blocked_reason?: string | null;
    criteria?: string;
    pending?: Record<string, number>;
    entries?: Record<string, number>;
    priority: 'Low' | 'Medium' | 'High';
    eta?: string;
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    order_column?: number;
};

const props = defineProps<{
    selectedPdp: Pdp | null;
    selectedPdpIsEditable: boolean;
    skills: PdpSkill[];
    unseenByCriterion?: Record<
        string,
        { ids: number[]; types: Array<'approved' | 'rejected' | 'comment'> }
    >;
    unseenTotals?: { approved: number; rejected: number; commented: number };
    /** Closed PDP: nothing can be changed. */
    readOnly?: boolean;
    /** You are a mentor of this PDP (entries waiting for approval are yours). */
    approver?: boolean;
}>();

const emit = defineEmits<{
    (e: 'openCreateSkill'): void;
    /** focus: 'eta' when the ETA chip was clicked (the date field gets the focus) */
    (e: 'openEditSkill', skill: PdpSkill, focus?: 'eta'): void;
    (e: 'deleteSkill', id: number): void;
    (e: 'openProgressModal', s: PdpSkill, index: number): void;
    (e: 'toggleCriterionDone', s: PdpSkill, index: number, done: boolean): void;
}>();

const canEdit = computed(() => props.selectedPdpIsEditable && !props.readOnly);

// Open skills first, then the Done group (as in the prototype)
const openSkills = computed(() =>
    props.skills.filter((s) => s.status !== 'Done'),
);
const doneSkills = computed(() =>
    props.skills.filter((s) => s.status === 'Done'),
);
// "Untick a criterion" only helps when a Done skill has criteria (status can also be set by hand)
const doneHasCriteria = computed(() =>
    doneSkills.value.some((s) => parseCriteriaItems(s.criteria).length > 0),
);

// Tour targets (win criteria, ETA) sit on the first row shown, whichever group it is in
const firstSkillId = computed(
    () => (openSkills.value[0] ?? doneSkills.value[0])?.id ?? null,
);

// Field caption on phone cards: DESCRIPTION, WIN CRITERIA, ETA, STATUS
const fieldLabel =
    'mb-1 text-[11.5px] font-semibold tracking-[.4px] text-muted-foreground uppercase';

const criteriaCount = computed(() => {
    let total = 0;
    let done = 0;
    for (const s of props.skills) {
        for (const c of parseCriteriaItems(s.criteria)) {
            total++;
            if (c.done) done++;
        }
    }
    return { total, done, pct: total ? Math.round((done / total) * 100) : 0 };
});

// Priority colour: side bar and "● High" label
const PRIORITY: Record<string, { bar: string; text: string }> = {
    High: {
        bar: 'bg-[#dc2626] dark:bg-[#f07575]',
        text: 'text-[#dc2626] dark:text-[#f07575]',
    },
    Medium: {
        bar: 'bg-[#b7791f] dark:bg-[#e3ac4f]',
        text: 'text-[#b7791f] dark:text-[#e3ac4f]',
    },
    Low: {
        bar: 'bg-[#2563eb] dark:bg-[#8fb0ff]',
        text: 'text-[#2563eb] dark:text-[#8fb0ff]',
    },
};
function prio(s: PdpSkill, done: boolean) {
    if (done)
        return {
            bar: 'bg-[#d4d4d4] dark:bg-[#333]',
            text: 'text-muted-foreground',
        };
    return PRIORITY[s.priority] ?? PRIORITY.Low;
}

// ETA chip: grey, red when the ETA has passed (and the skill is not done), dashed "Set ETA" when empty
function etaClass(s: PdpSkill) {
    if (!s.eta)
        return 'border-dashed border-[#d4d4d4] text-muted-foreground dark:border-[#333]';
    if (s.status !== 'Done' && etaIsOverdue(s.eta))
        return 'border-transparent bg-[#fdecec] text-[#dc2626] dark:bg-[#351818] dark:text-[#f07575]';
    return 'border-transparent bg-muted';
}
</script>

<template>
    <template v-if="selectedPdp">
        <!-- PDP totals for unseen approvals/rejections/comments -->
        <div
            v-if="
                unseenTotals &&
                (unseenTotals.approved ||
                    unseenTotals.rejected ||
                    unseenTotals.commented)
            "
            class="mb-2 flex gap-2 text-xs"
        >
            <span
                v-if="unseenTotals.approved"
                class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-green-700 dark:bg-green-900/30 dark:text-green-300"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    class="h-3 w-3"
                >
                    <path
                        fill-rule="evenodd"
                        d="M16.704 5.29a1 1 0 010 1.414l-7.5 7.5a1 1 0 01-1.414 0l-3-3a1 1 0 111.414-1.414l2.293 2.293 6.793-6.793a1 1 0 011.414 0z"
                        clip-rule="evenodd"
                    />
                </svg>
                {{ unseenTotals.approved }} Approved
            </span>
            <span
                v-if="unseenTotals.rejected"
                class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-red-700 dark:bg-red-900/30 dark:text-red-300"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    class="h-3 w-3"
                >
                    <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm2.828-11.172a1 1 0 00-1.414-1.414L10 6.828 8.586 5.414a1 1 0 00-1.414 1.414L8.586 8 7.172 9.414a1 1 0 101.414 1.414L10 9.414l1.414 1.414a1 1 0 001.414-1.414L11.414 8l1.414-1.172z"
                        clip-rule="evenodd"
                    />
                </svg>
                {{ unseenTotals.rejected }} Rejected
            </span>
            <span
                v-if="unseenTotals.commented"
                class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    class="h-3 w-3"
                >
                    <path
                        d="M18 10c0 3.866-3.582 7-8 7a9.225 9.225 0 01-2.9-.46L4 17l.46-3.1A7.827 7.827 0 013 10c0-3.866 3.582-7 8-7s7 3.134 7 7z"
                    />
                </svg>
                {{ unseenTotals.commented }} Commented
            </span>
        </div>
        <!-- Progress over all win criteria + skill actions -->
        <div class="flex flex-wrap items-center gap-3">
            <div
                class="flex max-w-[420px] min-w-[220px] flex-1 items-center gap-2.5 text-[12.5px] text-muted-foreground"
                data-test="criteria-progress"
            >
                <div class="h-[7px] flex-1 overflow-hidden rounded-md bg-muted">
                    <i
                        class="block h-full rounded-md bg-primary transition-[width] duration-300"
                        :style="{ width: criteriaCount.pct + '%' }"
                    ></i>
                </div>
                <span class="whitespace-nowrap"
                    >{{ criteriaCount.done }} /
                    {{ criteriaCount.total }} criteria closed</span
                >
            </div>
            <div v-if="canEdit" class="ml-auto flex flex-wrap gap-2.5">
                <Link
                    href="/pdps/templates"
                    class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-medium hover:bg-muted"
                >
                    <Layers class="size-[15px]" />
                    Add from Template
                </Link>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground shadow-sm hover:opacity-90"
                    @click="emit('openCreateSkill')"
                >
                    <Plus class="size-4" />
                    Add Skill
                </button>
            </div>
        </div>

        <template v-if="skills.length">
            <!-- Desktop / tablet: table -->
            <div class="mt-[18px] hidden overflow-x-auto lg:block">
                <table class="w-full table-fixed border-collapse text-sm">
                    <colgroup>
                        <col class="w-[21%]" />
                        <col class="w-[20%]" />
                        <col />
                        <col class="w-[126px]" />
                        <col class="w-[112px]" />
                        <col v-if="canEdit" class="w-[80px]" />
                    </colgroup>
                    <thead>
                        <tr
                            class="border-b text-left text-xs font-semibold tracking-[.4px] text-muted-foreground uppercase"
                        >
                            <th class="px-3 py-2.5">Skill to achieve</th>
                            <th class="px-3 py-2.5">Description</th>
                            <th class="px-3 py-2.5">Win Criteria</th>
                            <th class="px-3 py-2.5">ETA</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th v-if="canEdit" class="px-3 py-2.5">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="(group, gi) in [openSkills, doneSkills]"
                            :key="gi"
                        >
                            <tr
                                v-if="gi === 1 && group.length"
                                class="border-b"
                            >
                                <td
                                    :colspan="canEdit ? 6 : 5"
                                    class="px-3 pt-3.5 pb-2 text-[12.5px] font-semibold tracking-[.4px] text-muted-foreground uppercase"
                                >
                                    <Check
                                        class="mr-1 inline size-3.5 align-[-2px] text-primary"
                                    />
                                    Done · {{ group.length }}
                                    <span
                                        v-if="canEdit && doneHasCriteria"
                                        class="font-normal tracking-normal normal-case"
                                        >— untick a criterion to bring a skill
                                        back</span
                                    >
                                </td>
                            </tr>
                            <tr
                                v-for="s in group"
                                :key="s.id"
                                class="group/row border-b align-top last:border-b-0"
                                :class="
                                    gi === 1
                                        ? '[&>td]:opacity-55 [&>td]:transition-opacity focus-within:[&>td]:opacity-100 hover:[&>td]:opacity-100'
                                        : ''
                                "
                                data-test="skill-row"
                            >
                                <td
                                    class="relative py-[13px] pr-3 pl-[18px] font-semibold break-words"
                                >
                                    <span
                                        class="absolute top-[11px] bottom-[11px] left-0 w-1 rounded-[3px]"
                                        :class="prio(s, gi === 1).bar"
                                        aria-hidden="true"
                                        data-test="priority-bar"
                                    ></span>
                                    {{ s.skill }}
                                    <span
                                        class="mt-[5px] block text-xs font-medium"
                                        :class="prio(s, gi === 1).text"
                                        >● {{ s.priority }}</span
                                    >
                                </td>
                                <td
                                    class="px-3 py-[13px] break-words text-muted-foreground"
                                >
                                    <WhyItMatters :text="s.why">
                                        <!-- A long description: 5 lines, then "Read more" -->
                                        <ReadMore
                                            v-if="s.description"
                                            :text="s.description"
                                        />
                                    </WhyItMatters>
                                </td>
                                <td
                                    class="px-3 py-[13px]"
                                    :data-tour="
                                        s.id === firstSkillId
                                            ? 'win-criteria'
                                            : undefined
                                    "
                                >
                                    <CriteriaChecklist
                                        :skill="s"
                                        :can-edit="canEdit"
                                        :unseen-by-criterion="unseenByCriterion"
                                        :approver="approver"
                                        @toggle="
                                            (i, done) =>
                                                emit(
                                                    'toggleCriterionDone',
                                                    s,
                                                    i,
                                                    done,
                                                )
                                        "
                                        @open="
                                            (i) =>
                                                emit('openProgressModal', s, i)
                                        "
                                    />
                                </td>
                                <td
                                    class="px-3 py-[13px]"
                                    :data-tour="
                                        s.id === firstSkillId
                                            ? 'eta-status'
                                            : undefined
                                    "
                                >
                                    <span
                                        v-if="!s.eta && !canEdit"
                                        class="text-muted-foreground"
                                        >—</span
                                    >
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-[7px] border px-2 py-[3px] text-[13px] whitespace-nowrap enabled:cursor-pointer"
                                        :class="etaClass(s)"
                                        :disabled="!canEdit"
                                        :title="
                                            s.eta
                                                ? etaIsOverdue(s.eta) &&
                                                  s.status !== 'Done'
                                                    ? 'Overdue'
                                                    : 'ETA'
                                                : 'Set ETA'
                                        "
                                        data-test="skill-eta"
                                        @click="emit('openEditSkill', s, 'eta')"
                                    >
                                        <Calendar class="size-3.5" />
                                        {{
                                            s.eta ? formatEta(s.eta) : 'Set ETA'
                                        }}
                                    </button>
                                </td>
                                <td class="px-3 py-[13px]">
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-px text-xs font-medium whitespace-nowrap"
                                        :class="statusBadgeClass(s.status)"
                                        >{{ s.status }}</span
                                    >
                                    <p
                                        v-if="
                                            s.status === 'Blocked' &&
                                            s.blocked_reason
                                        "
                                        class="mt-1.5 text-xs break-words text-[#dc2626] dark:text-[#f07575]"
                                        data-test="skill-blocked-reason"
                                    >
                                        {{ s.blocked_reason }}
                                    </p>
                                </td>
                                <td v-if="canEdit" class="px-3 py-[13px]">
                                    <div class="flex justify-end gap-0.5">
                                        <button
                                            type="button"
                                            class="grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                                            title="Edit skill"
                                            :aria-label="`Edit skill ${s.skill}`"
                                            @click="emit('openEditSkill', s)"
                                        >
                                            <Pencil class="size-4" />
                                        </button>
                                        <button
                                            type="button"
                                            class="grid size-8 place-items-center rounded-lg text-[#dc2626] hover:bg-[#fdecec] dark:text-[#f07575] dark:hover:bg-[#351818]"
                                            title="Delete skill"
                                            :aria-label="`Delete skill ${s.skill}`"
                                            @click="emit('deleteSkill', s.id)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Phones / tablets: each row is a card with field labels (as in the prototype) -->
            <div class="mt-2 lg:hidden">
                <article
                    v-for="s in [...openSkills, ...doneSkills]"
                    :key="s.id"
                    class="relative mt-3 rounded-[10px] border px-1 py-1.5"
                    :class="s.status === 'Done' ? 'opacity-60' : ''"
                    data-test="skill-card"
                >
                    <div
                        class="relative py-1.5 pl-[18px] font-semibold break-words"
                        :class="canEdit ? 'pr-[84px]' : 'pr-3'"
                    >
                        <span
                            class="absolute top-[11px] bottom-[11px] left-0 w-1 rounded-[3px]"
                            :class="prio(s, s.status === 'Done').bar"
                            aria-hidden="true"
                        ></span>
                        {{ s.skill }}
                        <span
                            class="mt-[5px] block text-xs font-medium"
                            :class="prio(s, s.status === 'Done').text"
                            >● {{ s.priority }}</span
                        >
                    </div>
                    <div
                        v-if="canEdit"
                        class="absolute top-1 right-1 flex gap-0.5"
                    >
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            title="Edit skill"
                            :aria-label="`Edit skill ${s.skill}`"
                            @click="emit('openEditSkill', s)"
                        >
                            <Pencil class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-lg text-[#dc2626] hover:bg-[#fdecec] dark:text-[#f07575] dark:hover:bg-[#351818]"
                            title="Delete skill"
                            :aria-label="`Delete skill ${s.skill}`"
                            @click="emit('deleteSkill', s.id)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>

                    <div v-if="s.description || s.why" class="px-3 py-1.5">
                        <WhyItMatters :text="s.why">
                            <div :class="fieldLabel">Description</div>
                            <ReadMore
                                v-if="s.description"
                                text-class="text-sm text-muted-foreground"
                                :text="s.description"
                            />
                            <p v-else class="text-sm text-muted-foreground">
                                —
                            </p>
                        </WhyItMatters>
                    </div>
                    <div
                        class="px-3 py-1.5"
                        :data-tour="
                            s.id === firstSkillId ? 'win-criteria' : undefined
                        "
                    >
                        <div :class="fieldLabel">Win criteria</div>
                        <CriteriaChecklist
                            class="ml-2"
                            :skill="s"
                            :can-edit="canEdit"
                            :unseen-by-criterion="unseenByCriterion"
                            :approver="approver"
                            @toggle="
                                (i, done) =>
                                    emit('toggleCriterionDone', s, i, done)
                            "
                            @open="(i) => emit('openProgressModal', s, i)"
                        />
                    </div>
                    <div
                        class="px-3 py-1.5"
                        :data-tour="
                            s.id === firstSkillId ? 'eta-status' : undefined
                        "
                    >
                        <div :class="fieldLabel">ETA</div>
                        <span
                            v-if="!s.eta && !canEdit"
                            class="text-sm text-muted-foreground"
                            >—</span
                        >
                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-[7px] border px-2 py-[3px] text-[13px] whitespace-nowrap"
                            :class="etaClass(s)"
                            :disabled="!canEdit"
                            @click="emit('openEditSkill', s, 'eta')"
                        >
                            <Calendar class="size-3.5" />
                            {{ s.eta ? formatEta(s.eta) : 'Set ETA' }}
                        </button>
                    </div>
                    <div class="px-3 py-1.5">
                        <div :class="fieldLabel">Status</div>
                        <span
                            class="inline-flex items-center rounded-md px-2 py-px text-xs font-medium whitespace-nowrap"
                            :class="statusBadgeClass(s.status)"
                            >{{ s.status }}</span
                        >
                        <p
                            v-if="s.status === 'Blocked' && s.blocked_reason"
                            class="mt-1 text-xs break-words text-[#dc2626] dark:text-[#f07575]"
                        >
                            {{ s.blocked_reason }}
                        </p>
                    </div>
                </article>
            </div>
        </template>
        <div v-else class="px-2.5 py-8 text-center">
            <p class="mb-3.5 text-sm text-muted-foreground">
                There are no skills in this PDP yet.
            </p>
        </div>

        <!-- About criteria: only when there are skills with criteria to tick -->
        <p
            v-if="skills.length"
            class="mt-3.5 text-[13px] text-muted-foreground"
        >
            Tick a criterion when it’s done. Click its text to add a progress
            entry for the mentor.
        </p>
    </template>
    <p v-else class="text-sm text-muted-foreground">
        Select a PDP to view its skills.
    </p>
</template>
