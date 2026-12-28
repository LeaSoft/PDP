<script setup lang="ts">
// "Delete PDP": why it is deleted (from the list; Other needs a comment) and who
// stops seeing it. The PDP is hidden, not erased: admins see it with the reason
// in Admin panel → Deleted and can restore it.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import {
    Dialog,
    DialogDescription,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { Lock, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const MAX = 500;
// Keys as the server knows them (Pdp::DELETE_REASONS)
const REASONS = [
    { key: 'wrong_person', label: 'Assigned to the wrong person' },
    { key: 'wrong_plan', label: 'Wrong plan or template' },
    { key: 'duplicate', label: 'Duplicate PDP' },
    { key: 'left_company', label: 'The person left the company' },
    { key: 'other', label: 'Other' },
] as const;

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    pdp: { id: number; title: string } | null;
    /** "PDP for …" */
    ownerName: string;
    /** Who else stops seeing it: its mentors (you are added) */
    others: string[];
    deleting?: boolean;
}>();
const emit = defineEmits<{
    (e: 'delete', v: { id: number; reason: string; comment: string }): void;
}>();

const reason = ref('');
const comment = ref('');
const submitted = ref(false);

const guard = useDiscardGuard({
    open: () => open.value,
    snapshot: () => JSON.stringify([reason.value, comment.value]),
    saving: () => !!props.deleting,
    close: () => (open.value = false),
});
useEscapableModal(open, () => {
    if (guard.confirmOpen.value) guard.confirmOpen.value = false;
    else guard.requestClose();
});
watch(
    () => [open.value, props.pdp?.id] as const,
    ([isOpen]) => {
        if (!isOpen) return;
        reason.value = '';
        comment.value = '';
        submitted.value = false;
        guard.markClean();
    },
    { immediate: true },
);

// Unicode code points, as the server's max:500 (mb_strlen) counts them
const length = computed(() => [...comment.value.trim()].length);
const reasonError = computed(() =>
    submitted.value && !reason.value ? 'Choose the reason' : '',
);
const commentError = computed(() => {
    if (length.value > MAX) return `Up to ${MAX} characters`;
    if (submitted.value && reason.value === 'other' && !length.value)
        return 'Describe the reason';
    return '';
});
const othersText = computed(() => {
    const list = [...props.others, 'you'];
    if (list.length === 1) return 'you';
    return `${list.slice(0, -1).join(', ')} and ${list[list.length - 1]}`;
});

function submit() {
    const pdp = props.pdp;
    if (!pdp || props.deleting) return;
    submitted.value = true;
    if (reasonError.value || commentError.value) return;
    guard.markClean();
    emit('delete', {
        id: pdp.id,
        reason: reason.value,
        comment: comment.value.trim(),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogScrollContent
            v-if="pdp"
            class="gap-0 p-0 sm:max-w-xl"
            data-test="delete-pdp-modal"
        >
            <div class="px-6 pt-6 pr-12 pb-4">
                <DialogTitle class="text-lg font-semibold">
                    Delete PDP
                </DialogTitle>
                <DialogDescription class="mt-1 text-sm text-muted-foreground">
                    {{ pdp.title }} · PDP for {{ ownerName }}
                </DialogDescription>
            </div>

            <div class="space-y-4 px-6 pb-5">
                <fieldset>
                    <legend class="mb-1 text-sm font-semibold">
                        Reason
                        <span class="text-destructive" aria-hidden="true"
                            >*</span
                        >
                    </legend>
                    <div
                        class="divide-y rounded-lg border"
                        :class="reasonError ? 'border-destructive' : ''"
                        role="radiogroup"
                        aria-required="true"
                        :aria-invalid="!!reasonError"
                    >
                        <label
                            v-for="r in REASONS"
                            :key="r.key"
                            class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm hover:bg-muted/50"
                        >
                            <input
                                v-model="reason"
                                type="radio"
                                name="delete-pdp-reason"
                                :value="r.key"
                                class="accent-primary"
                                :disabled="deleting"
                                :data-test="`delete-reason-${r.key}`"
                            />
                            {{ r.label }}
                        </label>
                    </div>
                    <p
                        v-if="reasonError"
                        class="mt-1 text-xs text-destructive"
                        role="alert"
                    >
                        {{ reasonError }}
                    </p>
                </fieldset>

                <div>
                    <label
                        for="delete-pdp-comment"
                        class="mb-1 block text-sm font-semibold"
                        >Comment</label
                    >
                    <textarea
                        id="delete-pdp-comment"
                        v-model="comment"
                        rows="3"
                        aria-describedby="delete-pdp-comment-hint"
                        :aria-required="reason === 'other'"
                        :aria-invalid="!!commentError"
                        class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        :class="commentError ? 'border-destructive' : ''"
                        :disabled="deleting"
                        data-test="delete-pdp-comment"
                    ></textarea>
                    <div
                        id="delete-pdp-comment-hint"
                        class="mt-1 flex justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <span
                            >{{
                                reason === 'other'
                                    ? 'Required for “Other”.'
                                    : 'Optional.'
                            }}
                            For example: “Created for Taras instead of Maksym,
                            recreated for Maksym.”</span
                        >
                        <span
                            class="shrink-0 tabular-nums"
                            :class="length > MAX ? 'text-destructive' : ''"
                            >{{ length }} / {{ MAX }}</span
                        >
                    </div>
                    <p
                        v-if="commentError"
                        class="mt-1 text-xs text-destructive"
                        role="alert"
                        data-test="delete-pdp-comment-error"
                    >
                        {{ commentError }}
                    </p>
                </div>

                <p
                    class="flex gap-2 rounded-lg bg-muted px-3 py-2.5 text-xs text-muted-foreground"
                >
                    <Lock class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span>
                        The PDP disappears for {{ othersText }}. Admins see it
                        with the reason in Admin panel → Deleted and can restore
                        it.
                    </span>
                </p>
            </div>

            <div
                class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background px-6 py-4 sm:rounded-b-lg"
            >
                <button
                    type="button"
                    class="rounded-md border px-4 py-2 text-sm hover:bg-muted"
                    :disabled="deleting"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="deleting"
                    data-test="delete-pdp-confirm"
                    @click="submit"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ deleting ? 'Deleting…' : 'Delete PDP' }}
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogScrollContent>
    </Dialog>
</template>
