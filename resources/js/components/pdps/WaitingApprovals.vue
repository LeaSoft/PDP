<script setup lang="ts">
// "Waiting for your approval" at the top of the Mentees tab: your mentees' entries
// by mentee and plan, with the skill, criterion, date, text and files; Approve or
// Return right here. The first 3 are shown, the rest behind "Show N more".
import EntryFiles from '@/components/pdps/EntryFiles.vue';
import ReturnEntryModal, {
    type EntryToReturn,
} from '@/components/pdps/ReturnEntryModal.vue';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { fetchJson } from '@/lib/csrf';
import { formatKyivDateTime } from '@/utils/date';
import { approveEntry, type ProgressFile } from '@/utils/progressFiles';
import { computed, onMounted, ref } from 'vue';

type Waiting = {
    id: number;
    pdp: { id: number; title: string };
    skill: { id: number; name: string };
    criterion: { index: number; text: string };
    note: string;
    files?: ProgressFile[];
    created_at: string;
    owner?: { id: number; name?: string | null; email?: string | null };
};

const FIRST = 3;

// Approved or returned: the PDP cards and the counts follow
const emit = defineEmits<{
    (e: 'changed'): void;
    /** The first load is done: the block has its height */
    (e: 'loaded'): void;
}>();

const items = ref<Waiting[]>([]);
const loaded = ref(false);
const showAll = ref(false);
const busyId = ref<number | null>(null);

// Each approve or return reloads: only the latest answer is shown, so an entry acted
// on can't come back from an older one
let seq = 0;
async function load() {
    const mine = ++seq;
    try {
        const data = await fetchJson('/dashboard/pending-approvals.json');
        if (mine !== seq) return;
        items.value = Array.isArray(data) ? data : [];
    } catch (e: any) {
        if (mine === seq)
            notifyError(
                'Couldn’t load the entries waiting for approval: ' +
                    (e?.message || 'Error'),
            );
    } finally {
        if (!loaded.value) {
            loaded.value = true;
            emit('loaded');
        }
    }
}
onMounted(load);

const shown = computed(() =>
    showAll.value ? items.value : items.value.slice(0, FIRST),
);
const hidden = computed(() => Math.max(0, items.value.length - FIRST));

// Shown entries by mentee and plan, in the order they came (oldest first)
const groups = computed(() => {
    const out: {
        key: string;
        who: string;
        pdp: Waiting['pdp'];
        list: Waiting[];
    }[] = [];
    for (const it of shown.value) {
        const key = `${it.owner?.id ?? 0}:${it.pdp.id}`;
        let g = out.find((x) => x.key === key);
        if (!g) {
            g = {
                key,
                who: it.owner?.name || it.owner?.email || 'Deleted user',
                pdp: it.pdp,
                list: [],
            };
            out.push(g);
        }
        g.list.push(it);
    }
    return out;
});

async function changed() {
    await load();
    emit('changed');
}

async function approve(it: Waiting) {
    if (busyId.value) return;
    busyId.value = it.id;
    try {
        await approveEntry(it.pdp.id, it.skill.id, it.criterion.index, it.id);
        notifySuccess('Approved · the entry appears in the annex');
    } catch (e: any) {
        notifyError('Couldn’t approve the entry: ' + (e?.message || 'Error'));
    } finally {
        busyId.value = null;
        // Approved, or changed meanwhile (returned, deleted): show it as it is now
        await changed();
    }
}

const returnOpen = ref(false);
const returnTarget = ref<EntryToReturn | null>(null);
function openReturn(it: Waiting) {
    returnTarget.value = {
        id: it.id,
        note: it.note,
        files: it.files,
        author: it.owner?.name,
        pdpId: it.pdp.id,
        skillId: it.skill.id,
        skill: it.skill.name,
        index: it.criterion.index,
        criterion: it.criterion.text,
    };
    returnOpen.value = true;
}

defineExpose({ reload: load });
</script>

<template>
    <section
        v-if="loaded && items.length"
        class="mb-4 rounded-xl border border-amber-400 p-4 dark:border-amber-700"
        aria-labelledby="waiting-title"
        data-test="waiting-approvals"
    >
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2
                id="waiting-title"
                class="flex items-center gap-2 font-semibold"
            >
                Waiting for your approval
                <span
                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 tabular-nums dark:bg-amber-900/40 dark:text-amber-200"
                    >{{ items.length }}</span
                >
            </h2>
            <p class="text-xs text-muted-foreground">
                Approved entries appear in the annex of the mentee’s PDP.
            </p>
        </div>

        <div v-for="g in groups" :key="g.key" class="mb-3 last:mb-0">
            <div class="mb-2 flex items-center justify-between gap-2">
                <h3 class="min-w-0 truncate text-sm font-semibold">
                    {{ g.who }} · {{ g.pdp.title }}
                </h3>
                <a
                    :href="`/pdps/${g.pdp.id}`"
                    class="shrink-0 text-sm font-medium text-primary hover:underline"
                    >Open PDP →</a
                >
            </div>
            <ul class="space-y-2">
                <li
                    v-for="it in g.list"
                    :key="it.id"
                    class="rounded-lg border bg-card p-3 text-sm"
                    data-test="waiting-entry"
                >
                    <div class="text-xs text-muted-foreground">
                        {{ it.skill.name }} ·
                        {{ formatKyivDateTime(it.created_at) }}
                    </div>
                    <div class="mt-1">
                        <span class="font-semibold">Criterion:</span>
                        {{ it.criterion.text }}
                    </div>
                    <p class="mt-1 whitespace-pre-line">“{{ it.note }}”</p>
                    <EntryFiles
                        :files="it.files ?? []"
                        :caption="`${g.who} · ${formatKyivDateTime(it.created_at)}`"
                    />
                    <div class="mt-2 flex gap-2">
                        <button
                            type="button"
                            class="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-60"
                            :disabled="busyId !== null"
                            data-test="waiting-approve"
                            @click="approve(it)"
                        >
                            {{ busyId === it.id ? 'Approving…' : 'Approve' }}
                        </button>
                        <button
                            type="button"
                            class="rounded-md border bg-background px-3 py-1.5 text-xs font-medium hover:bg-muted disabled:opacity-60"
                            :disabled="busyId !== null"
                            data-test="waiting-return"
                            @click="openReturn(it)"
                        >
                            Return
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <button
            v-if="hidden"
            type="button"
            class="mt-1 rounded-md border px-3 py-1.5 text-sm hover:bg-muted"
            :aria-expanded="showAll"
            data-test="waiting-more"
            @click="showAll = !showAll"
        >
            {{ showAll ? 'Show less' : `Show ${hidden} more` }}
        </button>

        <ReturnEntryModal
            v-model:open="returnOpen"
            :entry="returnTarget"
            @returned="changed"
        />
    </section>
</template>
