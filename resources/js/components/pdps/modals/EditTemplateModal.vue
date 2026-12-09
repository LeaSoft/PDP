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
    criteriaToEditor,
    WHY_MAX,
    type EditorCriterion,
} from '@/utils/templateSkill';
import { GripVertical } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';

const props = defineProps<{
    open: boolean;
    templateKey: string | null;
}>();
const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'saved'): void;
}>();

interface EditSkill {
    key?: string;
    skill: string;
    description?: string;
    why: string;
    criteria: EditorCriterion[];
    order_column?: number;
}

const editSkillsContainer = ref<HTMLDivElement | null>(null);
const scrollableBody = ref<HTMLDivElement | null>(null);
const modalWrapper = ref<HTMLDivElement | null>(null);
let scrollRaf: number | null = null;
let scrollSpeed = 0;

function setAutoScroll(speed: number) {
    scrollSpeed = speed;
    if (scrollRaf !== null) return;
    const step = () => {
        if (scrollSpeed !== 0 && scrollableBody.value) {
            scrollableBody.value.scrollTop += scrollSpeed;
        }
        if (scrollSpeed !== 0) {
            scrollRaf = requestAnimationFrame(step);
        } else {
            scrollRaf = null;
        }
    };
    scrollRaf = requestAnimationFrame(step);
}

function stopAutoScroll() {
    scrollSpeed = 0;
    if (scrollRaf !== null) {
        cancelAnimationFrame(scrollRaf);
        scrollRaf = null;
    }
}

function onDragPointerMove(e: PointerEvent) {
    if (!modalWrapper.value) return;
    const rect = modalWrapper.value.getBoundingClientRect();
    const ZONE = 80;

    if (e.clientY < rect.top + ZONE) {
        const ratio = Math.max(0, 1 - (e.clientY - rect.top) / ZONE);
        setAutoScroll(-Math.ceil(ratio * 15));
    } else if (e.clientY > rect.bottom - ZONE) {
        const ratio = Math.max(0, 1 - (rect.bottom - e.clientY) / ZONE);
        setAutoScroll(Math.ceil(ratio * 15));
    } else {
        stopAutoScroll();
    }
}

function onDragStart() {
    document.addEventListener('pointermove', onDragPointerMove);
}

function onDragEnd() {
    stopAutoScroll();
    document.removeEventListener('pointermove', onDragPointerMove);
    recalcEditOrder();
}

const editTemplate = ref<{
    title: string;
    description: string;
    skills: EditSkill[];
}>({ title: '', description: '', skills: [] });

// Save stays off until this template has loaded; an older, slower response
// (another template, or a closed modal) is ignored.
const loadState = ref<'loading' | 'ready' | 'failed'>('loading');
let loadSeq = 0;

async function loadTemplate(key: string) {
    const seq = ++loadSeq;
    loadState.value = 'loading';
    try {
        const data = await fetchJson(
            `/pdps/templates/${encodeURIComponent(key)}.json`,
        );
        if (seq !== loadSeq || !props.open || props.templateKey !== key) return;
        const payload = data?.data || {};
        const p = payload.pdp || {};
        const skills: any[] = payload.skills || [];
        editTemplate.value = {
            title: String(p.title || data.title || ''),
            description: p.description || data.description || '',
            skills: skills.map((s, idx) => {
                return {
                    key: s.key,
                    skill: s.skill || `Skill ${idx + 1}`,
                    description: s.description || '',
                    why: s.why || '',
                    criteria: criteriaToEditor(s.criteria),
                    order_column:
                        typeof s.order_column === 'number'
                            ? s.order_column
                            : idx,
                };
            }),
        };
        guard.markClean();
        loadState.value = 'ready';
    } catch (e: any) {
        if (seq !== loadSeq) return;
        loadState.value = 'failed';
        notifyError(
            'Failed to load template for edit: ' + (e?.message || 'Error'),
        );
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen && props.templateKey) {
            // Start empty: no discarded edits or another template's data
            editTemplate.value = { title: '', description: '', skills: [] };
            guard.markClean();
            loadTemplate(props.templateKey);
        } else if (!isOpen) {
            loadSeq++;
        }
    },
);

function recalcEditOrder() {
    editTemplate.value.skills.forEach((s, idx) => {
        s.order_column = idx;
    });
}

async function addEditSkillRow() {
    editTemplate.value.skills.push({
        skill: '',
        description: '',
        why: '',
        criteria: [{ text: '', links: [] }],
        order_column: editTemplate.value.skills.length,
    });
    await nextTick();
    editSkillsContainer.value?.lastElementChild?.scrollIntoView({
        behavior: 'smooth',
    });
}

function removeEditSkillRow(i: number) {
    editTemplate.value.skills.splice(i, 1);
    recalcEditOrder();
}

const saving = ref(false);

const guard = useDiscardGuard({
    open: () => props.open,
    snapshot: () => editTemplate.value,
    saving: () => saving.value,
    close: () => emit('update:open', false),
});

async function saveEdit() {
    if (!props.templateKey || saving.value || loadState.value !== 'ready')
        return;
    const title = editTemplate.value.title.trim();
    if (!title) {
        notifyError('Please enter template title');
        return;
    }
    let problem = '';
    const skillsPayload = editTemplate.value.skills.map((s, idx) => {
        const name = s.skill.trim() || `Skill ${idx + 1}`;
        const { json, error } = criteriaFromEditor(s.criteria, name);
        if (error && !problem) problem = error;
        return {
            key: s.key,
            skill: name,
            description: s.description || null,
            why: s.why.trim() || null,
            criteria: json,
            priority: 'Medium',
            eta: null,
            status: 'Planned',
            order_column:
                typeof s.order_column === 'number' ? s.order_column : idx,
        };
    });
    if (problem) {
        notifyError(problem);
        return;
    }
    saving.value = true;
    try {
        await fetchJson(
            `/pdps/templates/${encodeURIComponent(props.templateKey)}.json`,
            {
                method: 'PUT',
                body: JSON.stringify({
                    version: 1,
                    pdp: {
                        title,
                        description: editTemplate.value.description || '',
                        priority: 'Medium',
                        eta: null,
                        status: 'Planned',
                    },
                    skills: skillsPayload,
                }),
            },
        );
        notifySuccess('Template updated');
        emit('update:open', false);
        emit('saved');
    } catch (e: any) {
        notifyError('Failed to update template: ' + (e?.message || 'Error'));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogContent class="flex max-h-[85vh] max-w-3xl flex-col gap-0 p-0">
            <div ref="modalWrapper" class="flex min-h-0 flex-1 flex-col">
                <div
                    class="sticky top-0 z-10 flex items-center rounded-t-lg border-b bg-background px-6 py-4 pr-14"
                >
                    <DialogTitle class="text-base font-semibold"
                        >Edit Skill Template</DialogTitle
                    >
                </div>

                <div ref="scrollableBody" class="flex-1 overflow-y-auto">
                    <p
                        v-if="loadState === 'loading'"
                        class="px-6 pt-4 text-sm text-muted-foreground"
                        data-test="template-loading"
                    >
                        Loading…
                    </p>
                    <p
                        v-else-if="loadState === 'failed'"
                        class="px-6 pt-4 text-sm text-destructive"
                    >
                        Couldn’t load this template. Close the window and try
                        again.
                    </p>
                    <div
                        v-show="loadState === 'ready'"
                        class="space-y-4 px-6 py-4"
                    >
                        <div>
                            <label class="mb-1 block text-xs font-medium"
                                >Template title</label
                            >
                            <input
                                v-model="editTemplate.title"
                                type="text"
                                class="w-full rounded-md border px-3 py-2 text-sm"
                                placeholder="Template title"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium"
                                >Description</label
                            >
                            <textarea
                                v-model="editTemplate.description"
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
                                v-if="editTemplate.skills.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                No skills yet. Add the first one.
                            </div>
                            <div ref="editSkillsContainer">
                                <VueDraggable
                                    v-model="editTemplate.skills"
                                    handle=".drag-handle"
                                    :animation="150"
                                    @start="onDragStart"
                                    @end="onDragEnd"
                                >
                                    <div
                                        v-for="(s, i) in editTemplate.skills"
                                        :key="s.key || i"
                                        class="mb-3 rounded-md border p-3"
                                    >
                                        <div
                                            class="mb-2 flex items-start gap-2"
                                        >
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
                                            <div
                                                class="mb-1 text-xs font-medium"
                                            >
                                                Win Criteria
                                            </div>
                                            <TemplateCriteriaEditor
                                                v-model="s.criteria"
                                            />
                                        </div>
                                        <div class="mt-2 flex justify-end pl-6">
                                            <button
                                                class="rounded-md border px-2 py-1 text-xs text-destructive hover:bg-destructive hover:text-destructive-foreground"
                                                @click="removeEditSkillRow(i)"
                                            >
                                                Remove
                                            </button>
                                        </div>
                                    </div>
                                </VueDraggable>
                                <div class="mt-2 flex justify-center">
                                    <button
                                        class="rounded-md border px-3 py-1.5 text-xs hover:bg-muted"
                                        @click="addEditSkillRow"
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
                        :disabled="saving || loadState !== 'ready'"
                        :aria-busy="saving"
                        data-test="modal-save"
                        @click="saveEdit"
                    >
                        <SavingLabel :saving="saving">Save</SavingLabel>
                    </button>
                </div>
                <DiscardChangesDialog
                    v-model:open="guard.confirmOpen.value"
                    @discard="guard.discard()"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
