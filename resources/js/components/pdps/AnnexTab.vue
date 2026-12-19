<script setup lang="ts">
// Progress & Annex: a sticky skill list (a dot where entries wait for approval;
// the skill in view is highlighted) and every skill in full: criteria, links and
// all entries with their status, files and what you may do with them.
// "Annex preview" shows the PDF as it is downloaded: approved entries as text,
// without statuses, actions or files (files stay in the app).
import HelpTip from '@/components/common/HelpTip.vue';
import CriterionLinkChips from '@/components/pdps/CriterionLinkChips.vue';
import EntryFiles from '@/components/pdps/EntryFiles.vue';
import ReturnedNote from '@/components/pdps/ReturnedNote.vue';
import type { CriterionLink } from '@/utils/criteria';
import { formatKyivDate, formatKyivDateTime } from '@/utils/date';
import { entryCaption, type ProgressFile } from '@/utils/progressFiles';
import {
    Circle,
    CircleCheck,
    Download,
    Lightbulb,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

export type AnnexEntry = {
    id: number;
    note: string;
    status?: 'pending' | 'approved' | 'rejected';
    approved?: boolean;
    created_at: string;
    curator_comment?: string | null;
    returned_by?: { id: number; name: string } | null;
    returned_at?: string | null;
    user?: { id: number; name: string; email: string } | null;
    files?: ProgressFile[];
};
type AnnexCriterion = {
    index: number;
    text: string;
    done?: boolean;
    links?: CriterionLink[];
    entries: AnnexEntry[];
};
type AnnexSkill = {
    id: number;
    skill: string;
    description?: string | null;
    why?: string | null;
    status?: string;
    criteria: AnnexCriterion[];
};

const props = defineProps<{
    selectedPdp: { id: number; title: string } | null;
    annex: { skills?: AnnexSkill[] } | null;
    /** The owner may add entries, delete and resubmit their own (open PDP) */
    canWrite: boolean;
    /** A mentor of this open PDP: approves and returns pending entries */
    canReview: boolean;
    meId?: number | null;
    /** A closed PDP: nothing is approved any more, nothing "waits" */
    closed?: boolean;
    /** The entry being approved or deleted: its buttons wait */
    busyId?: number | null;
    /** The annex PDF is being made: the button waits */
    downloading?: boolean;
    hideHeading?: boolean;
}>();

const emit = defineEmits<{
    (
        e: 'openProgressModal',
        skillId: number,
        criterionIndex: number,
        criterionText: string,
    ): void;
    (e: 'approve', skillId: number, index: number, entry: AnnexEntry): void;
    (e: 'return', skillId: number, index: number, entry: AnnexEntry): void;
    (e: 'delete', skillId: number, index: number, entry: AnnexEntry): void;
    (e: 'resubmit', skillId: number, index: number, entry: AnnexEntry): void;
    (e: 'download'): void;
}>();

const skills = computed<AnnexSkill[]>(() => props.annex?.skills ?? []);
const preview = ref(false);
// "Helen · 21.10.2026" (the time on hover), as in the PDF
const byline = (e: AnnexEntry) =>
    [e.user?.name || 'Deleted user', formatKyivDate(e.created_at)]
        .filter(Boolean)
        .join(' · ');
const PREVIEW_HINT =
    'The annex is the PDF attached to your PDP for the performance review. Only entries approved by a mentor go into it, as text: attached files stay in the app and are not added to the PDF. Turn this on to preview the PDF; turn it off to work with all entries, including waiting and returned ones.';

type Status = 'pending' | 'approved' | 'rejected';
const statusOf = (e: AnnexEntry): Status =>
    e.status ?? (e.approved ? 'approved' : 'pending');
const isApproved = (e: AnnexEntry) => statusOf(e) === 'approved';
// In the preview only what goes into the document
function shown(c: AnnexCriterion) {
    return preview.value ? c.entries.filter(isApproved) : c.entries;
}
const pendingIn = (s: AnnexSkill) =>
    props.closed
        ? 0
        : s.criteria.reduce(
              (n, c) =>
                  n + c.entries.filter((e) => statusOf(e) === 'pending').length,
              0,
          );

const mine = (e: AnnexEntry) => !!props.meId && e.user?.id === props.meId;
const canDelete = (e: AnnexEntry) =>
    props.canWrite && mine(e) && !isApproved(e);
const canResubmit = (e: AnnexEntry) =>
    props.canWrite && mine(e) && statusOf(e) === 'rejected';
const canDecide = (e: AnnexEntry) =>
    props.canReview && statusOf(e) === 'pending';

const STATUS: Record<Status, { label: string; badge: string; bar: string }> = {
    pending: {
        label: 'Waiting for approval',
        badge: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
        bar: 'border-amber-400 dark:border-amber-600',
    },
    approved: {
        label: 'Approved',
        badge: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300',
        bar: 'border-emerald-500 dark:border-emerald-600',
    },
    rejected: {
        label: 'Returned',
        badge: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
        bar: 'border-red-500 dark:border-red-600',
    },
};

const statusLabel = (e: AnnexEntry) =>
    props.closed && statusOf(e) === 'pending'
        ? 'Not approved'
        : STATUS[statusOf(e)].label;
const statusBadge = (e: AnnexEntry) =>
    props.closed && statusOf(e) === 'pending'
        ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'
        : STATUS[statusOf(e)].badge;

function skillBadge(status?: string) {
    if (status === 'Done')
        return 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300';
    if (status === 'In Progress')
        return 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300';
    if (status === 'Blocked')
        return 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300';
    return 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400';
}

// "Why it matters" of a skill, opened by the lightbulb
const whyOpen = reactive<Record<number, boolean>>({});

// The skill in view is highlighted in the list: the last one whose top has
// passed the line near the top of the window
const activeId = ref<number | null>(null);
const sectionEls = new Map<number, HTMLElement>();
function setSection(id: number, el: unknown) {
    if (el instanceof HTMLElement) sectionEls.set(id, el);
    else sectionEls.delete(id);
}
const LINE = 120;
let frame = 0;
// A click in the list: that skill stays highlighted while the page scrolls to it
let clickedUntil = 0;
function track() {
    if (Date.now() < clickedUntil) return;
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        let current: number | null = skills.value[0]?.id ?? null;
        for (const s of skills.value) {
            const el = sectionEls.get(s.id);
            if (el && el.getBoundingClientRect().top <= LINE) current = s.id;
        }
        // At the very bottom the last skill counts, however short it is
        const doc = document.scrollingElement ?? document.documentElement;
        if (
            skills.value.length &&
            doc.scrollHeight > window.innerHeight &&
            doc.scrollTop + window.innerHeight >= doc.scrollHeight - 4
        ) {
            current = skills.value[skills.value.length - 1].id;
        }
        activeId.value = current;
    });
}
function go(id: number) {
    clickedUntil = Date.now() + 1000;
    sectionEls.get(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    activeId.value = id;
}
// The person scrolls again: the list follows the page
function release() {
    clickedUntil = 0;
}
onMounted(() => {
    // Capture: whatever element scrolls (the window or a layout container)
    window.addEventListener('scroll', track, { passive: true, capture: true });
    window.addEventListener('resize', track, { passive: true });
    window.addEventListener('wheel', release, { passive: true });
    window.addEventListener('touchmove', release, { passive: true });
    track();
});
onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    window.removeEventListener('scroll', track, { capture: true });
    window.removeEventListener('resize', track);
    window.removeEventListener('wheel', release);
    window.removeEventListener('touchmove', release);
});
watch([skills, preview], () => nextTick(track));
</script>

<template>
    <template v-if="selectedPdp">
        <h3 v-if="!hideHeading" class="mb-3 text-lg font-semibold">
            {{ selectedPdp.title }}
        </h3>

        <!-- No skills: nothing to preview or download, just say so -->
        <p
            v-if="!skills.length"
            class="py-4 text-center text-sm text-muted-foreground"
            data-test="annex-empty"
        >
            There are no skills in this PDP yet, so the annex is empty.
        </p>
        <div
            v-else
            class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3"
        >
            <span class="inline-flex items-center gap-2">
                <label
                    class="inline-flex cursor-pointer items-center gap-2 text-sm"
                >
                    <input
                        v-model="preview"
                        type="checkbox"
                        class="size-4 rounded border-border"
                        aria-describedby="annex-preview-hint"
                        data-test="annex-preview"
                    />
                    Annex preview
                </label>
                <span id="annex-preview-hint" class="sr-only">{{
                    PREVIEW_HINT
                }}</span>
                <HelpTip
                    align="left"
                    :text="PREVIEW_HINT"
                    data-test="annex-preview-hint"
                />
            </span>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-md bg-primary px-3.5 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:cursor-wait disabled:opacity-60"
                data-test="annex-tab-download"
                :disabled="downloading"
                :aria-busy="downloading"
                @click="emit('download')"
            >
                <Download class="size-4" aria-hidden="true" />
                Download Annex
            </button>
        </div>

        <div
            v-if="skills.length"
            class="grid grid-cols-1 items-start gap-4 md:grid-cols-[13rem_minmax(0,1fr)]"
        >
            <!-- Sticky list of skills -->
            <nav
                data-tour="annex-skills"
                class="rounded-xl border p-2 md:sticky md:top-4 md:max-h-[calc(100vh-2rem)] md:overflow-auto"
                aria-label="Skills"
            >
                <h3
                    class="px-2 pt-1 pb-2 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Skills · {{ skills.length }}
                </h3>
                <ul class="space-y-0.5 text-sm">
                    <li v-for="s in skills" :key="s.id">
                        <a
                            :href="'#skill-' + s.id"
                            class="flex items-center gap-2 rounded-md px-2 py-1.5 transition-colors"
                            :class="
                                activeId === s.id
                                    ? 'bg-primary/10 font-medium text-primary'
                                    : 'hover:bg-muted'
                            "
                            :aria-current="
                                activeId === s.id ? 'location' : undefined
                            "
                            data-test="annex-skill-link"
                            @click.prevent="go(s.id)"
                        >
                            <span class="min-w-0 flex-1 truncate">{{
                                s.skill
                            }}</span>
                            <span
                                v-if="!preview && pendingIn(s)"
                                class="size-2 shrink-0 rounded-full bg-amber-500"
                                :title="`${pendingIn(s)} waiting for approval`"
                                data-test="annex-skill-pending"
                            ></span>
                        </a>
                    </li>
                </ul>
            </nav>

            <!-- Every skill in full -->
            <div class="min-w-0 space-y-4">
                <section
                    v-for="(s, si) in skills"
                    :id="'skill-' + s.id"
                    :key="s.id"
                    :ref="(el) => setSection(s.id, el)"
                    class="scroll-mt-4 rounded-xl border p-5"
                    data-test="annex-skill"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h4
                                class="flex flex-wrap items-center gap-2 text-base font-semibold"
                            >
                                {{ s.skill }}
                                <span
                                    v-if="s.status"
                                    class="rounded-md px-1.5 py-px text-[11px] font-medium"
                                    :class="skillBadge(s.status)"
                                    >{{ s.status }}</span
                                >
                            </h4>
                            <p
                                v-if="s.description"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                {{ s.description }}
                            </p>
                        </div>
                        <button
                            v-if="s.why?.trim()"
                            type="button"
                            class="grid size-7 shrink-0 place-items-center rounded-md border transition-colors"
                            :class="
                                whyOpen[s.id]
                                    ? 'border-amber-400 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'
                                    : 'border-amber-300/70 text-amber-600 hover:bg-amber-50 dark:border-amber-700/60 dark:text-amber-300 dark:hover:bg-amber-950/40'
                            "
                            title="Why it matters"
                            aria-label="Why it matters"
                            :aria-expanded="!!whyOpen[s.id]"
                            @click="whyOpen[s.id] = !whyOpen[s.id]"
                        >
                            <Lightbulb class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                    <div
                        v-if="whyOpen[s.id] && s.why"
                        class="mt-2 rounded-md border-l-4 border-amber-400 bg-amber-50 px-3 py-2 text-[13px] leading-relaxed whitespace-pre-line text-amber-950 dark:border-amber-600 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        {{ s.why }}
                    </div>

                    <p
                        v-if="!s.criteria.length"
                        class="mt-3 border-t pt-3 text-sm text-muted-foreground"
                    >
                        No criteria.
                    </p>
                    <div
                        v-for="(c, ci) in s.criteria"
                        :key="c.index"
                        class="mt-3 border-t pt-3"
                        :data-tour="
                            si === 0 && ci === 0 ? 'annex-criterion' : undefined
                        "
                        data-test="annex-criterion"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-2.5">
                                <CircleCheck
                                    v-if="c.done"
                                    class="mt-0.5 size-4.5 shrink-0 text-emerald-600"
                                    aria-label="Done"
                                />
                                <Circle
                                    v-else
                                    class="mt-0.5 size-4.5 shrink-0 text-muted-foreground/70"
                                    aria-label="Not done"
                                />
                                <div class="min-w-0">
                                    <div class="text-sm">{{ c.text }}</div>
                                    <CriterionLinkChips :links="c.links" />
                                </div>
                            </div>
                            <button
                                v-if="canWrite && !preview"
                                type="button"
                                class="inline-flex shrink-0 items-center gap-1 rounded-md border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                data-test="annex-add-entry"
                                @click="
                                    emit(
                                        'openProgressModal',
                                        s.id,
                                        c.index,
                                        c.text,
                                    )
                                "
                            >
                                <Plus class="size-3.5" aria-hidden="true" />
                                Add Entry
                            </button>
                        </div>

                        <ul v-if="shown(c).length" class="mt-2 space-y-2 pl-7">
                            <li
                                v-for="e in shown(c)"
                                :key="e.id"
                                class="border-l-2 py-1 pl-3"
                                :class="STATUS[statusOf(e)].bar"
                                :data-status="statusOf(e)"
                                data-test="annex-entry"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                                    >
                                        <span
                                            :title="
                                                formatKyivDateTime(e.created_at)
                                            "
                                            >{{ byline(e) }}</span
                                        >
                                        <span
                                            v-if="!preview"
                                            class="rounded-md px-1.5 py-px text-[11px] font-medium"
                                            :class="statusBadge(e)"
                                            >{{ statusLabel(e) }}</span
                                        >
                                    </div>
                                    <div
                                        v-if="!preview"
                                        class="flex shrink-0 items-center gap-1"
                                    >
                                        <button
                                            v-if="canDecide(e)"
                                            type="button"
                                            class="rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                                            title="Approve: the entry goes to the annex and the criterion is marked as done"
                                            :disabled="busyId != null"
                                            data-test="annex-approve"
                                            @click="
                                                emit(
                                                    'approve',
                                                    s.id,
                                                    c.index,
                                                    e,
                                                )
                                            "
                                        >
                                            Approve
                                        </button>
                                        <button
                                            v-if="canDecide(e)"
                                            type="button"
                                            class="rounded-md border bg-background px-2.5 py-1 text-[11px] font-medium hover:bg-muted"
                                            title="Return the entry to the owner with a comment on what to change"
                                            :disabled="busyId != null"
                                            data-test="annex-return"
                                            @click="
                                                emit('return', s.id, c.index, e)
                                            "
                                        >
                                            Return
                                        </button>
                                        <button
                                            v-if="canDelete(e)"
                                            type="button"
                                            class="grid size-7 place-items-center rounded-md text-destructive hover:bg-destructive/10"
                                            aria-label="Delete entry"
                                            title="Delete entry"
                                            :disabled="busyId != null"
                                            data-test="annex-delete"
                                            @click="
                                                emit('delete', s.id, c.index, e)
                                            "
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                </div>
                                <div class="mt-0.5 text-sm whitespace-pre-line">
                                    {{ e.note }}
                                </div>
                                <EntryFiles
                                    v-if="!preview"
                                    :files="e.files ?? []"
                                    :caption="
                                        entryCaption(
                                            e.user?.name,
                                            formatKyivDateTime(e.created_at),
                                        )
                                    "
                                />
                                <template v-if="!preview">
                                    <ReturnedNote
                                        v-if="e.curator_comment"
                                        class="mt-2"
                                        :comment="e.curator_comment"
                                        :by="e.returned_by?.name"
                                        :at="e.returned_at"
                                        :active="statusOf(e) === 'rejected'"
                                    />
                                    <button
                                        v-if="canResubmit(e)"
                                        type="button"
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
                                        data-test="annex-resubmit"
                                        @click="
                                            emit('resubmit', s.id, c.index, e)
                                        "
                                    >
                                        <Pencil
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                        Edit and resubmit
                                    </button>
                                </template>
                            </li>
                        </ul>
                        <p
                            v-else
                            class="mt-1 pl-7 text-sm text-muted-foreground"
                        >
                            {{
                                preview
                                    ? 'No approved entries.'
                                    : 'No entries yet.'
                            }}
                        </p>
                    </div>
                </section>
            </div>
        </div>
    </template>
    <p v-else class="text-sm text-muted-foreground">
        Select a PDP to generate the Annex.
    </p>
</template>
