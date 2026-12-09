<script setup lang="ts">
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import TemplateCriteriaEditor from '@/components/pdps/TemplateCriteriaEditor.vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { fetchJson } from '@/lib/csrf';
import {
    criteriaFromEditor,
    WHY_MAX,
    type EditorCriterion,
} from '@/utils/templateSkill';
import { GripVertical } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'saved'): void;
}>();

interface NewSkill {
    skill: string;
    description?: string;
    why: string;
    criteria: EditorCriterion[];
}

const skillsContainer = ref<HTMLDivElement | null>(null);
const newTemplate = ref<{
    title: string;
    description: string;
    skills: NewSkill[];
}>({ title: '', description: '', skills: [] });

const saving = ref(false);

function reset() {
    newTemplate.value = { title: '', description: '', skills: [] };
}

const guard = useDiscardGuard({
    open: () => props.open,
    snapshot: () => newTemplate.value,
    saving: () => saving.value,
    close: () => emit('update:open', false),
});

// Every open starts with an empty form (reset here, not while the modal fades out)
watch(
    () => props.open,
    (v) => {
        if (v) {
            reset();
            guard.markClean();
        }
    },
);

async function addSkillRow() {
    newTemplate.value.skills.push({
        skill: '',
        description: '',
        why: '',
        criteria: [{ text: '', links: [] }],
    });
    await nextTick();
    skillsContainer.value?.lastElementChild?.scrollIntoView({
        behavior: 'smooth',
    });
}

function removeSkillRow(i: number) {
    newTemplate.value.skills.splice(i, 1);
}

async function createTemplate() {
    if (saving.value) return;
    const title = newTemplate.value.title.trim();
    if (!title) {
        notifyError('Please enter template title');
        return;
    }
    let problem = '';
    const skillsPayload = newTemplate.value.skills.map((s, idx) => {
        const name = s.skill.trim() || `Skill ${idx + 1}`;
        const { json, error } = criteriaFromEditor(s.criteria, name);
        if (error && !problem) problem = error;
        return {
            skill: name,
            description: s.description || null,
            why: s.why.trim() || null,
            criteria: json,
            priority: 'Medium',
            eta: null,
            status: 'Planned',
            order_column: idx,
        };
    });
    if (problem) {
        notifyError(problem);
        return;
    }
    saving.value = true;
    try {
        await fetchJson('/pdps/templates.json', {
            method: 'POST',
            body: JSON.stringify({
                version: 1,
                pdp: {
                    title,
                    description: newTemplate.value.description || '',
                    priority: 'Medium',
                    eta: null,
                    status: 'Planned',
                },
                skills: skillsPayload,
            }),
        });
        notifySuccess('Template created');
        emit('update:open', false);
        emit('saved');
    } catch (e: any) {
        notifyError('Failed to create template: ' + (e?.message || 'Error'));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogContent class="flex max-h-[85vh] max-w-3xl flex-col gap-0 p-0">
            <div
                class="flex items-center rounded-t-lg border-b bg-background px-6 py-4 pr-14"
            >
                <DialogTitle class="text-base font-semibold"
                    >Create Skill Template</DialogTitle
                >
            </div>

            <div class="flex-1 overflow-y-auto">
                <div class="space-y-4 px-6 py-4">
                    <div>
                        <label class="mb-1 block text-xs font-medium"
                            >Template title</label
                        >
                        <input
                            v-model="newTemplate.title"
                            type="text"
                            class="w-full rounded-md border px-3 py-2 text-sm"
                            placeholder="e.g. Frontend Intern PDP"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium"
                            >Description</label
                        >
                        <textarea
                            v-model="newTemplate.description"
                            rows="2"
                            class="w-full rounded-md border px-3 py-2 text-sm"
                            placeholder="Optional short description"
                        ></textarea>
                    </div>

                    <div>
                        <label class="mb-2 block text-xs font-semibold"
                            >Skill items</label
                        >
                        <div
                            v-if="newTemplate.skills.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            No skills yet. Add the first one.
                        </div>
                        <div ref="skillsContainer">
                            <VueDraggable
                                v-model="newTemplate.skills"
                                handle=".drag-handle"
                                :animation="150"
                            >
                                <div
                                    v-for="(s, i) in newTemplate.skills"
                                    :key="i"
                                    class="mb-3 rounded-md border p-3"
                                >
                                    <div class="mb-2 flex items-start gap-2">
                                        <GripVertical
                                            class="drag-handle mt-1 size-4 shrink-0 cursor-grab text-muted-foreground select-none active:cursor-grabbing"
                                        />
                                        <div
                                            class="grid min-w-0 flex-1 grid-cols-1 gap-2 md:grid-cols-2"
                                        >
                                            <div>
                                                <label
                                                    class="mb-1 block text-xs font-medium"
                                                    >Skill</label
                                                >
                                                <input
                                                    v-model="s.skill"
                                                    type="text"
                                                    class="w-full rounded-md border px-3 py-2 text-sm"
                                                    placeholder="e.g. Vue Basics"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="mb-1 block text-xs font-medium"
                                                    >Description</label
                                                >
                                                <input
                                                    v-model="s.description"
                                                    type="text"
                                                    class="w-full rounded-md border px-3 py-2 text-sm"
                                                    placeholder="Optional"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="pl-6">
                                        <label
                                            class="mb-1 block text-xs font-medium"
                                            >Why it matters</label
                                        >
                                        <textarea
                                            v-model="s.why"
                                            rows="2"
                                            :maxlength="WHY_MAX"
                                            class="w-full rounded-md border px-3 py-2 text-sm"
                                            placeholder="Why to master it: what it gives the person, the team or the client"
                                        ></textarea>
                                    </div>
                                    <div class="mt-2 pl-6">
                                        <div class="mb-1 text-xs font-medium">
                                            Win Criteria
                                        </div>
                                        <TemplateCriteriaEditor
                                            v-model="s.criteria"
                                        />
                                    </div>
                                    <div class="mt-2 flex justify-end pl-6">
                                        <button
                                            class="rounded-md border px-2 py-1 text-xs text-destructive hover:bg-destructive hover:text-destructive-foreground"
                                            @click="removeSkillRow(i)"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </VueDraggable>
                            <div class="mt-2 flex justify-center">
                                <button
                                    class="rounded-md border px-3 py-1.5 text-xs hover:bg-muted"
                                    @click="addSkillRow"
                                >
                                    + Add skill
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="flex justify-end gap-2 rounded-b-lg border-t bg-background px-6 py-4"
            >
                <button
                    class="rounded-md border px-3 py-2 text-xs hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="saving"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    class="rounded-md bg-primary px-3 py-2 text-xs font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="saving"
                    :aria-busy="saving"
                    data-test="modal-save"
                    @click="createTemplate"
                >
                    <SavingLabel :saving="saving">Create</SavingLabel>
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogContent>
    </Dialog>
</template>
