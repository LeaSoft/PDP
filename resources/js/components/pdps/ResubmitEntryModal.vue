<script setup lang="ts">
// "Edit and resubmit" a returned entry: the mentor's comment, the text, the files
// (keep, remove, add) in one window; then the entry goes back to the mentor.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import EntryFiles from '@/components/pdps/EntryFiles.vue';
import FileDropzone from '@/components/pdps/FileDropzone.vue';
import ReturnedNote from '@/components/pdps/ReturnedNote.vue';
import {
    Dialog,
    DialogDescription,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import {
    deleteEntryFile,
    FILES_PER_ENTRY,
    patchEntryNote,
    uploadEntryFile,
    type ProgressFile,
} from '@/utils/progressFiles';
import { computed, ref, watch } from 'vue';

export type ReturnedEntry = {
    id: number;
    note: string;
    curator_comment?: string | null;
    returned_at?: string | null;
    returned_by?: { id: number; name: string } | null;
    files?: ProgressFile[];
};

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    entry: ReturnedEntry | null;
    skill: string;
    pdpId: number;
    skillId: number;
    index: number;
}>();
// Something was saved (even if not all of it): the entries are reloaded
const emit = defineEmits<{ (e: 'changed'): void }>();

const note = ref('');
// The entry's files on the server (kept up to date while saving), those kept, new ones
const original = ref<ProgressFile[]>([]);
const kept = ref<ProgressFile[]>([]);
const added = ref<File[]>([]);
const saving = ref(false);

const guard = useDiscardGuard({
    open: () => open.value,
    snapshot: () => ({
        note: note.value,
        kept: kept.value.map((f) => f.id),
        added: added.value.length,
    }),
    saving: () => saving.value,
    close: () => (open.value = false),
});

watch(
    () => [open.value, props.entry] as const,
    ([isOpen, entry]) => {
        if (!isOpen || !entry) return;
        note.value = entry.note;
        original.value = [...(entry.files ?? [])];
        kept.value = [...original.value];
        added.value = [];
        guard.markClean();
    },
    { immediate: true },
);

// Above the Progress window, Escape is ours: the discard question first, then this window
useEscapableModal(open, () => {
    if (guard.confirmOpen.value) guard.confirmOpen.value = false;
    else guard.requestClose();
});

const room = computed(() => Math.max(0, FILES_PER_ENTRY - kept.value.length));
const canSubmit = computed(() => !saving.value && !!note.value.trim());

function removeKept(f: ProgressFile) {
    kept.value = kept.value.filter((x) => x.id !== f.id);
}

async function resubmit() {
    const entry = props.entry;
    if (!entry || !canSubmit.value) return;
    saving.value = true;
    const failed: string[] = [];
    let changed = false;
    try {
        // Files first, holding the entry returned; the text goes last and sends it to the
        // mentor, so a failed file never sends it half done
        const keptIds = new Set(kept.value.map((f) => f.id));
        for (const f of original.value) {
            if (keptIds.has(f.id)) continue;
            try {
                await deleteEntryFile(f.id, true);
                changed = true;
                original.value = original.value.filter((x) => x.id !== f.id);
            } catch (e: any) {
                failed.push(`${f.name}: ${e?.message || 'Error'}`);
            }
        }
        const pending = [...added.value];
        for (const f of pending) {
            try {
                const saved = await uploadEntryFile(
                    props.pdpId,
                    props.skillId,
                    props.index,
                    entry.id,
                    f,
                    true,
                );
                changed = true;
                original.value = [...original.value, saved];
                kept.value = [...kept.value, saved];
                added.value = added.value.filter((x) => x !== f);
            } catch (e: any) {
                failed.push(`${f.name}: ${e?.message || 'Error'}`);
            }
        }
        if (failed.length) {
            // Stay here with what is left, to try again or change it: the entry is still
            // returned, the mentor doesn't see it yet
            notifyError(`Not resubmitted yet: ${failed.join('; ')}`);
            return;
        }
        await patchEntryNote(
            props.pdpId,
            props.skillId,
            props.index,
            entry.id,
            note.value.trim(),
        );
        changed = true;
        notifySuccess('Resubmitted · it waits for the mentor’s approval');
        guard.markClean();
        open.value = false;
    } catch (e: any) {
        notifyError('Couldn’t resubmit: ' + (e?.message || 'Error'));
    } finally {
        saving.value = false;
        if (changed) emit('changed');
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogScrollContent
            v-if="entry"
            class="gap-0 p-0 sm:max-w-xl"
            data-test="resubmit-modal"
        >
            <div class="px-6 pt-6 pr-12 pb-4">
                <DialogTitle class="text-lg font-semibold">
                    Edit and resubmit
                </DialogTitle>
                <DialogDescription class="mt-1 text-sm text-muted-foreground">
                    {{ skill }}
                </DialogDescription>
            </div>
            <div class="space-y-4 px-6 pb-5">
                <ReturnedNote
                    v-if="entry.curator_comment"
                    :comment="entry.curator_comment"
                    :by="entry.returned_by?.name"
                    :at="entry.returned_at"
                    active
                />
                <div>
                    <label
                        for="resubmit-note"
                        class="mb-1 block text-sm font-semibold"
                        >Entry</label
                    >
                    <textarea
                        id="resubmit-note"
                        v-model="note"
                        rows="3"
                        class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        :disabled="saving"
                        data-test="resubmit-note"
                    ></textarea>
                </div>
                <div>
                    <div class="mb-1 text-sm font-semibold">
                        Images and files
                        <span class="font-normal text-muted-foreground"
                            >(optional)</span
                        >
                    </div>
                    <FileDropzone
                        v-model="added"
                        :limit="room"
                        :disabled="saving"
                        @problem="notifyError"
                    />
                    <EntryFiles :files="kept" can-remove @remove="removeKept" />
                </div>
                <p class="text-xs text-muted-foreground">
                    You can change the text, add files the mentor asked for, or
                    remove the old ones. The entry goes back to the mentor for
                    approval.
                </p>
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
                    class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="!canSubmit"
                    :title="
                        note.trim() ? undefined : 'The entry can’t be empty'
                    "
                    data-test="resubmit-save"
                    @click="resubmit"
                >
                    {{ saving ? 'Resubmitting…' : 'Resubmit' }}
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogScrollContent>
    </Dialog>
</template>
