<script setup lang="ts">
import AssignTemplateModal from '@/components/pdps/modals/AssignTemplateModal.vue';
import CreateTemplateModal from '@/components/pdps/modals/CreateTemplateModal.vue';
import EditTemplateModal from '@/components/pdps/modals/EditTemplateModal.vue';
import { confirmDialog } from '@/composables/useConfirm';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AppLayout from '@/layouts/AppLayout.vue';
import { fetchJson } from '@/lib/csrf';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

interface TemplateItem {
    key: string;
    title: string;
    description?: string;
    priority: 'Low' | 'Medium' | 'High';
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    skills_count: number;
}

const templates = ref<TemplateItem[]>([]);
const loading = ref(false);

const page = usePage<{ auth: { user: { is_moderator: boolean } } }>();
const isModerator = computed(() =>
    Boolean(page.props.auth?.user?.is_moderator),
);

// Modal state
const showCreateModal = ref(false);
const showEditModal = ref(false);
const editingKey = ref<string | null>(null);
const showAssignModal = ref(false);
const assignTemplateKey = ref<string | null>(null);

function openEdit(key: string) {
    editingKey.value = key;
    showEditModal.value = true;
}

function onEditModalUpdate(v: boolean) {
    showEditModal.value = v;
    if (!v) editingKey.value = null;
}

function openAssignModal(key: string) {
    assignTemplateKey.value = key;
    showAssignModal.value = true;
}

function onAssignModalUpdate(v: boolean) {
    showAssignModal.value = v;
    if (!v) assignTemplateKey.value = null;
}

async function onDeleteTemplate(t: TemplateItem) {
    const ok = await confirmDialog(
        `“${t.title}” is deleted, and so are its skills in all PDPs (except those changed by hand). This can’t be undone.`,
        {
            title: 'Delete template?',
            confirmLabel: 'Delete',
            danger: true,
        },
    );
    if (!ok) return;
    const key = t.key;
    try {
        await fetchJson(`/pdps/templates/${encodeURIComponent(key)}.json`, {
            method: 'DELETE',
        });
        notifySuccess('Template deleted');
        await loadTemplates();
    } catch (e: any) {
        notifyError('Failed to delete template: ' + (e?.message || 'Error'));
    }
}

async function loadTemplates() {
    loading.value = true;
    try {
        templates.value = await fetchJson('/pdps/templates.json');
        loading.value = false;
        await nextTick();
        measure();
    } catch (e: any) {
        notifyError('Failed to load templates: ' + (e?.message || 'Error'));
    } finally {
        loading.value = false;
    }
}

onMounted(loadTemplates);

// A long description is clamped to 6 lines; "Read more" (shown only when the text
// is cut off, measured after render and on resize) opens it in the card
const expanded = ref<string[]>([]);
const clamped = ref<string[]>([]);
const descEls = new Map<string, HTMLElement>();
const setDescEl = (key: string, el: unknown) => {
    if (el instanceof HTMLElement) descEls.set(key, el);
    else descEls.delete(key);
};
function measure() {
    clamped.value = [...descEls]
        .filter(
            ([key, el]) =>
                !expanded.value.includes(key) &&
                el.scrollHeight > el.clientHeight + 1,
        )
        .map(([key]) => key);
}
onMounted(() => window.addEventListener('resize', measure));
onBeforeUnmount(() => window.removeEventListener('resize', measure));
const toggleExpanded = (key: string) => {
    expanded.value = expanded.value.includes(key)
        ? expanded.value.filter((k) => k !== key)
        : [...expanded.value, key];
    // Folded again: is it still cut off?
    nextTick(measure);
};
const templateHref = (key: string) =>
    `/pdps/templates/${encodeURIComponent(key)}`;
const skillsText = (n: number) => `${n} ${n === 1 ? 'skill' : 'skills'}`;
</script>

<template>
    <Head title="Skill Templates" />
    <AppLayout
        title="Skill Templates"
        description="Ready-made sets of skills. Add a template to your PDP, or create, edit and delete templates."
    >
        <div class="flex flex-col gap-4 p-4 md:p-6">
            <div v-if="isModerator" class="flex justify-end">
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground shadow-sm hover:opacity-90"
                    @click="showCreateModal = true"
                >
                    <Plus class="size-4" aria-hidden="true" /> Create Skill
                    Template
                </button>
            </div>

            <div v-if="loading" class="text-sm text-muted-foreground">
                Loading…
            </div>
            <template v-else>
                <ul
                    v-if="templates.length"
                    data-tour="templates"
                    class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                >
                    <li
                        v-for="t in templates"
                        :key="t.key"
                        class="flex flex-col rounded-xl border bg-card p-4"
                        :data-test="`template-${t.key}`"
                    >
                        <div class="flex-1">
                            <Link
                                :href="templateHref(t.key)"
                                class="font-semibold hover:text-primary hover:underline"
                                >{{ t.title }}</Link
                            >
                            <div class="mt-1.5">
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                                >
                                    {{ skillsText(t.skills_count) }}
                                </span>
                            </div>
                            <template v-if="t.description">
                                <p
                                    :id="`tpl-desc-${t.key}`"
                                    :ref="(el) => setDescEl(t.key, el)"
                                    class="mt-2 text-sm whitespace-pre-line text-muted-foreground"
                                    :class="
                                        expanded.includes(t.key)
                                            ? ''
                                            : 'line-clamp-6'
                                    "
                                >
                                    {{ t.description }}
                                </p>
                                <button
                                    v-if="
                                        clamped.includes(t.key) ||
                                        expanded.includes(t.key)
                                    "
                                    type="button"
                                    class="mt-1 text-sm font-medium text-primary hover:underline"
                                    :aria-expanded="expanded.includes(t.key)"
                                    :aria-controls="`tpl-desc-${t.key}`"
                                    @click="toggleExpanded(t.key)"
                                >
                                    {{
                                        expanded.includes(t.key)
                                            ? 'Show less'
                                            : 'Read more'
                                    }}
                                </button>
                            </template>
                        </div>

                        <div
                            class="mt-4 flex items-center justify-between gap-2 border-t pt-3"
                        >
                            <div class="flex items-center gap-1">
                                <button
                                    v-if="isModerator"
                                    type="button"
                                    class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    :aria-label="`Edit ${t.title}`"
                                    title="Edit template"
                                    @click="openEdit(t.key)"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="isModerator"
                                    type="button"
                                    class="grid size-8 place-items-center rounded-md text-destructive hover:bg-destructive/10"
                                    :aria-label="`Delete ${t.title}`"
                                    title="Delete template"
                                    @click="onDeleteTemplate(t)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground shadow-sm hover:opacity-90"
                                @click="openAssignModal(t.key)"
                            >
                                <Plus class="size-4" aria-hidden="true" /> Add
                                to My PDP
                            </button>
                        </div>
                    </li>
                </ul>
                <p
                    v-else
                    class="rounded-lg border bg-card px-6 py-8 text-center text-sm text-muted-foreground"
                >
                    No templates yet.
                </p>
            </template>
        </div>

        <CreateTemplateModal
            :open="showCreateModal"
            @update:open="showCreateModal = $event"
            @saved="loadTemplates"
        />
        <EditTemplateModal
            :open="showEditModal"
            :template-key="editingKey"
            @update:open="onEditModalUpdate"
            @saved="loadTemplates"
        />
        <AssignTemplateModal
            :open="showAssignModal"
            :template-key="assignTemplateKey"
            @update:open="onAssignModalUpdate"
        />
    </AppLayout>
</template>
