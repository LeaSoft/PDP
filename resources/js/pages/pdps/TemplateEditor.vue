<script setup lang="ts">
// Create / Edit Skill Template (moderators), a page of its own: the title and
// description, then the skills (name, description, why it matters, win criteria
// with links), reordered by dragging. Each skill needs a name and a criterion;
// the problems are shown next to the fields. Leaving with changes asks first.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import TemplateCriteriaEditor from '@/components/pdps/TemplateCriteriaEditor.vue';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { usePageLeaveGuard } from '@/composables/usePageLeaveGuard';
import AppLayout from '@/layouts/AppLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import {
    criteriaFromEditor,
    criteriaToEditor,
    WHY_MAX,
    type EditorCriterion,
} from '@/utils/templateSkill';
import { Head } from '@inertiajs/vue3';
import { GripVertical, Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';

const props = defineProps<{
    /** null: a new template */
    template: {
        key: string;
        title: string;
        description: string;
        skills: {
            key: string | null;
            skill: string;
            description: string;
            why: string;
            criteria: string | null;
        }[];
    } | null;
}>();

const TITLE_MAX = 255;
const TEXT_MAX = 1000;
const NO_CRITERIA = 'Add at least one win criterion';
const BACK = { label: 'Skill Templates', href: '/pdps/templates' };

interface FormSkill {
    /** Local id for the list (the template key may be missing or repeated) */
    uid: number;
    key: string | null;
    skill: string;
    description: string;
    why: string;
    criteria: EditorCriterion[];
}

let uid = 0;
const newSkill = (): FormSkill => ({
    uid: ++uid,
    key: null,
    skill: '',
    description: '',
    why: '',
    criteria: [{ text: '', links: [] }],
});

const isNew = props.template === null;
const form = ref({
    title: props.template?.title ?? '',
    description: props.template?.description ?? '',
    skills: props.template
        ? props.template.skills.map((s) => ({
              uid: ++uid,
              key: s.key,
              skill: s.skill,
              description: s.description,
              why: s.why,
              criteria: criteriaToEditor(s.criteria),
          }))
        : [newSkill()],
});

// Unsaved changes: anything but the uids
const snapshot = () =>
    JSON.stringify(form.value, (k, v) => (k === 'uid' ? undefined : v));
const baseline = snapshot();
const isDirty = () => snapshot() !== baseline;
const leaveGuard = usePageLeaveGuard(isDirty, BACK.href);

// Problems are shown once Save was pressed, then follow the typing
const tried = ref(false);
type SkillErrors = {
    skill?: string;
    description?: string;
    why?: string;
    criteria?: string;
};
const errors = computed(() => {
    const out: { title?: string; description?: string; skills: SkillErrors[] } =
        { skills: [] };
    const f = form.value;
    if (!f.title.trim()) out.title = 'Enter the template title';
    else if (f.title.trim().length > TITLE_MAX)
        out.title = `At most ${TITLE_MAX} characters`;
    if (f.description.length > TEXT_MAX)
        out.description = `At most ${TEXT_MAX} characters`;
    f.skills.forEach((s, i) => {
        const e: SkillErrors = {};
        const label = s.skill.trim() || `Skill ${i + 1}`;
        if (!s.skill.trim())
            e.skill = 'Enter the skill name or remove this item';
        else if (s.skill.trim().length > TITLE_MAX)
            e.skill = `At most ${TITLE_MAX} characters`;
        if (s.description.length > TEXT_MAX)
            e.description = `At most ${TEXT_MAX} characters`;
        if (s.why.length > WHY_MAX) e.why = `At most ${WHY_MAX} characters`;
        const { json, error } = criteriaFromEditor(s.criteria, label);
        if (error) e.criteria = error.replace(`${label}: `, '');
        else if (!json) e.criteria = NO_CRITERIA;
        out.skills[i] = e;
    });
    return out;
});
const skillsError = computed(() =>
    form.value.skills.length ? '' : 'Add at least one skill',
);
const hasErrors = computed(
    () =>
        !!errors.value.title ||
        !!errors.value.description ||
        !!skillsError.value ||
        errors.value.skills.some((e) => Object.keys(e).length > 0),
);
const show = (msg?: string) => (tried.value ? msg : undefined);

const skillsList = ref<HTMLElement | null>(null);
async function addSkill() {
    form.value.skills.push(newSkill());
    await nextTick();
    const items =
        skillsList.value?.querySelectorAll<HTMLElement>('[data-skill]');
    const last = items?.[items.length - 1];
    last?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    last?.querySelector<HTMLInputElement>('[data-skill-name]')?.focus({
        preventScroll: true,
    });
}
function removeSkill(i: number) {
    form.value.skills.splice(i, 1);
}

const saving = ref(false);
async function save() {
    if (saving.value) return;
    tried.value = true;
    if (hasErrors.value) {
        await nextTick();
        // The first field or message with a problem, in page order
        const bad = document.querySelector<HTMLElement>(
            '[aria-invalid="true"], [data-field-error]',
        );
        bad?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        bad?.focus({ preventScroll: true });
        return;
    }
    const f = form.value;
    const body = {
        version: 1,
        pdp: {
            title: f.title.trim(),
            description: f.description.trim(),
            priority: 'Medium',
            eta: null,
            status: 'Planned',
        },
        skills: f.skills.map((s, idx) => ({
            ...(s.key ? { key: s.key } : {}),
            skill: s.skill.trim(),
            description: s.description.trim() || null,
            why: s.why.trim() || null,
            criteria: criteriaFromEditor(s.criteria, s.skill).json,
            priority: 'Medium',
            eta: null,
            status: 'Planned',
            order_column: idx,
        })),
    };
    saving.value = true;
    try {
        const res = await fetchJson(
            isNew
                ? '/pdps/templates.json'
                : `/pdps/templates/${encodeURIComponent(props.template!.key)}.json`,
            { method: isNew ? 'POST' : 'PUT', body: JSON.stringify(body) },
        );
        notifySuccess(isNew ? 'Template created' : 'Template saved');
        const key = isNew ? res?.key : props.template!.key;
        leaveGuard.leave(
            key ? `/pdps/templates/${encodeURIComponent(key)}` : BACK.href,
            { replace: true },
        );
    } catch (e: unknown) {
        notifyError(
            (isNew
                ? 'Couldn’t create the template: '
                : 'Couldn’t save the template: ') +
                jsonErrorMessage(e, 'Error'),
        );
    } finally {
        saving.value = false;
    }
}

const inputCls =
    'w-full rounded-md border bg-transparent px-3 py-2 text-sm aria-[invalid=true]:border-destructive';
const counter = (n: number, max: number) => ({
    text: `${n} / ${max}`,
    over: n > max,
});
</script>

<template>
    <Head :title="isNew ? 'Create Skill Template' : 'Edit Skill Template'" />
    <AppLayout
        :title="isNew ? 'Create Skill Template' : 'Edit Skill Template'"
        :description="
            isNew
                ? 'Fill in the template and its skills. Each skill needs a name and at least one win criterion.'
                : 'Changes also reach the open PDPs made from this template; skills changed there by hand stay as they are.'
        "
        :back="BACK"
    >
        <!-- Not a <form>: Enter in a criterion must not save the template -->
        <div class="space-y-5 p-4 md:p-6">
            <!-- Title and description -->
            <section class="space-y-4 rounded-xl border p-5">
                <div>
                    <label
                        for="tpl-title"
                        class="mb-1 block text-sm font-semibold"
                        >Template title
                        <span class="text-destructive" aria-hidden="true"
                            >*</span
                        ></label
                    >
                    <input
                        id="tpl-title"
                        v-model="form.title"
                        type="text"
                        :maxlength="TITLE_MAX"
                        :class="inputCls"
                        :aria-invalid="!!show(errors.title)"
                        aria-describedby="tpl-title-error"
                        aria-required="true"
                        data-test="tpl-title"
                    />
                    <div class="mt-1 flex justify-between gap-2 text-xs">
                        <span
                            id="tpl-title-error"
                            class="text-destructive"
                            :role="show(errors.title) ? 'alert' : undefined"
                            >{{ show(errors.title) }}</span
                        >
                        <span class="text-muted-foreground tabular-nums">{{
                            counter(form.title.length, TITLE_MAX).text
                        }}</span>
                    </div>
                </div>
                <div>
                    <label
                        for="tpl-description"
                        class="mb-1 block text-sm font-semibold"
                        >Description</label
                    >
                    <textarea
                        id="tpl-description"
                        v-model="form.description"
                        rows="3"
                        :class="inputCls"
                        :aria-invalid="!!show(errors.description)"
                        aria-describedby="tpl-description-error"
                        placeholder="What the template is for and who it suits"
                    ></textarea>
                    <div class="mt-1 flex justify-between gap-2 text-xs">
                        <span
                            id="tpl-description-error"
                            class="text-destructive"
                            >{{ show(errors.description) }}</span
                        >
                        <span
                            class="tabular-nums"
                            :class="
                                counter(form.description.length, TEXT_MAX).over
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            >{{
                                counter(form.description.length, TEXT_MAX).text
                            }}</span
                        >
                    </div>
                </div>
            </section>

            <!-- Skills -->
            <section
                class="rounded-xl border p-5"
                aria-labelledby="tpl-skills-title"
            >
                <h2 id="tpl-skills-title" class="mb-3 text-base font-semibold">
                    Skill items
                </h2>
                <p
                    v-if="show(skillsError)"
                    class="mb-3 text-sm text-destructive"
                    role="alert"
                    tabindex="-1"
                    data-field-error
                >
                    {{ skillsError }}
                </p>
                <div ref="skillsList">
                    <VueDraggable
                        v-model="form.skills"
                        handle=".drag-handle"
                        :animation="150"
                        class="space-y-3"
                    >
                        <div
                            v-for="(s, i) in form.skills"
                            :key="s.uid"
                            data-skill
                            class="rounded-lg border bg-muted/20 p-4"
                            :data-test="`tpl-skill-${i + 1}`"
                        >
                            <div class="mb-2 flex items-center justify-between">
                                <div
                                    class="flex items-center gap-2 text-sm font-semibold"
                                >
                                    <button
                                        type="button"
                                        class="drag-handle grid size-6 cursor-grab place-items-center rounded text-muted-foreground hover:bg-muted active:cursor-grabbing"
                                        :aria-label="`Drag to reorder skill ${i + 1}`"
                                        title="Drag to reorder"
                                    >
                                        <GripVertical class="size-4" />
                                    </button>
                                    Skill {{ i + 1 }}
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm text-destructive hover:bg-destructive/10"
                                    :aria-label="`Remove skill ${i + 1}`"
                                    @click="removeSkill(i)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Remove
                                </button>
                            </div>

                            <label
                                :for="`tpl-skill-${s.uid}`"
                                class="mb-1 block text-sm font-semibold"
                                >Skill
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                ></label
                            >
                            <input
                                :id="`tpl-skill-${s.uid}`"
                                v-model="s.skill"
                                data-skill-name
                                type="text"
                                :maxlength="TITLE_MAX"
                                :class="inputCls"
                                :aria-invalid="!!show(errors.skills[i]?.skill)"
                                :aria-describedby="`tpl-skill-${s.uid}-error`"
                                aria-required="true"
                                placeholder="e.g. Risk-Based Regression"
                            />
                            <div
                                class="mt-1 flex justify-between gap-2 text-xs"
                            >
                                <span
                                    :id="`tpl-skill-${s.uid}-error`"
                                    class="text-destructive"
                                    >{{ show(errors.skills[i]?.skill) }}</span
                                >
                                <span
                                    class="text-muted-foreground tabular-nums"
                                    >{{
                                        counter(s.skill.length, TITLE_MAX).text
                                    }}</span
                                >
                            </div>

                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                <div>
                                    <label
                                        :for="`tpl-desc-${s.uid}`"
                                        class="mb-1 block text-sm font-semibold"
                                        >Description</label
                                    >
                                    <textarea
                                        :id="`tpl-desc-${s.uid}`"
                                        v-model="s.description"
                                        rows="3"
                                        :class="inputCls"
                                        :aria-invalid="
                                            !!show(
                                                errors.skills[i]?.description,
                                            )
                                        "
                                        placeholder="What the skill is: what the person does and how"
                                    ></textarea>
                                    <div
                                        class="mt-1 flex justify-between gap-2 text-xs"
                                    >
                                        <span class="text-destructive">{{
                                            show(errors.skills[i]?.description)
                                        }}</span>
                                        <span
                                            class="tabular-nums"
                                            :class="
                                                counter(
                                                    s.description.length,
                                                    TEXT_MAX,
                                                ).over
                                                    ? 'text-destructive'
                                                    : 'text-muted-foreground'
                                            "
                                            >{{
                                                counter(
                                                    s.description.length,
                                                    TEXT_MAX,
                                                ).text
                                            }}</span
                                        >
                                    </div>
                                </div>
                                <div>
                                    <label
                                        :for="`tpl-why-${s.uid}`"
                                        class="mb-1 block text-sm font-semibold"
                                        >Why it matters</label
                                    >
                                    <textarea
                                        :id="`tpl-why-${s.uid}`"
                                        v-model="s.why"
                                        rows="3"
                                        :class="inputCls"
                                        :aria-invalid="
                                            !!show(errors.skills[i]?.why)
                                        "
                                        placeholder="Why to master it: what it gives the person, the team or the client"
                                    ></textarea>
                                    <div
                                        class="mt-1 flex justify-between gap-2 text-xs"
                                    >
                                        <span class="text-destructive">{{
                                            show(errors.skills[i]?.why)
                                        }}</span>
                                        <span
                                            class="tabular-nums"
                                            :class="
                                                counter(s.why.length, WHY_MAX)
                                                    .over
                                                    ? 'text-destructive'
                                                    : 'text-muted-foreground'
                                            "
                                            >{{
                                                counter(s.why.length, WHY_MAX)
                                                    .text
                                            }}</span
                                        >
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <div class="mb-1 text-sm font-semibold">
                                    Win Criteria
                                    <span
                                        class="text-destructive"
                                        aria-hidden="true"
                                        >*</span
                                    >
                                </div>
                                <TemplateCriteriaEditor
                                    v-model="s.criteria"
                                    :error="show(errors.skills[i]?.criteria)"
                                    :mark-empty="
                                        errors.skills[i]?.criteria ===
                                        NO_CRITERIA
                                    "
                                    :error-id="`tpl-crit-${s.uid}-error`"
                                />
                            </div>
                        </div>
                    </VueDraggable>
                </div>
                <button
                    type="button"
                    class="mt-3 inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm hover:bg-muted"
                    data-test="tpl-add-skill"
                    @click="addSkill"
                >
                    <Plus class="size-4" aria-hidden="true" /> Add skill
                </button>
            </section>

            <div class="flex flex-wrap justify-end gap-2">
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 text-sm hover:bg-muted disabled:opacity-50"
                    :disabled="saving"
                    @click="leaveGuard.goTo(BACK.href)"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:opacity-60"
                    :disabled="saving"
                    :aria-busy="saving"
                    data-test="tpl-save"
                    @click="save"
                >
                    <SavingLabel :saving="saving">{{
                        isNew ? 'Create Template' : 'Save'
                    }}</SavingLabel>
                </button>
            </div>
        </div>

        <DiscardChangesDialog
            v-model:open="leaveGuard.discardOpen.value"
            @discard="leaveGuard.discard()"
        />
    </AppLayout>
</template>
