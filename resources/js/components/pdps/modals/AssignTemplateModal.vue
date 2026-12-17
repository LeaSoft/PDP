<script setup lang="ts">
// "Add to My PDP": pick one of your active PDPs, then the template's skills to add.
// Skills the PDP already has (from this template) can't be added again. With no
// active PDP it offers to create one with this template picked.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    templateKey: string | null;
}>();
const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
}>();

type TemplateSkill = {
    key: string;
    skill: string;
    description?: string | null;
};
type Target = {
    id: number;
    title: string;
    skills_count: number;
    /** Keys of this template's skills the PDP already has */
    present: string[];
};

const template = ref<{
    key: string;
    title: string;
    skills: TemplateSkill[];
} | null>(null);
const targets = ref<Target[]>([]);
const state = ref<'loading' | 'ready' | 'error'>('loading');
const selectedPdpId = ref<number>(0);
/** Skills you unticked (the rest of the new ones are added) */
const unticked = ref<string[]>([]);
const submitting = ref(false);

// A key listed twice in the template is one skill (the server adds it once)
const skills = computed(() => {
    const seen = new Set<string>();
    return (template.value?.skills ?? []).filter(
        (s) => !seen.has(s.key) && !!seen.add(s.key),
    );
});
const target = computed(
    () => targets.value.find((p) => p.id === selectedPdpId.value) ?? null,
);
const isPresent = (key: string) => !!target.value?.present.includes(key);
const presentCount = (p: Target) =>
    skills.value.filter((s) => p.present.includes(s.key)).length;
const toAdd = computed(() =>
    target.value
        ? skills.value.filter(
              (s) => !isPresent(s.key) && !unticked.value.includes(s.key),
          )
        : [],
);
const alreadyCount = computed(() =>
    target.value ? presentCount(target.value) : 0,
);
const plural = (n: number, one: string, many: string) =>
    `${n} ${n === 1 ? one : many}`;
const canSubmit = computed(() => toAdd.value.length > 0 && !submitting.value);

// A chosen PDP or an unticked skill counts as a change
const guard = useDiscardGuard({
    open: () => props.open,
    snapshot: () =>
        JSON.stringify([selectedPdpId.value, [...unticked.value].sort()]),
    saving: () => submitting.value,
    close: () => emit('update:open', false),
});

let seq = 0;
async function load() {
    const mine = ++seq;
    state.value = 'loading';
    try {
        const data = await fetchJson(
            `/pdps/templates/${encodeURIComponent(props.templateKey ?? '')}/targets.json`,
        );
        if (mine !== seq) return;
        template.value = data?.template ?? null;
        targets.value = Array.isArray(data?.pdps) ? data.pdps : [];
        // The only PDP is picked for you; a choice is not a change you made
        if (targets.value.length === 1)
            selectedPdpId.value = targets.value[0].id;
        guard.markClean();
        state.value = 'ready';
    } catch {
        if (mine === seq) state.value = 'error';
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen || !props.templateKey) return;
        selectedPdpId.value = 0;
        unticked.value = [];
        template.value = null;
        targets.value = [];
        guard.markClean();
        load();
    },
);

// Unticked skills are a choice for one PDP: another PDP starts with all ticked
watch(selectedPdpId, () => (unticked.value = []));

function toggle(key: string, on: boolean) {
    unticked.value = on
        ? unticked.value.filter((k) => k !== key)
        : [...unticked.value, key];
}

async function submitAssign() {
    if (!props.templateKey || !target.value || !canSubmit.value) return;
    submitting.value = true;
    const keys = toAdd.value.map((s) => s.key);
    try {
        const res = await fetchJson(
            `/pdps/${target.value.id}/templates/${encodeURIComponent(props.templateKey)}/assign.json`,
            { method: 'POST', body: JSON.stringify({ keys }) },
        );
        const added = Number(res?.added_count ?? keys.length);
        if (!added) {
            // Added meanwhile (another tab, a mentor): show what the PDP has now
            notifyError('These skills are already in this PDP.');
            submitting.value = false;
            unticked.value = [];
            await load();
            return;
        }
        notifySuccess(
            `${plural(added, 'skill', 'skills')} added to “${target.value.title}”`,
        );
        const id = target.value.id;
        emit('update:open', false);
        router.visit(`/pdps/${id}`);
    } catch (e: any) {
        notifyError('Couldn’t add the skills: ' + jsonErrorMessage(e, 'Error'));
    } finally {
        submitting.value = false;
    }
}

function createPdp() {
    const key = props.templateKey;
    emit('update:open', false);
    router.visit(`/pdps/new?template=${encodeURIComponent(key ?? '')}`);
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogContent class="flex max-h-[90vh] flex-col sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Add to My PDP</DialogTitle>
                <DialogDescription>
                    <template v-if="template"
                        >{{ template.title
                        }}<template v-if="targets.length">
                            ·
                            {{
                                plural(skills.length, 'skill', 'skills')
                            }}</template
                        ></template
                    >
                    <template v-else>Skill template</template>
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="state === 'loading'"
                class="text-sm text-muted-foreground"
                role="status"
            >
                Loading your PDPs…
            </p>
            <p
                v-else-if="state === 'error'"
                class="text-sm text-destructive"
                role="alert"
            >
                Couldn’t load your PDPs.
                <button type="button" class="underline" @click="load">
                    Try again
                </button>
            </p>
            <p
                v-else-if="!targets.length"
                class="text-sm"
                data-test="assign-no-pdps"
            >
                You have no active PDPs yet. Create a PDP and pick this template
                in the “Skills” step.
            </p>

            <div
                v-else
                class="-mx-1 min-h-0 flex-1 space-y-4 overflow-y-auto px-1"
            >
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">
                        Choose a PDP
                    </legend>
                    <div class="divide-y rounded-lg border">
                        <label
                            v-for="p in targets"
                            :key="p.id"
                            class="flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm hover:bg-muted/40"
                            :data-test="`assign-pdp-${p.id}`"
                        >
                            <input
                                v-model.number="selectedPdpId"
                                type="radio"
                                name="assign-pdp"
                                class="size-4 accent-primary"
                                :value="p.id"
                                :disabled="submitting"
                            />
                            <span class="min-w-0">
                                {{ p.title }}
                                <span class="text-xs text-muted-foreground"
                                    >·
                                    {{
                                        plural(
                                            p.skills_count,
                                            'skill',
                                            'skills',
                                        )
                                    }}</span
                                >
                                <span
                                    v-if="presentCount(p)"
                                    class="text-xs text-amber-700 dark:text-amber-300"
                                >
                                    · {{ presentCount(p) }} of
                                    {{ skills.length }} already added</span
                                >
                            </span>
                        </label>
                    </div>
                </fieldset>

                <fieldset v-if="target">
                    <legend class="mb-2 text-sm font-semibold">
                        Skills to add
                    </legend>
                    <ul class="divide-y rounded-lg border">
                        <li v-for="s in skills" :key="s.key">
                            <label
                                class="flex items-start gap-3 px-3 py-2.5 text-sm"
                                :class="
                                    isPresent(s.key)
                                        ? 'cursor-not-allowed opacity-60'
                                        : 'cursor-pointer hover:bg-muted/40'
                                "
                                :data-test="`assign-skill-${s.key}`"
                            >
                                <input
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-primary"
                                    :checked="
                                        !isPresent(s.key) &&
                                        !unticked.includes(s.key)
                                    "
                                    :disabled="isPresent(s.key) || submitting"
                                    @change="
                                        toggle(
                                            s.key,
                                            ($event.target as HTMLInputElement)
                                                .checked,
                                        )
                                    "
                                />
                                <span class="min-w-0">
                                    <span class="font-semibold">{{
                                        s.skill || 'Untitled skill'
                                    }}</span>
                                    <span
                                        v-if="isPresent(s.key)"
                                        class="ml-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                        >Already in this PDP</span
                                    >
                                    <span
                                        v-if="s.description"
                                        class="block text-[13px] text-muted-foreground"
                                        >{{ s.description }}</span
                                    >
                                </span>
                            </label>
                        </li>
                    </ul>
                    <p
                        class="mt-2 text-xs text-muted-foreground"
                        data-test="assign-summary"
                    >
                        {{ plural(toAdd.length, 'skill', 'skills') }} will be
                        added.<template v-if="alreadyCount">
                            {{ plural(alreadyCount, 'skill', 'skills') }}
                            already in this PDP won’t be added again.</template
                        >
                    </p>
                </fieldset>
            </div>

            <DialogFooter>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="submitting"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    v-if="state === 'ready' && !targets.length"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground hover:opacity-90"
                    data-test="assign-create-pdp"
                    @click="createPdp"
                >
                    <Plus class="size-4" aria-hidden="true" /> Create PDP
                </button>
                <button
                    v-else
                    type="button"
                    class="rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:opacity-60"
                    :disabled="!canSubmit"
                    :aria-busy="submitting"
                    data-test="modal-save"
                    @click="submitAssign"
                >
                    <SavingLabel :saving="submitting" busy-text="Adding…">{{
                        target && toAdd.length
                            ? `Add ${plural(toAdd.length, 'skill', 'skills')}`
                            : 'Add skills'
                    }}</SavingLabel>
                </button>
            </DialogFooter>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogContent>
    </Dialog>
</template>
