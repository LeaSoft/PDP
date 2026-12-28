<script setup lang="ts">
// "Return the entry": the mentor sees the criterion, the entry and its files, and
// writes what should be changed (required); the author can edit and resubmit it.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import EntryFiles from '@/components/pdps/EntryFiles.vue';
import {
    Dialog,
    DialogDescription,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { returnEntry, type ProgressFile } from '@/utils/progressFiles';
import { Undo2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type EntryToReturn = {
    id: number;
    note: string;
    files?: ProgressFile[];
    /** The PDP's owner, who wrote it */
    author?: string | null;
    pdpId: number;
    skillId: number;
    skill: string;
    index: number;
    criterion: string;
};

const MAX = 1000;

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{ entry: EntryToReturn | null }>();
const emit = defineEmits<{ (e: 'returned'): void }>();

const comment = ref('');
const saving = ref(false);

const guard = useDiscardGuard({
    open: () => open.value,
    snapshot: () => comment.value,
    saving: () => saving.value,
    close: () => (open.value = false),
});
watch(
    () => [open.value, props.entry?.id] as const,
    ([isOpen]) => {
        if (!isOpen) return;
        comment.value = '';
        guard.markClean();
    },
    { immediate: true },
);
// Above the Progress window, Escape is ours: the discard question first, then this window
useEscapableModal(open, () => {
    if (guard.confirmOpen.value) guard.confirmOpen.value = false;
    else guard.requestClose();
});

// Unicode code points, as the server's max:1000 (mb_strlen) counts them
const length = computed(() => [...comment.value.trim()].length);
const canReturn = computed(
    () => !saving.value && length.value > 0 && length.value <= MAX,
);

async function submit() {
    const e = props.entry;
    if (!e || !canReturn.value) return;
    saving.value = true;
    try {
        await returnEntry(
            e.pdpId,
            e.skillId,
            e.index,
            e.id,
            comment.value.trim(),
        );
        notifySuccess('Returned · the author can edit and resubmit it');
        guard.markClean();
        open.value = false;
        emit('returned');
    } catch (err: any) {
        notifyError('Couldn’t return the entry: ' + (err?.message || 'Error'));
        // Approved, returned or deleted meanwhile: retrying can't help, so close and show
        // the entry as it is now; a network or server error keeps the comment to retry
        const status = Number(err?.status) || 0;
        if (status >= 400 && status < 500 && status !== 419 && status !== 429) {
            guard.markClean();
            open.value = false;
            emit('returned');
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogScrollContent
            v-if="entry"
            class="gap-0 p-0 sm:max-w-xl"
            data-test="return-modal"
        >
            <div class="px-6 pt-6 pr-12 pb-4">
                <DialogTitle class="text-lg font-semibold">
                    Return the entry
                </DialogTitle>
                <DialogDescription class="mt-1 text-sm text-muted-foreground">
                    {{
                        [entry.author, entry.skill].filter(Boolean).join(' · ')
                    }}
                </DialogDescription>
            </div>
            <div class="space-y-4 px-6 pb-5">
                <div>
                    <div class="mb-1 text-sm font-semibold">Criterion</div>
                    <div class="rounded-md bg-muted px-3 py-2 text-sm">
                        {{ entry.criterion }}
                    </div>
                </div>
                <div>
                    <div class="mb-1 text-sm font-semibold">Entry</div>
                    <p class="text-sm whitespace-pre-line">
                        “{{ entry.note }}”
                    </p>
                    <EntryFiles
                        :files="entry.files ?? []"
                        :caption="entry.author ?? undefined"
                    />
                </div>
                <div>
                    <label
                        for="return-comment"
                        class="mb-1 block text-sm font-semibold"
                    >
                        What should be changed?
                        <span class="text-destructive" aria-hidden="true"
                            >*</span
                        >
                    </label>
                    <textarea
                        id="return-comment"
                        v-model="comment"
                        rows="3"
                        required
                        aria-required="true"
                        aria-describedby="return-comment-hint"
                        class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        :class="length > MAX ? 'border-destructive' : ''"
                        :disabled="saving"
                        data-test="return-comment"
                    ></textarea>
                    <div
                        id="return-comment-hint"
                        class="mt-1 flex justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <span
                            >The author sees this comment next to the entry and
                            can edit and resubmit it.</span
                        >
                        <span
                            class="shrink-0 tabular-nums"
                            :class="length > MAX ? 'text-destructive' : ''"
                            >{{ length }} / {{ MAX }}</span
                        >
                    </div>
                </div>
            </div>
            <div
                class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background px-6 py-4 sm:rounded-b-lg"
            >
                <button
                    type="button"
                    class="rounded-md border px-4 py-2 text-sm hover:bg-muted"
                    :disabled="saving"
                    @click="guard.requestClose()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="!canReturn"
                    :title="
                        length
                            ? length > MAX
                                ? `Up to ${MAX} characters`
                                : undefined
                            : 'Write what should be changed first'
                    "
                    data-test="return-save"
                    @click="submit"
                >
                    <Undo2 class="size-4" aria-hidden="true" />
                    {{ saving ? 'Returning…' : 'Return' }}
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogScrollContent>
    </Dialog>
</template>
