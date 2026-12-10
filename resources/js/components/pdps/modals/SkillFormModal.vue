<script setup lang="ts">
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import TemplateCriteriaEditor from '@/components/pdps/TemplateCriteriaEditor.vue';
import {
    Dialog,
    DialogDescription,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import type { PdpSkill } from '@/pages/pdps/Index.vue';
import { parseCriteriaItems } from '@/utils/criteria';
import { etaDeadline } from '@/utils/eta';
import {
    criteriaFromEditor,
    WHY_MAX,
    type EditorLink,
} from '@/utils/templateSkill';
import { computed, reactive, ref, watch } from 'vue';

/** A criterion in the form; `from` is its index before the edit (its progress entries follow it). */
interface FormCriterion {
    text: string;
    links: EditorLink[];
    done?: boolean;
    comment?: string;
    from?: number;
}

const NAME_MAX = 255;
const DESCRIPTION_MAX = 1000;

const props = defineProps<{
    open: boolean;
    saving?: boolean;
    form: PdpSkill;
    /** Title of the PDP, shown under the window title */
    pdpTitle?: string;
    /** Names of the PDP's other skills: a skill name must be unique in the PDP */
    takenNames?: string[];
    /** Field to focus on open: 'eta' when the ETA chip in the table was clicked */
    focus?: 'eta' | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'save', v: PdpSkill): void;
}>();

const localForm = reactive<PdpSkill>({
    id: 0,
    pdp_id: 0,
    skill: '',
    description: '',
    why: '',
    blocked_reason: '',
    criteria: '',
    priority: 'Medium',
    eta: '',
    status: 'Planned',
});
const criteria = ref<FormCriterion[]>([]);
// ETA is picked in the calendar (YYYY-MM-DD). An older free-text ETA ("Dec 2026")
// stays as it is unless another date is picked.
const etaDate = ref('');
// The date was changed or cleared: then it is saved, not the ETA the skill had
const etaTouched = ref(false);
const legacyEta = ref('');
// Name when the form opened: a skill keeps its name even if another one repeats it
let nameOnOpen = '';
const formError = ref('');

function toIso(d: Date): string {
    const p = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

// Unsaved changes: the fields and the criteria list
const guard = useDiscardGuard({
    open: () => props.open,
    snapshot: () => ({
        form: localForm,
        criteria: criteria.value,
        eta: etaDate.value,
    }),
    saving: () => !!props.saving,
    close: () => emit('update:open', false),
});

watch(
    () => props.open,
    (v) => {
        if (!v) {
            answerRemove(false);
            return;
        }
        Object.assign(localForm, props.form, {
            why: props.form.why ?? '',
            description: props.form.description ?? '',
        });
        criteria.value = parseCriteriaItems(props.form.criteria ?? '').map(
            (c, i) => ({
                text: c.text,
                links: (c.links ?? []).map((l) => ({
                    title: l.title,
                    url: l.url,
                })),
                done: c.done,
                comment: c.comment,
                from: i,
            }),
        );
        const eta = String(props.form.eta ?? '').trim();
        const iso = /^\d{4}-\d{2}-\d{2}$/.test(eta);
        const deadline = iso ? null : etaDeadline(eta);
        etaDate.value = iso ? eta : deadline ? toIso(deadline) : '';
        etaTouched.value = false;
        legacyEta.value = iso ? '' : eta;
        nameOnOpen = localForm.skill.trim().toLowerCase();
        localForm.blocked_reason = props.form.blocked_reason ?? '';
        statusOnOpen.value = props.form.status;
        hadReasonOnOpen.value = !!String(
            props.form.blocked_reason ?? '',
        ).trim();
        formError.value = '';
        submitted.value = false;
        guard.markClean();
    },
);

const isEdit = computed(() => !!localForm.id);

// "Why is it blocked?": needed when the skill becomes Blocked, and a given reason
// can't be removed; a skill blocked before reasons existed is saved without one
// (as on the server)
const REASON_MAX = 500;
const submitted = ref(false);
// As stored when the window opened (props.form takes the payload of a failed save)
const statusOnOpen = ref<PdpSkill['status']>('Planned');
const hadReasonOnOpen = ref(false);
const blockedReasonRequired = computed(
    () =>
        localForm.status === 'Blocked' &&
        (statusOnOpen.value !== 'Blocked' || hadReasonOnOpen.value),
);
const blockedError = computed(() =>
    submitted.value &&
    blockedReasonRequired.value &&
    !String(localForm.blocked_reason ?? '').trim()
        ? 'Describe why it is blocked'
        : '',
);

// Opened from the ETA chip: the date field gets the focus, not the first field
const etaInput = ref<HTMLInputElement | null>(null);
function onOpenAutoFocus(e: Event) {
    if (props.focus !== 'eta') return;
    e.preventDefault();
    etaInput.value?.focus();
}
const nameTaken = computed(() => {
    const name = localForm.skill.trim().toLowerCase();
    return (
        !!name &&
        name !== nameOnOpen &&
        (props.takenNames ?? []).some((n) => n.trim().toLowerCase() === name)
    );
});
const nameError = computed(() =>
    nameTaken.value ? 'This PDP already has a skill with this name' : '',
);

// A criterion with progress entries: removing it deletes them (on save). Asked in
// a nested dialog: a page-level confirm can't be clicked over this modal
const entries = computed(() => props.form.entries ?? {});
const removeAsk = ref<{ text: string; resolve: (ok: boolean) => void } | null>(
    null,
);
function answerRemove(ok: boolean) {
    removeAsk.value?.resolve(ok);
    removeAsk.value = null;
}
function beforeRemoveCriterion(i: number): boolean | Promise<boolean> {
    const c = criteria.value[i];
    const n = c?.from != null ? Number(entries.value[c.from] ?? 0) : 0;
    if (!n) return true;
    return new Promise((resolve) => {
        removeAsk.value = {
            text: `“${c.text}” has ${n === 1 ? '1 progress entry' : `${n} progress entries`}. They will be deleted when you save the skill.`,
            resolve,
        };
    });
}

function save() {
    if (props.saving) return;
    formError.value = '';
    submitted.value = true;
    if (blockedError.value) {
        document.getElementById('skill-blocked')?.focus();
        return;
    }
    if (!localForm.skill.trim()) {
        formError.value = 'Enter the skill to achieve';
        return;
    }
    if (nameTaken.value) return;
    const checked = criteriaFromEditor(criteria.value, 'Win criteria');
    if (checked.error) {
        formError.value = checked.error;
        return;
    }
    // Same order as the editor: empty rows are skipped, the rest keep ticks,
    // comments and where they were (from: null for a new criterion)
    // (a criterion with links but no text was refused above)
    const kept = criteria.value.filter((c) => c.text.trim());
    const cleaned = JSON.parse(checked.json ?? '[]') as {
        text: string;
        links?: EditorLink[];
    }[];
    const items = cleaned.map((c, i) => ({
        ...c,
        done: !!kept[i]?.done,
        ...(kept[i]?.comment ? { comment: kept[i].comment } : {}),
        from: kept[i]?.from ?? null,
    }));
    emit('save', {
        ...localForm,
        skill: localForm.skill.trim(),
        criteria: JSON.stringify(items),
        eta: etaTouched.value ? etaDate.value : props.form.eta,
    });
}

const fieldCls =
    'w-full rounded-md border bg-transparent px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-ring/50';
const counterCls = 'mt-1 text-right text-xs text-muted-foreground tabular-nums';
const hintCls = 'mt-1 text-xs text-muted-foreground';
</script>

<template>
    <Dialog :open="props.open" @update:open="guard.onOpenChange">
        <DialogScrollContent
            class="gap-0 p-0 sm:max-w-2xl"
            @open-auto-focus="onOpenAutoFocus"
        >
            <div
                class="sticky top-0 z-10 border-b bg-background px-6 py-4 pr-14 sm:rounded-t-lg"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{ isEdit ? 'Edit Skill' : 'Add Skill' }}
                    </DialogTitle>
                    <DialogDescription v-if="pdpTitle">{{
                        pdpTitle
                    }}</DialogDescription>
                </DialogHeader>
            </div>

            <div class="space-y-4 px-6 py-4">
                <div>
                    <label
                        for="skill-name"
                        class="mb-1 block text-sm font-medium"
                        >Skill to achieve
                        <span class="text-destructive" aria-hidden="true"
                            >*</span
                        ></label
                    >
                    <input
                        id="skill-name"
                        v-model="localForm.skill"
                        type="text"
                        required
                        :maxlength="NAME_MAX"
                        :class="[
                            fieldCls,
                            nameError ? 'border-destructive' : '',
                        ]"
                        :aria-invalid="!!nameError"
                        :aria-describedby="
                            nameError ? 'skill-name-error' : undefined
                        "
                        placeholder="e.g. API Testing with Postman"
                        data-test="skill-name"
                    />
                    <div class="flex items-start justify-between gap-3">
                        <p
                            v-if="nameError"
                            id="skill-name-error"
                            class="mt-1 text-xs text-destructive"
                            data-test="skill-name-error"
                        >
                            {{ nameError }}
                        </p>
                        <p :class="[counterCls, 'ml-auto']">
                            {{ localForm.skill.length }} / {{ NAME_MAX }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label
                            for="skill-prio"
                            class="mb-1 block text-sm font-medium"
                            >Prio</label
                        >
                        <select
                            id="skill-prio"
                            v-model="localForm.priority"
                            :class="fieldCls"
                        >
                            <option>Low</option>
                            <option>Medium</option>
                            <option>High</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="skill-eta"
                            class="mb-1 block text-sm font-medium"
                            >ETA</label
                        >
                        <input
                            id="skill-eta"
                            ref="etaInput"
                            v-model="etaDate"
                            type="date"
                            :class="fieldCls"
                            data-test="skill-eta"
                            @input="etaTouched = true"
                        />
                        <p :class="hintCls">
                            <template v-if="legacyEta && !etaTouched"
                                >Now “{{ legacyEta }}”. Pick a date to replace
                                it, or
                                <button
                                    type="button"
                                    class="text-primary hover:underline"
                                    data-test="skill-eta-clear"
                                    @click="
                                        etaDate = '';
                                        etaTouched = true;
                                    "
                                >
                                    clear it</button
                                >.</template
                            >
                            <template v-else
                                >Pick a date in the calendar</template
                            >
                        </p>
                    </div>
                    <div>
                        <label
                            for="skill-status"
                            class="mb-1 block text-sm font-medium"
                            >Status</label
                        >
                        <select
                            id="skill-status"
                            v-model="localForm.status"
                            :class="fieldCls"
                        >
                            <option>Planned</option>
                            <option>In Progress</option>
                            <option>Done</option>
                            <option>Blocked</option>
                        </select>
                        <p :class="hintCls">
                            Becomes Done when all win criteria are done.
                        </p>
                    </div>
                </div>

                <div v-if="localForm.status === 'Blocked'">
                    <label
                        for="skill-blocked"
                        class="mb-1 block text-sm font-medium"
                    >
                        Why is it blocked?
                        <span
                            v-if="blockedReasonRequired"
                            class="text-destructive"
                            aria-hidden="true"
                            >*</span
                        >
                    </label>
                    <textarea
                        id="skill-blocked"
                        v-model="localForm.blocked_reason"
                        rows="2"
                        :maxlength="REASON_MAX"
                        :class="[
                            fieldCls,
                            blockedError ? 'border-destructive' : '',
                        ]"
                        :aria-invalid="!!blockedError || undefined"
                        :aria-required="blockedReasonRequired || undefined"
                        placeholder="e.g. Waiting for access to the staging Orders API"
                        data-test="skill-blocked-reason"
                    ></textarea>
                    <p :class="hintCls">
                        Shown next to the status to the owner and the mentors.
                    </p>
                    <p
                        v-if="blockedError"
                        class="mt-1 text-xs text-destructive"
                        role="alert"
                    >
                        {{ blockedError }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            for="skill-desc"
                            class="mb-1 block text-sm font-medium"
                            >Description</label
                        >
                        <textarea
                            id="skill-desc"
                            v-model="localForm.description"
                            rows="3"
                            :maxlength="DESCRIPTION_MAX"
                            :class="fieldCls"
                            placeholder="What the skill is about"
                        ></textarea>
                        <p :class="counterCls">
                            {{ (localForm.description ?? '').length }} /
                            {{ DESCRIPTION_MAX }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="skill-why"
                            class="mb-1 block text-sm font-medium"
                            >Why it matters</label
                        >
                        <textarea
                            id="skill-why"
                            v-model="localForm.why"
                            rows="3"
                            :maxlength="WHY_MAX"
                            :class="fieldCls"
                            placeholder="What it gives you and the team"
                            data-test="skill-why"
                        ></textarea>
                        <p :class="counterCls">
                            {{ (localForm.why ?? '').length }} / {{ WHY_MAX }}
                        </p>
                    </div>
                </div>

                <div>
                    <div class="mb-1 text-sm font-medium">Win Criteria</div>
                    <TemplateCriteriaEditor
                        v-model="criteria"
                        :before-remove="beforeRemoveCriterion"
                    />
                    <p :class="hintCls">
                        Every filled criterion is saved. Progress entries are
                        added by clicking a criterion in the skills table.
                    </p>
                </div>

                <p
                    v-if="formError"
                    class="text-sm text-destructive"
                    role="alert"
                    data-test="skill-form-error"
                >
                    {{ formError }}
                </p>
            </div>

            <div
                class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background px-6 py-4 sm:rounded-b-lg"
            >
                <button
                    class="rounded-md border px-4 py-2 text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="props.saving"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="props.saving || nameTaken"
                    :aria-busy="props.saving"
                    data-test="modal-save"
                    @click="save"
                >
                    <SavingLabel :saving="!!props.saving">{{
                        isEdit ? 'Save' : 'Add Skill'
                    }}</SavingLabel>
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
            <DiscardChangesDialog
                :open="!!removeAsk"
                title="Remove criterion?"
                :description="removeAsk?.text"
                confirm-label="Remove"
                @update:open="(v) => !v && answerRemove(false)"
                @discard="answerRemove(true)"
            />
        </DialogScrollContent>
    </Dialog>
</template>
