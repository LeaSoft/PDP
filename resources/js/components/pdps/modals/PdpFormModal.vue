<script setup lang="ts">
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import MentorsPicker, {
    type PickedUser,
} from '@/components/common/MentorsPicker.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import {
    Dialog,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import type { Pdp, TemplateOption } from '@/pages/pdps/Index.vue';
import { etaDeadline } from '@/utils/eta';
import { initials } from '@/utils/initials';
import { Trash2 } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const TITLE_MAX = 255;
// Same limit as the server (Pdp::DESCRIPTION_MAX). A longer description saved
// before the limit can be kept as it is, or shortened to at most DESC_MAX.
// Counted in characters as the server does (mb_strlen): an emoji is one.
const DESC_MAX = 2000;

const props = defineProps<{
    open: boolean;
    saving?: boolean;
    form: Pdp;
    editingId: number | null;
    templateOptions: TemplateOption[];
    /** Who the PDP is for (read-only field). */
    owner: { name: string; email?: string; isMe: boolean };
    /** Only the owner can change mentors; for others the field is read-only. */
    canEditMentors: boolean;
    /** The PDP's current mentors: loading → picker and Save wait; error → mentors are left as they are. */
    mentorsState: 'loading' | 'ready' | 'error';
    /** Delete request is running. */
    deleting?: boolean;
    searchUsers: (q: string) => Promise<PickedUser[]>;
    /** Editing a draft: "PDP for" is chosen here and mentors may stay empty. */
    isDraft?: boolean;
    /** The current user, offered as "you" in the people pickers. */
    me?: PickedUser | null;
}>();
const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'save', v: Pdp): void;
    (e: 'confirm-delete', id: number): void;
}>();

const localForm = reactive<Pdp>({
    id: 0,
    title: '',
    description: '',
    priority: 'Medium',
    eta: '',
    status: 'Planned',
    template_keys: [],
    mentors: [],
    blocked_reason: '',
    draft_owner: null,
});

const REASON_MAX = 500;

// Draft "PDP for" as the picker's list (one person)
const ownerModel = computed<PickedUser[]>({
    get: () => (localForm.draft_owner ? [localForm.draft_owner] : []),
    set: (list) => {
        localForm.draft_owner = list[0] ?? null;
        // An owner is not their own mentor
        if (localForm.draft_owner)
            localForm.mentors = (localForm.mentors ?? []).filter(
                (m) => m.id !== localForm.draft_owner!.id,
            );
    },
});
// The owner is listed in the mentors dropdown as "PDP owner" (not selectable)
const mentorsOwnerId = computed<number | null>(() =>
    props.isDraft
        ? (localForm.draft_owner?.id ?? null)
        : props.owner.isMe
          ? (props.me?.id ?? null)
          : null,
);
const draftOwnerIsMe = computed(
    () => !!localForm.draft_owner && localForm.draft_owner.id === props.me?.id,
);

const confirmingDelete = ref(false);
const submitted = ref(false);
// The ETA is sent only if the user changed it: an untouched one keeps its stored text
const etaTouched = ref(false);
// Mentors the modal showed once they were loaded; changes are compared with them
const mentorsBaseline = ref<number[]>([]);

const mentorIds = (list?: { id: number }[]) =>
    (list ?? []).map((m) => m.id).sort((a, b) => a - b);

const mentorsEditable = computed(
    () => props.canEditMentors && props.mentorsState === 'ready',
);
const busy = computed(() => !!props.saving || !!props.deleting);
// Old free-text ETA ("end of summer") that the calendar can't show
const etaLegacyText = computed(() => {
    const raw = String(props.form.eta ?? '').trim();
    return raw && !toIsoDate(raw) && !etaTouched.value ? raw : '';
});

function toIsoDate(eta?: string | null): string {
    const d = etaDeadline(eta);
    if (!d) return '';
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${mm}-${dd}`;
}

const guard = useDiscardGuard({
    open: () => props.open,
    snapshot: () => ({
        ...localForm,
        mentors: undefined,
        mentorsChanged:
            JSON.stringify(mentorIds(localForm.mentors)) !==
            JSON.stringify(mentorsBaseline.value),
    }),
    saving: () => busy.value,
    close: () => emit('update:open', false),
});

// Done is set with "Close PDP"; it is listed only for a PDP that already has it
const statusOptions = computed(() =>
    props.form.status === 'Done'
        ? ['Planned', 'In Progress', 'Blocked', 'Done']
        : ['Planned', 'In Progress', 'Blocked'],
);

const descOnOpen = ref('');
const descLength = computed(() => [...(localForm.description ?? '')].length);
const descError = computed(() =>
    descLength.value > DESC_MAX &&
    (localForm.description ?? '').trim() !== descOnOpen.value.trim()
        ? `The description must not be greater than ${DESC_MAX} characters`
        : '',
);

const titleError = computed(() => {
    if (!submitted.value) return '';
    if (!localForm.title.trim()) return 'Enter the plan name';
    if (localForm.title.length > TITLE_MAX)
        return `The plan name must not be greater than ${TITLE_MAX} characters`;
    return '';
});
// A reason is needed when the PDP becomes Blocked, and a given one can't be removed;
// a PDP blocked before reasons existed can still be edited without one (as on the server)
const blockedReasonRequired = computed(
    () =>
        localForm.status === 'Blocked' &&
        (props.form.status !== 'Blocked' ||
            !!String(props.form.blocked_reason ?? '').trim()),
);
const blockedError = computed(() =>
    submitted.value &&
    blockedReasonRequired.value &&
    !String(localForm.blocked_reason ?? '').trim()
        ? 'Describe why it is blocked'
        : '',
);
// A draft can be saved without mentors; they are required to publish
const mentorsError = computed(() =>
    submitted.value &&
    !props.isDraft &&
    mentorsEditable.value &&
    !(localForm.mentors ?? []).length
        ? 'Add at least one mentor'
        : '',
);

const mentorsHint = computed(() => {
    if (props.isDraft) {
        const own = localForm.draft_owner;
        if (!own)
            return 'They approve progress entries. You can add several mentors.';
        if (draftOwnerIsMe.value)
            return 'They approve your progress entries. You can add several mentors.';
        return (localForm.mentors ?? []).some((m) => m.id === props.me?.id)
            ? 'The PDP will appear in your Mentees’ PDPs.'
            : 'Add yourself as a mentor: you created this PDP and need to keep access to it.';
    }
    return props.owner.isMe
        ? 'They approve your progress entries. You can add several mentors.'
        : 'They approve progress entries. You can add several mentors.';
});

watch(
    () => props.open,
    (v) => {
        if (v) {
            Object.assign(localForm, props.form);
            localForm.template_keys = Array.isArray(props.form.template_keys)
                ? [...props.form.template_keys]
                : [];
            localForm.mentors = [...(props.form.mentors ?? [])];
            localForm.blocked_reason = props.form.blocked_reason ?? '';
            descOnOpen.value = props.form.description ?? '';
            localForm.draft_owner = props.form.draft_owner ?? null;
            mentorsBaseline.value = mentorIds(localForm.mentors);
            localForm.eta = toIsoDate(props.form.eta);
            etaTouched.value = false;
            submitted.value = false;
            guard.markClean();
        } else {
            confirmingDelete.value = false;
        }
    },
);

// Mentors arrive after the modal opens. The picker is disabled until then, so
// the loaded list replaces the empty one and becomes the baseline; other edits
// made meanwhile stay (and stay "unsaved").
watch(
    () => props.form.mentors,
    (list) => {
        if (!props.open) return;
        localForm.mentors = [...(list ?? [])];
        mentorsBaseline.value = mentorIds(localForm.mentors);
    },
);

function clearLegacyEta() {
    etaTouched.value = true;
    localForm.eta = '';
}

function save() {
    if (
        busy.value ||
        (props.canEditMentors && props.mentorsState === 'loading')
    )
        return;
    submitted.value = true;
    if (
        titleError.value ||
        mentorsError.value ||
        blockedError.value ||
        descError.value
    )
        return;
    const eta = etaTouched.value ? localForm.eta : (props.form.eta ?? '');
    emit('save', {
        ...localForm,
        title: localForm.title.trim(),
        eta,
        mentors: [...(localForm.mentors ?? [])],
    });
}
function doDelete() {
    if (!props.editingId || busy.value) return;
    confirmingDelete.value = false;
    emit('confirm-delete', props.editingId);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="guard.onOpenChange">
        <DialogScrollContent class="gap-0 p-0 sm:max-w-2xl">
            <div
                class="sticky top-0 z-10 border-b bg-background px-6 py-4 pr-14 sm:rounded-t-lg"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{
                            props.isDraft
                                ? 'Edit draft'
                                : props.editingId
                                  ? 'Edit PDP'
                                  : 'Create PDP'
                        }}
                    </DialogTitle>
                </DialogHeader>
            </div>

            <div class="px-6 py-4">
                <div class="grid grid-cols-1 gap-x-4 gap-y-4 md:grid-cols-2">
                    <div>
                        <template v-if="props.isDraft">
                            <label
                                for="pdp-owner"
                                class="mb-1.5 block text-sm font-semibold"
                                >PDP for</label
                            >
                            <MentorsPicker
                                v-model="ownerModel"
                                input-id="pdp-owner"
                                single
                                noun="person"
                                placeholder="Select a person"
                                :me="props.me"
                                :search="props.searchUsers"
                                :disabled="busy"
                            />
                            <p class="mt-1 text-xs text-muted-foreground">
                                The person who will work on this PDP
                            </p>
                        </template>
                        <template v-else>
                            <div class="mb-1.5 block text-sm font-semibold">
                                PDP for
                            </div>
                            <div
                                class="flex min-h-[42px] items-center gap-2 rounded-md bg-muted px-3 text-sm"
                                :title="props.owner.email"
                            >
                                <span
                                    class="grid size-6 shrink-0 place-items-center rounded-full border bg-background text-[10px] font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(props.owner) }}</span
                                >
                                <span class="truncate">{{
                                    props.owner.name
                                }}</span>
                                <small
                                    v-if="props.owner.isMe"
                                    class="text-xs text-muted-foreground"
                                    >(you)</small
                                >
                            </div>
                        </template>
                    </div>
                    <div>
                        <label
                            for="pdp-mentors"
                            class="mb-1.5 block text-sm font-semibold"
                        >
                            Mentors
                            <span
                                v-if="props.canEditMentors && !props.isDraft"
                                class="text-destructive"
                                aria-hidden="true"
                                >*</span
                            >
                        </label>
                        <template v-if="props.canEditMentors">
                            <MentorsPicker
                                v-model="localForm.mentors as PickedUser[]"
                                input-id="pdp-mentors"
                                :me="props.me"
                                :owner-id="mentorsOwnerId"
                                :search="props.searchUsers"
                                :invalid="!!mentorsError"
                                :disabled="busy || !mentorsEditable"
                                :placeholder="
                                    props.mentorsState === 'loading'
                                        ? 'Loading mentors…'
                                        : undefined
                                "
                            />
                            <p
                                v-if="props.mentorsState === 'error'"
                                class="mt-1 text-xs text-destructive"
                            >
                                Couldn’t load the mentors. They stay as they
                                are; reopen the PDP to change them.
                            </p>
                            <p
                                v-else-if="mentorsError"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ mentorsError }}
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ mentorsHint }}
                            </p>
                        </template>
                        <p
                            v-else
                            class="flex min-h-[42px] items-center text-xs text-muted-foreground"
                        >
                            Only the person the PDP is for can change mentors.
                        </p>
                    </div>

                    <div class="md:col-span-2">
                        <label
                            for="pdp-title"
                            class="mb-1.5 block text-sm font-semibold"
                        >
                            Plan name
                            <span class="text-destructive" aria-hidden="true"
                                >*</span
                            >
                        </label>
                        <input
                            id="pdp-title"
                            v-model="localForm.title"
                            type="text"
                            :maxlength="TITLE_MAX"
                            class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            :class="titleError ? 'border-destructive' : ''"
                            :aria-invalid="!!titleError || undefined"
                            placeholder="e.g. Strong Junior QA/QC Engineer PDP"
                        />
                        <div class="mt-1 flex justify-between gap-2 text-xs">
                            <span class="text-destructive">{{
                                titleError
                            }}</span>
                            <span class="text-muted-foreground tabular-nums"
                                >{{ localForm.title.length }} /
                                {{ TITLE_MAX }}</span
                            >
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-3 md:col-span-2"
                    >
                        <div>
                            <label
                                for="pdp-priority"
                                class="mb-1.5 block text-sm font-semibold"
                                >Priority</label
                            >
                            <select
                                id="pdp-priority"
                                v-model="localForm.priority"
                                class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            >
                                <option>Low</option>
                                <option>Medium</option>
                                <option>High</option>
                            </select>
                        </div>
                        <div>
                            <label
                                for="pdp-eta"
                                class="mb-1.5 block text-sm font-semibold"
                                >ETA</label
                            >
                            <input
                                id="pdp-eta"
                                v-model="localForm.eta"
                                type="date"
                                class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                                @input="etaTouched = true"
                                @change="etaTouched = true"
                            />
                            <p
                                v-if="etaLegacyText"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                Now “{{ etaLegacyText }}”. Pick a date or
                                <button
                                    type="button"
                                    class="underline underline-offset-2 hover:text-foreground"
                                    @click="clearLegacyEta"
                                >
                                    clear it</button
                                >.
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                Pick a date in the calendar
                            </p>
                        </div>
                        <div>
                            <label
                                for="pdp-status"
                                class="mb-1.5 block text-sm font-semibold"
                                >Status</label
                            >
                            <select
                                id="pdp-status"
                                v-model="localForm.status"
                                class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="st in statusOptions"
                                    :key="st"
                                    :disabled="st === 'Done'"
                                >
                                    {{ st }}
                                </option>
                            </select>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Completed with “Close PDP”.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="localForm.status === 'Blocked'"
                        class="md:col-span-2"
                    >
                        <label
                            for="pdp-blocked"
                            class="mb-1.5 block text-sm font-semibold"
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
                            id="pdp-blocked"
                            v-model="localForm.blocked_reason"
                            rows="2"
                            :maxlength="REASON_MAX"
                            class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            :class="blockedError ? 'border-destructive' : ''"
                            :aria-invalid="!!blockedError || undefined"
                            placeholder="e.g. Waiting for access to the client project"
                        ></textarea>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Shown next to the status to the owner and the
                            mentors.
                        </p>
                        <p
                            v-if="blockedError"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ blockedError }}
                        </p>
                    </div>

                    <div class="md:col-span-2">
                        <label
                            for="pdp-desc"
                            class="mb-1.5 block text-sm font-semibold"
                            >Description</label
                        >
                        <textarea
                            id="pdp-desc"
                            v-model="localForm.description"
                            rows="3"
                            :aria-describedby="
                                descError ? 'pdp-desc-error' : undefined
                            "
                            class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            :class="descError ? 'border-destructive' : ''"
                            :aria-invalid="!!descError || undefined"
                            placeholder="Short description of this plan"
                            data-test="pdp-description"
                        ></textarea>
                        <div
                            class="mt-1 flex items-start justify-between gap-3"
                        >
                            <p
                                v-if="descError"
                                id="pdp-desc-error"
                                class="text-xs text-destructive"
                                role="alert"
                            >
                                {{ descError }}
                            </p>
                            <span
                                class="ml-auto text-xs tabular-nums"
                                :class="
                                    descLength > DESC_MAX
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                                >{{ descLength }} / {{ DESC_MAX }}</span
                            >
                        </div>
                    </div>
                    <div v-if="!props.editingId" class="md:col-span-2">
                        <label class="mb-1.5 block text-sm font-semibold"
                            >Skill templates
                            <span class="font-normal text-muted-foreground"
                                >(optional)</span
                            ></label
                        >
                        <div
                            class="max-h-56 overflow-auto rounded-md border p-2"
                        >
                            <p
                                v-if="props.templateOptions.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                No templates available.
                            </p>
                            <label
                                v-for="template in props.templateOptions"
                                :key="template.key"
                                class="flex cursor-pointer items-start gap-2 rounded px-1 py-1.5 hover:bg-muted/50"
                            >
                                <input
                                    v-model="localForm.template_keys"
                                    type="checkbox"
                                    :value="template.key"
                                    class="mt-0.5"
                                />
                                <span class="min-w-0 text-xs">
                                    <span class="block font-medium">
                                        {{ template.title }}
                                    </span>
                                    <span class="text-muted-foreground">
                                        {{ template.skills_count }} skills
                                    </span>
                                </span>
                            </label>
                        </div>
                        <p class="mt-1 text-[11px] text-muted-foreground">
                            Selected templates will be used to pre-fill skills
                            in the new PDP.
                        </p>
                    </div>
                </div>

                <section
                    v-if="props.editingId"
                    class="mt-5 rounded-lg border border-red-600 bg-red-50 p-4 dark:border-red-500/70 dark:bg-red-950/40"
                    aria-labelledby="pdp-danger-title"
                >
                    <h3
                        id="pdp-danger-title"
                        class="text-sm font-semibold text-foreground"
                    >
                        Danger zone
                    </h3>
                    <p class="mt-1 text-sm text-foreground/80">
                        Deleting the PDP removes its skills and progress
                        entries.
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button
                            v-if="!confirmingDelete"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-60"
                            :disabled="busy"
                            @click="confirmingDelete = true"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                            Delete PDP
                        </button>
                        <template v-else>
                            <span
                                class="text-sm font-medium text-red-700 dark:text-red-400"
                                >Delete this PDP for good?</span
                            >
                            <button
                                type="button"
                                class="rounded-md border bg-background px-3 py-1.5 text-sm hover:bg-muted disabled:opacity-60"
                                :disabled="busy"
                                @click="confirmingDelete = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-60"
                                :disabled="busy"
                                :aria-busy="!!props.deleting"
                                @click="doDelete"
                            >
                                <SavingLabel
                                    :saving="!!props.deleting"
                                    busy-text="Deleting…"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    Yes, delete
                                </SavingLabel>
                            </button>
                        </template>
                    </div>
                </section>
            </div>

            <div
                class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background px-6 py-4 sm:rounded-b-lg"
            >
                <button
                    class="rounded border px-3 py-2 text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="busy"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="
                        busy ||
                        (props.canEditMentors &&
                            props.mentorsState === 'loading')
                    "
                    :aria-busy="props.saving"
                    data-test="modal-save"
                    @click="save"
                >
                    <SavingLabel :saving="!!props.saving">Save</SavingLabel>
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogScrollContent>
    </Dialog>
</template>
