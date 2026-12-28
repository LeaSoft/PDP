<script setup lang="ts">
// "Close PDP": how far the plan got (criteria closed, skills done, approved
// entries), what closing leaves behind (unfinished criteria, entries still waiting
// for approval) and an optional summary shown on the closed PDP.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import {
    Dialog,
    DialogDescription,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDiscardGuard } from '@/composables/useDiscardGuard';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { Check, Lock } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const MAX = 1000;

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    pdp: { id: number; title: string } | null;
    /** The others who see it read-only after closing: the owner and the mentors but you */
    others: string[];
}>();
const emit = defineEmits<{ (e: 'closed'): void }>();

type Stats = {
    criteria: number;
    criteriaDone: number;
    skills: number;
    skillsDone: number;
    approved: number;
    waiting: number;
};
const stats = ref<Stats | null>(null);
const statsFailed = ref(false);
const summary = ref('');
const saving = ref(false);

const guard = useDiscardGuard({
    open: () => open.value,
    snapshot: () => summary.value,
    saving: () => saving.value,
    close: () => (open.value = false),
});
useEscapableModal(open, () => {
    if (guard.confirmOpen.value) guard.confirmOpen.value = false;
    else guard.requestClose();
});

// The numbers are read fresh when the window opens (only the latest answer counts)
let seq = 0;
async function loadStats(pdpId: number) {
    const mine = ++seq;
    stats.value = null;
    statsFailed.value = false;
    try {
        const data = await fetchJson(`/pdps/${pdpId}/annex.json?all=1`);
        if (mine !== seq) return;
        const s: Stats = {
            criteria: 0,
            criteriaDone: 0,
            skills: 0,
            skillsDone: 0,
            approved: 0,
            waiting: 0,
        };
        for (const sk of data?.skills ?? []) {
            s.skills++;
            if (sk.status === 'Done') s.skillsDone++;
            for (const c of sk.criteria ?? []) {
                s.criteria++;
                if (c.done) s.criteriaDone++;
                for (const e of c.entries ?? []) {
                    if (e.status === 'approved') s.approved++;
                    if (e.status === 'pending') s.waiting++;
                }
            }
        }
        stats.value = s;
    } catch {
        if (mine === seq) statsFailed.value = true;
    }
}

watch(
    () => [open.value, props.pdp?.id] as const,
    ([isOpen, id]) => {
        if (!isOpen || !id) return;
        summary.value = '';
        guard.markClean();
        loadStats(id);
    },
    { immediate: true },
);

// Unicode code points, as the server's max:1000 (mb_strlen) counts them
const length = computed(() => [...summary.value.trim()].length);
const canClose = computed(() => !saving.value && length.value <= MAX);
const unfinished = computed(
    () => !!stats.value && stats.value.criteriaDone < stats.value.criteria,
);
const othersText = computed(() => {
    const list = ['you', ...props.others];
    if (list.length === 1) return 'you';
    return `${list.slice(0, -1).join(', ')} and ${list[list.length - 1]}`;
});

async function submit() {
    const pdp = props.pdp;
    if (!pdp || !canClose.value) return;
    saving.value = true;
    try {
        await fetchJson(`/pdps/${pdp.id}/close.json`, {
            method: 'POST',
            body: JSON.stringify({ summary: summary.value.trim() || null }),
        });
        notifySuccess('PDP closed · it is read-only now');
        guard.markClean();
        open.value = false;
        emit('closed');
    } catch (e) {
        notifyError(
            'Couldn’t close the PDP: ' +
                jsonErrorMessage(e, 'please try again'),
        );
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="guard.onOpenChange">
        <DialogScrollContent
            v-if="pdp"
            class="gap-0 p-0 sm:max-w-xl"
            data-test="close-pdp-modal"
        >
            <div class="px-6 pt-6 pr-12 pb-4">
                <DialogTitle class="text-lg font-semibold">
                    Close PDP
                </DialogTitle>
                <DialogDescription class="mt-1 text-sm text-muted-foreground">
                    {{ pdp.title }}
                </DialogDescription>
            </div>

            <div class="space-y-4 px-6 pb-5">
                <div class="grid grid-cols-3 gap-3" data-test="close-pdp-stats">
                    <div
                        v-for="tile in [
                            {
                                value: stats
                                    ? `${stats.criteriaDone} / ${stats.criteria}`
                                    : '…',
                                label: 'criteria closed',
                            },
                            {
                                value: stats
                                    ? `${stats.skillsDone} / ${stats.skills}`
                                    : '…',
                                label: 'skills done',
                            },
                            {
                                value: stats ? String(stats.approved) : '…',
                                label: 'approved entries',
                            },
                        ]"
                        :key="tile.label"
                        class="rounded-xl border px-3 py-3"
                    >
                        <div class="text-xl font-bold tabular-nums">
                            {{ tile.value }}
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ tile.label }}
                        </div>
                    </div>
                </div>
                <p
                    v-if="statsFailed"
                    class="text-xs text-muted-foreground"
                    role="status"
                >
                    Couldn’t count the progress.
                    <button
                        type="button"
                        class="font-medium text-primary hover:underline"
                        @click="loadStats(pdp.id)"
                    >
                        Try again
                    </button>
                </p>

                <p
                    v-if="unfinished"
                    class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                    data-test="close-pdp-unfinished"
                >
                    Not all win criteria are done. You can still close the PDP,
                    for example when the goals changed.
                </p>
                <p
                    v-if="stats && stats.waiting"
                    class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-100"
                    data-test="close-pdp-waiting"
                >
                    <b
                        >{{
                            stats.waiting === 1
                                ? '1 progress entry'
                                : `${stats.waiting} progress entries`
                        }}
                        still waiting for approval.</b
                    >
                    After closing, they can’t be approved and won’t appear in
                    the annex.
                </p>

                <div>
                    <label
                        for="close-pdp-summary"
                        class="mb-1 block text-sm font-semibold"
                        >Summary</label
                    >
                    <textarea
                        id="close-pdp-summary"
                        v-model="summary"
                        rows="3"
                        aria-describedby="close-pdp-summary-hint"
                        class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        :class="length > MAX ? 'border-destructive' : ''"
                        :disabled="saving"
                        data-test="close-pdp-summary"
                    ></textarea>
                    <div
                        id="close-pdp-summary-hint"
                        class="mt-1 flex justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <span
                            >Optional. What was achieved and what’s next. Shown
                            on the closed PDP.</span
                        >
                        <span
                            class="shrink-0 tabular-nums"
                            :class="length > MAX ? 'text-destructive' : ''"
                            >{{ length }} / {{ MAX }}</span
                        >
                    </div>
                </div>

                <p
                    class="flex gap-2 rounded-lg bg-muted px-3 py-2.5 text-xs text-muted-foreground"
                >
                    <Lock class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span>
                        The PDP becomes read-only for {{ othersText }} and moves
                        to Completed. The owner or a mentor can reopen it.
                    </span>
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
                    class="inline-flex items-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="!canClose"
                    :title="
                        length > MAX ? `Up to ${MAX} characters` : undefined
                    "
                    data-test="close-pdp-confirm"
                    @click="submit"
                >
                    <Check class="size-4" aria-hidden="true" />
                    {{ saving ? 'Closing…' : 'Close PDP' }}
                </button>
            </div>
            <DiscardChangesDialog
                v-model:open="guard.confirmOpen.value"
                @discard="guard.discard()"
            />
        </DialogScrollContent>
    </Dialog>
</template>
