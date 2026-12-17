<script setup lang="ts">
import HelpTip from '@/components/common/HelpTip.vue';
import AnnexTab, { type AnnexEntry } from '@/components/pdps/AnnexTab.vue';
import ClosePdpModal from '@/components/pdps/ClosePdpModal.vue';
import CriterionLinkChips from '@/components/pdps/CriterionLinkChips.vue';
import DeletePdpModal from '@/components/pdps/DeletePdpModal.vue';
import EntryFiles from '@/components/pdps/EntryFiles.vue';
import FileDropzone from '@/components/pdps/FileDropzone.vue';
import ManageTab from '@/components/pdps/ManageTab.vue';
import PdpFormModal from '@/components/pdps/modals/PdpFormModal.vue';
import SkillFormModal from '@/components/pdps/modals/SkillFormModal.vue';
import PdpMentorsBar from '@/components/pdps/PdpMentorsBar.vue';
import PdpsLists from '@/components/pdps/PdpsLists.vue';
import ResubmitEntryModal from '@/components/pdps/ResubmitEntryModal.vue';
import ReturnedNote from '@/components/pdps/ReturnedNote.vue';
import ReturnEntryModal, {
    type EntryToReturn,
} from '@/components/pdps/ReturnEntryModal.vue';
import { confirmDialog } from '@/composables/useConfirm';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { getJsPdfCtor } from '@/composables/usePdfExport';
import { usePendingApprovalsCount } from '@/composables/usePendingApprovalsCount';
import AppLayout from '@/layouts/AppLayout.vue';
import { jsonErrorMessage } from '@/lib/csrf';
import { parseCriteriaItems, type CriterionLink } from '@/utils/criteria';
import { formatKyivDate, formatKyivDateTime } from '@/utils/date';
import { etaIsOverdue, formatEta } from '@/utils/eta';
import { getLeaSoftLogoCircular } from '@/utils/images';
import { ensurePdfUnicodeFont } from '@/utils/pdfFont';
import {
    deleteEntryFile,
    entryCaption,
    FILE_ACCEPT,
    fileProblem,
    FILES_PER_ENTRY,
    uploadEntryFile,
    type ProgressFile,
} from '@/utils/progressFiles';
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Check,
    Download,
    ImageIcon,
    Lock,
    Pencil,
    Plus,
    Trash2,
    X,
} from 'lucide-vue-next';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
    type Ref,
} from 'vue';

// Types
export type Pdp = {
    id: number;
    title: string;
    description?: string;
    priority: 'Low' | 'Medium' | 'High';
    eta?: string;
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    skills_count?: number;
    user?: { id: number; name?: string; email: string };
    template_keys?: string[];
    /** Form only: mentors chosen in the PDP modal. */
    mentors?: { id: number; name?: string; email: string }[];
    /** Required when the status is Blocked; shown next to the status. */
    blocked_reason?: string | null;
    /** A draft is visible only to its creator (who owns it until publishing). */
    is_draft?: boolean;
    draft_owner?: { id: number; name?: string; email: string } | null;
    draft_mentors?: { id: number; name?: string; email: string }[];
    /** Mentees' PDPs: entries waiting for your approval and the first of them */
    pending_count?: number;
    first_pending?: { skill_id: number; criterion_index: number } | null;
    /** "Close PDP": when, by whom and the summary (status Done) */
    closed_at?: string | null;
    closed_by?: { id: number; name: string } | null;
    close_summary?: string | null;
};

export type PdpSkill = {
    id: number;
    pdp_id: number;
    skill: string;
    description?: string;
    why?: string | null;
    /** Why is it blocked? (status Blocked) */
    blocked_reason?: string | null;
    criteria?: string;
    pending?: Record<string, number>;
    entries?: Record<string, number>;
    priority: 'Low' | 'Medium' | 'High';
    eta?: string;
    status: 'Planned' | 'In Progress' | 'Done' | 'Blocked';
    order_column?: number;
};

export type TemplateOption = {
    key: string;
    title: string;
    description?: string;
    skills_count: number;
};

interface Curator {
    id: number;
    name?: string;
    email: string;
    /** Professional level title (from the user search). */
    level?: string | null;
}

// State
const pdps = ref<Pdp[]>([]);
const sharedPdps = ref<Pdp[]>([]);
const selectedPdpId = ref<number | null>(null);
const skills = ref<PdpSkill[]>([]);
const curators = ref<Curator[]>([]);
const templateOptions = ref<TemplateOption[]>([]);

// /pdps/{id} renders this page as one PDP (Skills / Progress & Annex tabs);
// /pdps is the list, and a card click opens the PDP page.
const props = defineProps<{ pdpId?: number | null }>();
const isPdpPage = computed(() => Boolean(props.pdpId));
// Set once the PDP lists have loaded, so "not found" is not shown while loading.
const pdpsLoaded = ref(false);
// The PDP list could not be loaded (offline, server error)
const listFailed = ref(false);
async function retryList() {
    listFailed.value = false;
    try {
        await Promise.all([loadPdps(), loadSharedPdps(true)]);
        pdpsLoaded.value = true;
        refreshUnseen();
    } catch {
        listFailed.value = true;
    }
}

// Tabs
const activeTab = ref<'Manage' | 'Annex'>('Manage');

function openPdpPage(id: number) {
    router.visit(`/pdps/${id}`);
}

async function switchTab(tab: 'Manage' | 'Annex') {
    if (activeTab.value === tab) return;
    activeTab.value = tab;
    try {
        const url = new URL(location.href);
        if (tab === 'Annex') url.searchParams.set('tab', 'annex');
        else url.searchParams.delete('tab');
        ['skill', 'criterion', 'entry'].forEach((k) =>
            url.searchParams.delete(k),
        );
        router.replace({
            url: url.pathname + url.search,
            preserveState: true,
            preserveScroll: true,
        });
    } catch {}
    await loadActiveTab();
}

// Set when the open tab failed to load; the tab then offers "Try again"
const tabError = ref(false);

async function loadActiveTab() {
    const id = selectedPdpId.value;
    if (!id) return;
    tabError.value = false;
    try {
        if (activeTab.value === 'Annex') await loadAnnex(id);
        else await loadSkills(id);
    } catch (e: any) {
        tabError.value = true;
        notifyError('Failed to load the PDP: ' + (e?.message || 'Error'));
    }
}

const pageTitle = computed(() => {
    if (!isPdpPage.value) return 'PDP List';
    if (selectedPdp.value) return selectedPdp.value.title;
    return pdpsLoaded.value ? 'PDP not found' : 'PDP';
});
const pageDescription = computed(() =>
    isPdpPage.value
        ? selectedPdp.value
            ? selectedPdp.value.description || undefined
            : pdpsLoaded.value
              ? 'It may have been deleted, or you have no access to it.'
              : undefined
        : 'PDP is a plan that contains a list of skills/tasks to achieve. Open a PDP to work with its skills, progress entries and annex.',
);
const pendingEntries = computed(() =>
    skills.value.reduce(
        (n, s) =>
            n +
            Object.values(s.pending ?? {}).reduce((a, b) => a + Number(b), 0),
        0,
    ),
);
const pdpTabs = computed(() => [
    {
        key: 'Manage' as const,
        label: 'Skills',
        count: skillsLoaded.value
            ? skills.value.length
            : (selectedPdp.value?.skills_count ?? 0),
    },
    // Entries waiting for approval (amber), as in the prototype
    {
        key: 'Annex' as const,
        label: 'Progress & Annex',
        // Nothing can be approved on a closed PDP
        count: isClosed.value ? null : pendingEntries.value || null,
    },
]);

// "Close PDP" sets the status Done; a Done PDP is shown read-only until reopened.
// A draft is never closed (one saved as Done before closing existed stays editable)
const isClosed = computed(
    () => !selectedPdp.value?.is_draft && selectedPdp.value?.status === 'Done',
);
// "Closed on 19.12.2025" (a PDP closed before this was recorded has no date)
const closedOn = computed(() =>
    formatKyivDate(selectedPdp.value?.closed_at ?? undefined),
);
const isDraft = computed(() => !!selectedPdp.value?.is_draft);
// Progress modal rights: owner writes entries, mentor approves/returns; none on a closed PDP
const canWriteEntries = computed(
    () => selectedPdpIsOwner.value && !isClosed.value && !isDraft.value,
);
const canReviewEntries = computed(
    () => selectedPdpIsCurator.value && !isClosed.value,
);

// "Close PDP" opens its window (progress, warnings, an optional summary)
const closeOpen = ref(false);
function closePdp() {
    if (selectedPdp.value) closeOpen.value = true;
}
// Who else sees it read-only once closed: the owner and the mentors, but you
const closeOthers = computed(() => {
    const p = selectedPdp.value as Pdp | null;
    const mine = me.value?.id;
    const names: string[] = [];
    if (p && !selectedPdpIsOwner.value && p.user)
        names.push(p.user.name || p.user.email);
    // The mentors only once loaded for this PDP; otherwise said in general
    if (curatorsState.value === 'ready') {
        for (const c of curators.value)
            if (c.id !== mine) names.push(c.name || c.email);
    } else names.push('its mentors');
    return names;
});
async function afterClosing() {
    await Promise.all([loadPdps(), loadSharedPdps()]).catch(() => {});
    if (selectedPdpId.value) await loadActiveTab().catch(() => {});
}

const reopening = ref(false);
async function reopenPdp() {
    const pdp = selectedPdp.value;
    const id = pdp?.id;
    if (!id || reopening.value) return;
    const ok = await confirmDialog(
        `“${pdp.title}” becomes active again: skills and progress entries can be changed.`,
        { title: 'Reopen PDP?', confirmLabel: 'Reopen' },
    );
    // Another PDP may have been opened while the question was up
    if (!ok || selectedPdpId.value !== id || reopening.value) return;
    reopening.value = true;
    try {
        await http(`/pdps/${id}/reopen.json`, { method: 'POST' });
        notifySuccess('PDP reopened');
        await afterClosing();
    } catch (e: any) {
        notifyError(
            'Failed to reopen the PDP: ' +
                (jsonErrorMessage(e) || 'please try again'),
        );
        // Already reopened by someone else (422): show the PDP as it is now
        if (/not closed/i.test(String(e?.message))) await afterClosing();
    } finally {
        reopening.value = false;
    }
}

function statusBadgeClass(status: string) {
    if (status === 'Done')
        return 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300';
    if (status === 'In Progress')
        return 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300';
    if (status === 'Blocked')
        return 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300';
    return 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400';
}
const { pendingApprovalsCount, refreshPendingApprovalsCount } =
    usePendingApprovalsCount();

// Annex state
const annex = ref<any | null>(null);

// Unseen curator actions (based on unread notifications)
type UnseenType = 'approved' | 'rejected' | 'comment';
const unseenByCriterion = ref<
    Record<string, { ids: number[]; types: UnseenType[] }>
>({});
const unseenTotals = computed(() => {
    let approved = 0;
    let rejected = 0;
    let commented = 0;
    Object.values(unseenByCriterion.value).forEach((v) => {
        // Count unique types per bucket to avoid over-inflating by multiple notifications
        const set = new Set(v.types);
        if (set.has('approved')) approved++;
        if (set.has('rejected')) rejected++;
        if (set.has('comment')) commented++;
    });
    return { approved, rejected, commented };
});

// Aggregation by PDP for list badges in "Your PDPs"
const unseenByPdp = ref<
    Record<number, { approved: number; commented: number }>
>({});

const showPdpModal = ref(false);
const editingPdpId = ref<number | null>(null);
const pdpForm = reactive<Pdp>({
    id: 0,
    title: '',
    description: '',
    priority: 'Medium',
    eta: '',
    status: 'Planned',
    template_keys: [],
});

const showSkillModal = ref(false);
// Names of the PDP's other skills: the modal refuses a repeat
const skillNamesTaken = computed(() =>
    skills.value
        .filter((s) => s.id !== editingSkillId.value)
        .map((s) => s.skill),
);
const editingSkillId = ref<number | null>(null);
const skillForm = reactive<PdpSkill>({
    id: 0,
    pdp_id: 0,
    skill: '',
    description: '',
    why: '',
    criteria: '',
    priority: 'Medium',
    eta: '',
    status: 'Planned',
});

// "Saving…" state of the PDP / skill modals; also blocks a second click
const savingPdp = ref(false);
const savingSkill = ref(false);

function onPdpModalSave(payload: Pdp) {
    if (savingPdp.value) return;
    Object.assign(pdpForm, payload);
    // Write errors are reported inside; what is left is the list reload
    savePdp().catch(() =>
        notifyError(
            'Saved, but the list could not be refreshed. Reload the page.',
        ),
    );
}

function onSkillModalSave(payload: PdpSkill) {
    if (savingSkill.value) return;
    Object.assign(skillForm, payload);
    saveSkill().catch(() =>
        notifyError(
            'Saved, but the list could not be refreshed. Reload the page.',
        ),
    );
}

// Text for a failed write: the server's message (e.g. a Laravel 422) when there is one
function saveErrorText(what: string, e: unknown): string {
    const raw = e instanceof Error ? e.message : '';
    let detail = '';
    try {
        detail = String(JSON.parse(raw)?.message ?? '');
    } catch {
        detail =
            raw.length <= 200 && !raw.trimStart().startsWith('<') ? raw : '';
    }
    detail = detail.trim();
    if (detail && !/[.!?]$/.test(detail)) detail += '.';
    return `Couldn’t save the ${what}${detail ? `: ${detail}` : '.'} Try again.`;
}

/**
 * Runs the PUT/POST of a modal with its "Saving…" state. Only a failed write
 * shows an error and keeps the modal open; reloading the lists afterwards is
 * separate. Returns the response, or undefined when the write failed.
 */
async function writeFromModal<T>(
    saving: Ref<boolean>,
    what: string,
    write: () => Promise<T>,
): Promise<{ result: T } | undefined> {
    saving.value = true;
    try {
        return { result: await write() };
    } catch (e) {
        notifyError(saveErrorText(what, e));
        return undefined;
    } finally {
        saving.value = false;
    }
}

// Progress modal state
const showProgressModal = ref(false);
type ProgressEntry = {
    id: number;
    note: string;
    approved?: boolean;
    status?: 'pending' | 'approved' | 'rejected';
    created_at: string;
    curator_comment?: string | null;
    /** Who returned it and when (the mentor's comment) */
    returned_by?: { id: number; name: string } | null;
    returned_at?: string | null;
    user?: { id: number; name: string; email: string };
    files?: ProgressFile[];
};
const progressState = reactive<{
    pdp_id: number;
    skill_id: number;
    index: number;
    /** Name of the skill and links of the criterion, shown at the top */
    skill: string;
    links: CriterionLink[];
    text: string;
    entries: ProgressEntry[];
    newNote: string;
    /** Files picked for the new entry: uploaded once the entry is added */
    newFiles: File[];
    /** Adding a new entry: creating it, then uploading its files */
    adding: '' | 'entry' | 'files';
    /** Entry getting files from "Add images or files" */
    uploadingFor: number | null;
    removingFileId: number | null;
    loading: boolean;
}>({
    pdp_id: 0,
    skill_id: 0,
    index: 0,
    skill: '',
    links: [],
    text: '',
    entries: [],
    newNote: '',
    newFiles: [],
    adding: '',
    uploadingFor: null,
    removingFileId: null,
    loading: false,
});

// The Progress & Annex tab shows every entry: it follows changes made elsewhere
// …and the skills: the tab's "waiting for approval" count comes from them
function refreshAnnex(): Promise<void> {
    const id = selectedPdpId.value;
    if (!annex.value || !id) return Promise.resolve();
    return Promise.all([loadAnnex(id), loadSkills(id)]).then(
        () => {},
        () => {
            // the tab shows what it had
        },
    );
}

function closeProgressModal() {
    showProgressModal.value = false;
    refreshAnnex();
    // "to approve" / "waiting for approval" marks follow what was done in the modal
    if (selectedPdpId.value)
        loadSkills(selectedPdpId.value).catch(() => {
            // the marks stay as they were
        });
}

useEscapableModal(showProgressModal, closeProgressModal);

// Each opening of the window: work started in an earlier one doesn't touch it
let progressOpenSeq = 0;
function resetProgressWork() {
    progressOpenSeq++;
    progressState.adding = '';
    progressState.uploadingFor = null;
    progressState.removingFileId = null;
}

async function openProgressModal(s: PdpSkill, index: number) {
    resetProgressWork();
    const items = parseCriteriaItems(s.criteria);
    const current = items[index];
    progressState.pdp_id = s.pdp_id;
    progressState.skill_id = s.id;
    progressState.index = index;
    progressState.skill = s.skill;
    progressState.links = current?.links ?? [];
    progressState.text = current?.text || '';
    progressState.entries = [];
    progressState.newNote = '';
    progressState.newFiles = [];
    showProgressModal.value = true;
    await loadProgressEntries();

    // Mark unseen notifications for this criterion as read (so badges disappear)
    try {
        const key = `${s.pdp_id}:${s.id}:${index}`;
        const bucket = unseenByCriterion.value[key];
        if (bucket && Array.isArray(bucket.ids) && bucket.ids.length) {
            await Promise.all(
                bucket.ids.map((id) =>
                    http(`/notifications/${id}/read`, { method: 'POST' }).catch(
                        () => null,
                    ),
                ),
            );
            // Refresh unseen after marking
            await refreshUnseen();
            // Notify global listeners (e.g., NotificationBell) to update counters
            try {
                window.dispatchEvent(new CustomEvent('notifications:changed'));
            } catch {}
        }
    } catch {}
}

// Read in the bell (one, or "Mark all as read"): the approved / commented marks follow
const onNotificationsRead = () => refreshUnseen();
onMounted(() =>
    window.addEventListener('notifications:read', onNotificationsRead),
);
onBeforeUnmount(() =>
    window.removeEventListener('notifications:read', onNotificationsRead),
);

async function openProgressModalFromAnnex(
    skillId: number,
    criterionIndex: number,
    criterionText: string,
) {
    if (!selectedPdp.value) return;
    // Same window as from the skills table: skill name and criterion links too
    const s = skills.value.find((x) => x.id === skillId);
    if (s) return openProgressModal(s, criterionIndex);
    resetProgressWork();
    progressState.pdp_id = selectedPdp.value.id;
    progressState.skill_id = skillId;
    progressState.index = criterionIndex;
    const annexSkill = annex.value?.skills?.find(
        (x: { id: number }) => x.id === skillId,
    );
    progressState.skill = annexSkill?.skill ?? '';
    progressState.links = annexSkill?.criteria?.[criterionIndex]?.links ?? [];
    progressState.text = criterionText;
    progressState.entries = [];
    progressState.newNote = '';
    progressState.newFiles = [];
    showProgressModal.value = true;
    await loadProgressEntries();
}

async function loadProgressEntries() {
    progressState.loading = true;
    try {
        const data = await http(
            `/pdps/${progressState.pdp_id}/skills/${progressState.skill_id}/criteria/${progressState.index}/progress.json`,
        );
        progressState.entries = data.entries || [];
        // keep text from server in case updated
        if (data.criterion?.text) progressState.text = data.criterion.text;
    } catch (e: any) {
        notifyError('Failed to load progress: ' + (e?.message || 'Error'));
    } finally {
        progressState.loading = false;
    }
}

async function addProgressNote() {
    const note = progressState.newNote.trim();
    if (!note || progressState.adding) return;
    const { pdp_id, skill_id, index } = progressState;
    const seq = progressOpenSeq;
    // Still this window (the user may close it and open another criterion meanwhile)
    const here = () => seq === progressOpenSeq;
    progressState.adding = 'entry';
    try {
        let entry: { id: number };
        try {
            entry = await http(
                `/pdps/${pdp_id}/skills/${skill_id}/criteria/${index}/progress.json`,
                { method: 'POST', body: JSON.stringify({ note }) },
            );
        } catch (e: any) {
            notifyError(
                'Failed to add progress entry: ' + (e?.message || 'Error'),
            );
            return;
        }
        // The entry is saved; its files follow one by one (the list stays shown meanwhile)
        const files = [...progressState.newFiles];
        if (here()) progressState.adding = 'files';
        const failed = await uploadFiles(
            pdp_id,
            skill_id,
            index,
            entry.id,
            files,
        );
        if (failed.length)
            notifyError(
                `The entry is added, but some files were not: ${failed.join('; ')}. Use “Add images or files” on the entry to try again.`,
            );
        else notifySuccess('Entry added · it waits for the mentor’s approval');
        if (!here()) return;
        progressState.newNote = '';
        progressState.newFiles = [];
        await loadProgressEntries();
    } finally {
        if (here()) progressState.adding = '';
    }
}

/** Uploads files to an entry one by one; returns "name: reason" of those that failed */
async function uploadFiles(
    pdpId: number,
    skillId: number,
    index: number,
    entryId: number,
    files: File[],
): Promise<string[]> {
    const failed: string[] = [];
    for (const f of files) {
        try {
            await uploadEntryFile(pdpId, skillId, index, entryId, f);
        } catch (e: any) {
            failed.push(`${f.name}: ${e?.message || 'Error'}`);
        }
    }
    return failed;
}

// "Add images or files" on an entry that is not approved yet
async function addFilesToEntry(entryId: number, list: FileList | null) {
    const picked = Array.from(list ?? []);
    if (!picked.length || progressState.uploadingFor) return;
    const problems = picked.map(fileProblem).filter(Boolean);
    let ok = picked.filter((f) => !fileProblem(f));
    // Only as many as the entry still has room for, reported once
    const target = progressState.entries.find((x) => x.id === entryId);
    const has = target?.files?.length ?? 0;
    // A returned entry with new files goes back to the mentor (the server does it)
    const wasReturned = target?.status === 'rejected';
    const room = Math.max(0, FILES_PER_ENTRY - has);
    if (ok.length > room) {
        problems.push(
            `An entry can have up to ${FILES_PER_ENTRY} files: ${ok.length - room} not added`,
        );
        ok = ok.slice(0, room);
    }
    const seq = progressOpenSeq;
    const { pdp_id, skill_id, index } = progressState;
    progressState.uploadingFor = entryId;
    try {
        const failed = await uploadFiles(pdp_id, skill_id, index, entryId, ok);
        const all = [...problems, ...failed];
        if (all.length) notifyError(all.join('. '));
        if (wasReturned && failed.length < ok.length)
            notifySuccess('Sent to the mentor again');
        if (seq === progressOpenSeq) await loadProgressEntries();
    } finally {
        if (seq === progressOpenSeq) progressState.uploadingFor = null;
    }
}

async function removeEntryFile(f: ProgressFile) {
    const ok = await confirmDialog(`Remove “${f.name}” from the entry?`, {
        title: 'Remove file?',
        confirmLabel: 'Remove',
        danger: true,
    });
    if (!ok) return;
    const wasReturned = progressState.entries.some(
        (x) => x.status === 'rejected' && x.files?.some((y) => y.id === f.id),
    );
    progressState.removingFileId = f.id;
    try {
        await deleteEntryFile(f.id);
        if (wasReturned) notifySuccess('Sent to the mentor again');
        await loadProgressEntries();
    } catch (e: any) {
        notifyError('Couldn’t remove the file: ' + (e?.message || 'Error'));
    } finally {
        progressState.removingFileId = null;
    }
}

// Mentors of the open PDP (the owner sees them): entries need one to be approved
const progressHasMentor = computed(() => curators.value.length > 0);

// Your own entry, not approved yet: an approved one is in the annex and stays
function canDeleteEntry(e: ProgressEntry): boolean {
    return (
        canWriteEntries.value &&
        e.status !== 'approved' &&
        !e.approved &&
        !!me.value &&
        e.user?.id === me.value.id
    );
}

async function deleteProgressEntry(e: ProgressEntry) {
    const id = e.id;
    const note = e.note.trim().replace(/\s+/g, ' ');
    const quoted =
        [...note].length > 120 ? [...note].slice(0, 117).join('') + '…' : note;
    const files = e.files?.length ? ' together with its files' : '';
    const ok = await confirmDialog(
        `“${quoted}” will be deleted${files}. The mentor won’t see it anymore.`,
        { title: 'Delete entry?', confirmLabel: 'Delete', danger: true },
    );
    if (!ok) return;
    try {
        await http(
            `/pdps/${progressState.pdp_id}/skills/${progressState.skill_id}/criteria/${progressState.index}/progress/${id}.json`,
            {
                method: 'DELETE',
            },
        );
        await loadProgressEntries();
    } catch (e: any) {
        notifyError('Failed to delete entry: ' + (e?.message || 'Error'));
        // E.g. approved meanwhile: show it as it is now, without the delete icon
        await loadProgressEntries();
    }
    refreshAnnex();
}

async function toggleCriterionDone(s: PdpSkill, index: number, done: boolean) {
    const wasDone = s.status === 'Done';
    try {
        await http(
            `/pdps/${s.pdp_id}/skills/${s.id}/criteria/${index}/done.json`,
            {
                method: 'PATCH',
                body: JSON.stringify({ done }),
            },
        );
    } catch (e: any) {
        notifyError(
            'Failed to update criterion state: ' + (e?.message || 'Error'),
        );
        return;
    }
    // The tick is saved: a failed reload is not a failed update (ticking again would undo it)
    try {
        if (selectedPdpId.value) await loadSkills(selectedPdpId.value);
    } catch (e: any) {
        notifyError('Failed to reload skills: ' + (e?.message || 'Error'));
        return;
    }
    // The last criterion ticked: the server made the skill Done and it moved to the Done group
    const now = skills.value.find((x) => x.id === s.id);
    if (!wasDone && now?.status === 'Done')
        notifySuccess('Skill done · moved to the bottom of the list');
}

// "Return the entry" (ReturnEntryModal): the mentor says what should be changed
const returnOpen = ref(false);
const returnTarget = ref<EntryToReturn | null>(null);
function openReturn(e: ProgressEntry) {
    returnTarget.value = {
        id: e.id,
        note: e.note,
        files: e.files,
        author: e.user?.name,
        pdpId: progressState.pdp_id,
        skillId: progressState.skill_id,
        skill: progressState.skill,
        index: progressState.index,
        criterion: progressState.text,
    };
    returnOpen.value = true;
}
async function onReturned() {
    refreshAnnex();
    await loadProgressEntries();
    // The entry left the approvals queue: update the badge
    await refreshPendingApprovalsCount();
}

// "Edit and resubmit" a returned entry (ResubmitEntryModal)
const resubmitOpen = ref(false);
const resubmitEntry = ref<ProgressEntry | null>(null);
function openResubmit(e: ProgressEntry) {
    resubmitEntry.value = e;
    resubmitOpen.value = true;
}

async function approveProgressEntry(id: number) {
    try {
        await http(
            `/pdps/${progressState.pdp_id}/skills/${progressState.skill_id}/criteria/${progressState.index}/progress/${id}/approve.json`,
            {
                method: 'POST',
            },
        );
    } catch (e: any) {
        notifyError('Failed to approve entry: ' + (e?.message || 'Error'));
        return;
    }
    notifySuccess('Entry approved · the criterion is marked as done');
    // The entries, the badge and the ticked criterion behind the modal; a failure
    // here is not a failed approval
    loadProgressEntries().catch(() => {});
    refreshPendingApprovalsCount().catch(() => {});
    if (selectedPdpId.value)
        loadSkills(selectedPdpId.value).catch(() => {
            // shown on the next load
        });
    // The approved entry goes into the annex: refresh it if it was loaded
    refreshAnnex();
}

// Actions on an entry in the Progress & Annex tab: the same as in the entries
// window, for the criterion the entry belongs to
function targetCriterion(skillId: number, index: number) {
    const s = annex.value?.skills?.find(
        (x: { id: number }) => x.id === skillId,
    );
    progressState.pdp_id = selectedPdpId.value ?? 0;
    progressState.skill_id = skillId;
    progressState.index = index;
    progressState.skill = s?.skill ?? '';
    progressState.text = s?.criteria?.[index]?.text ?? '';
    progressState.links = s?.criteria?.[index]?.links ?? [];
    progressState.entries = [];
}
// The entry being approved or deleted from the tab: its buttons wait
const annexBusyId = ref<number | null>(null);
async function annexApprove(skillId: number, index: number, entry: AnnexEntry) {
    if (annexBusyId.value !== null) return;
    annexBusyId.value = entry.id;
    try {
        targetCriterion(skillId, index);
        await approveProgressEntry(entry.id);
        await refreshAnnex();
    } finally {
        annexBusyId.value = null;
    }
}
function annexReturn(skillId: number, index: number, entry: AnnexEntry) {
    targetCriterion(skillId, index);
    openReturn(entry as ProgressEntry);
}
async function annexDelete(skillId: number, index: number, entry: AnnexEntry) {
    if (annexBusyId.value !== null) return;
    annexBusyId.value = entry.id;
    try {
        targetCriterion(skillId, index);
        await deleteProgressEntry(entry as ProgressEntry);
        await refreshAnnex();
    } finally {
        annexBusyId.value = null;
    }
}
function annexResubmit(skillId: number, index: number, entry: AnnexEntry) {
    targetCriterion(skillId, index);
    openResubmit(entry as ProgressEntry);
}
function onResubmitChanged() {
    refreshAnnex();
    return loadProgressEntries();
}

const xsrf = () => {
    try {
        const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    } catch {
        return '';
    }
};

// Helpers
async function http(url: string, options: RequestInit = {}) {
    const isGet = !options.method || options.method.toUpperCase() === 'GET';
    const headers: HeadersInit = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        // Rely solely on X-XSRF-TOKEN (cookie-based) to avoid stale meta token mismatches
        ...(!isGet
            ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() }
            : {}),
        ...(options.headers || {}),
    };
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers,
    });
    if (!res.ok) {
        const msg = await res.text();
        throw new Error(msg || `Request failed: ${res.status}`);
    }
    if (res.status === 204) return null;
    return res.json();
}

// Loaders
async function loadPdps() {
    // The PDP list shows your drafts too
    pdps.value = await http('/pdps.json?with_drafts=1&with_stats=1');
}

/**
 * strict: a failure is thrown (the list then offers "Try again"). Otherwise (a
 * reload after a save) the list loaded before stays: a failure is never shown as
 * "no mentees"
 */
async function loadSharedPdps(strict = false) {
    try {
        sharedPdps.value = await http('/pdps.shared.json?with_stats=1');
    } catch (e) {
        if (strict) throw e;
    }
}

async function loadTemplateOptions() {
    try {
        const data = await http('/pdps/templates.json');
        templateOptions.value = Array.isArray(data) ? data : [];
    } catch {
        templateOptions.value = [];
    }
}

// False until the open PDP's skills arrive, so the page does not flash "No skills"
const skillsLoaded = ref(false);

async function loadSkills(pdpId: number) {
    skills.value = await http(`/pdps/${pdpId}/skills.json`);
    skillsLoaded.value = true;
    // Refresh unseen indicators after skills loaded
    await refreshUnseen();
}

// 'loading' / 'failed': the read-only mentors row doesn't say "none" then
const curatorsState = ref<'loading' | 'ready' | 'failed'>('loading');
// Only the latest request may write the list: an older answer that comes late
// (another PDP, or sent before a mentor was assigned/removed) is dropped
let curatorsSeq = 0;
async function loadCurators(pdpId: number) {
    const seq = ++curatorsSeq;
    curatorsState.value = 'loading';
    let list: Curator[] = [];
    let state: 'ready' | 'failed' = 'ready';
    try {
        list = await http(`/pdps/${pdpId}/curators.json`);
    } catch {
        state = 'failed';
    }
    if (seq !== curatorsSeq || selectedPdpId.value !== pdpId) return;
    curators.value = list;
    curatorsState.value = state;
}

// Only the latest answer is shown: refreshes after quick actions may cross
let annexSeq = 0;
async function loadAnnex(pdpId: number) {
    const mine = ++annexSeq;
    // Every entry with its status (the tab); the download keeps the approved ones
    const data = await http(`/pdps/${pdpId}/annex.json?all=1`);
    if (mine === annexSeq) annex.value = data;
}

// "Middle QA/QC Engineer Hard Skills" → "Middle_QA_QC_Engineer_Hard_Skills";
// letters of any language stay, anything else becomes one "_"
function filenameSafe(input: string): string {
    const safe = (input || '')
        .normalize('NFC')
        // \p{M}: vowel signs and other marks of Hindi, Thai, Arabic… stay too
        .replace(/[^\p{L}\p{M}\p{N}-]+/gu, '_')
        .replace(/^_+|_+$/g, '');
    // Cut by characters, not UTF-16 units: no half a character at the end
    const cut = Array.from(safe).slice(0, 80).join('').replace(/_+$/, '');
    return cut || 'PDP';
}

// Build a PDF document for the current Annex data (using jsPDF)
async function buildAnnexPdf(JsPDFCtor: any, data: any) {
    const doc = new JsPDFCtor({ unit: 'pt', format: 'a4' });
    await ensurePdfUnicodeFont(doc);
    const margin = 48;
    const pageWidth = doc.internal.pageSize.getWidth();
    const pageHeight = doc.internal.pageSize.getHeight();
    const contentWidth = pageWidth - margin * 2;
    let y = margin;

    function ensureSpace(height: number) {
        if (y + height > pageHeight - margin) {
            doc.addPage();
            // ensure font persists across pages
            try {
                doc.setFont(_pdfFontName, _pdfFontStyle);
            } catch {}
            y = margin;
        }
    }

    function setFontSafe(bold = false) {
        try {
            // Try to use our Unicode font for all text. Bold may not be available, so fall back to normal.
            doc.setFont(_pdfFontName, bold ? 'bold' : _pdfFontStyle);
        } catch {
            try {
                doc.setFont(_pdfFontName, _pdfFontStyle);
            } catch {}
        }
    }

    function addText(text: string, size = 12, bold = false, extraSpacing = 6) {
        if (text == null) return;
        setFontSafe(bold);
        doc.setFontSize(size);
        const lines = doc.splitTextToSize(String(text), contentWidth);
        const lineHeight = size * 1.2;
        ensureSpace(lineHeight * lines.length + extraSpacing);
        doc.text(lines, margin, y);
        y += lineHeight * lines.length + extraSpacing;
    }

    function addHeading(text: string, level: 1) {
        const size = level === 1 ? 18 : 14;
        addText(text, size, true, 10);
    }

    function addSpacer(h = 8) {
        ensureSpace(h);
        y += h;
    }

    if (!data) return doc;
    const pdp = data.pdp || {};

    // Modern header with logo, owner, curators
    const headerHeight = 70;
    ensureSpace(headerHeight);
    // Company logo from public/images (fallback to simple circle if missing)
    try {
        const logo = await getLeaSoftLogoCircular(0);
        if (logo) {
            // Draw the circular logo 40x40 at the left; keep title offset at +48 to align
            doc.addImage(logo, 'PNG', margin, y, 40, 40);
        } else {
            doc.setFillColor(28, 100, 242);
            doc.circle(margin + 20, y + 20, 14, 'F');
            setFontSafe(true);
            doc.setTextColor(255, 255, 255);
            doc.setFontSize(12);
            doc.text('P', margin + 20 - 3.5, y + 24);
            doc.setTextColor(0, 0, 0);
        }
    } catch {
        try {
            doc.setFillColor(28, 100, 242);
            doc.circle(margin + 20, y + 20, 14, 'F');
            setFontSafe(true);
            doc.setTextColor(255, 255, 255);
            doc.setFontSize(12);
            doc.text('P', margin + 20 - 3.5, y + 24);
            doc.setTextColor(0, 0, 0);
        } catch {}
    }

    // Title
    setFontSafe(true);
    doc.setFontSize(18);
    doc.text(`Annex — ${pdp.title || 'PDP'}`, margin + 48, y + 8);

    // Meta + owner/curators under title
    setFontSafe(false);
    doc.setFontSize(11);
    const meta: string[] = [];
    if (pdp.status) meta.push(`Status: ${pdp.status}`);
    if (pdp.priority) meta.push(`Priority: ${pdp.priority}`);
    if (pdp.eta) meta.push(`ETA: ${formatEta(pdp.eta)}`);
    const owner =
        (data && data.owner) || (selectedPdp?.value as any)?.user || null;
    const ownerLine = owner
        ? `Owner: ${owner.name || owner.email || '—'}`
        : selectedPdpIsOwner.value
          ? 'Owner: You'
          : '';
    const curatorsList = Array.isArray(data && data.curators)
        ? (data.curators as any[])
        : curators.value;
    const curatorsLine =
        curatorsList && curatorsList.length
            ? `Mentors: ${curatorsList.map((c: any) => c.name || c.email).join(', ')}`
            : '';
    const metaLine = meta.join(' · ');
    const infoCombined = [metaLine, ownerLine, curatorsLine]
        .filter(Boolean)
        .join('  |  ');
    const lines = doc.splitTextToSize(infoCombined, contentWidth - 48);
    let infoY = y + 26;
    for (const ln of lines) {
        ensureSpace(14);
        doc.text(ln, margin + 48, infoY);
        infoY += 14;
    }
    y = infoY + 6;
    if (pdp.description) addText(String(pdp.description));
    addSpacer(6);

    const skills = Array.isArray(data.skills) ? data.skills : [];
    if (!skills.length) {
        addText('There are no skills in this PDP.');
        return doc;
    }

    for (const s of skills) {
        addHeading(s.skill || 'Skill', 2);
        if (s.description) addText(String(s.description));

        // As in the tab's "Annex preview": every criterion with its links, then
        // its approved entries ("Helen · 21.10.2026" and the text) or a note that
        // there are none. Attached files stay in the app and are not added.
        const crit = Array.isArray(s.criteria) ? s.criteria : [];
        if (!crit.length) addText('No criteria.', 11, false, 6);
        for (const c of crit) {
            addText(`• ${String(c.text || '')}`, 12, true, 2);
            const links: CriterionLink[] = Array.isArray(c.links)
                ? c.links
                : [];
            if (links.length)
                addText(
                    `Links: ${links.map((l) => (l.title ? `${l.title} (${l.url})` : l.url)).join(', ')}`,
                    9,
                    false,
                    2,
                );
            const entries = Array.isArray(c.entries) ? c.entries : [];
            if (!entries.length) addText('No approved entries.', 10, false, 4);
            for (const e of entries) {
                const by = [
                    e.user?.name || 'Deleted user',
                    formatKyivDate(e.created_at),
                ]
                    .filter(Boolean)
                    .join(' · ');
                addText(by, 10, false, 2);
                if (e.note) addText(String(e.note), 11, false, 6);
            }
        }
        addSpacer(6);
    }

    return doc;
}

// "Download Annex" (the header and the Progress & Annex tab): the PDF of the
// approved entries, read fresh from the server, named after the plan. All it
// needs is taken for that PDP, so opening another one meanwhile changes nothing.
const downloadingAnnexFor = ref<number | null>(null);
const downloadingAnnex = computed(
    () =>
        downloadingAnnexFor.value !== null &&
        downloadingAnnexFor.value === selectedPdpId.value,
);
async function downloadCurrentPdpAnnex() {
    const pdp = selectedPdp.value;
    if (!pdp || downloadingAnnexFor.value === pdp.id) return;
    const isOwner = selectedPdpIsOwner.value;
    downloadingAnnexFor.value = pdp.id;
    try {
        const [JsPDFCtor, data, mentors] = await Promise.all([
            getJsPdfCtor(),
            // Approved entries only: what the document holds
            http(`/pdps/${pdp.id}/annex.json`),
            // Its mentors are named in the PDF; without them it still goes
            http(`/pdps/${pdp.id}/curators.json`).catch(() => []),
        ]);
        const payload = {
            ...(data || {}),
            owner: (pdp as any)?.user || (isOwner ? { name: 'You' } : null),
            curators: Array.isArray(mentors) ? mentors : [],
        };
        const doc = await buildAnnexPdf(JsPDFCtor, payload);
        const name = `Annex_${filenameSafe(pdp.title)}.pdf`;
        doc.save(name);
        // Every skill is a section of the PDF (with "No approved entries." if so)
        const n = Array.isArray(data?.skills) ? data.skills.length : 0;
        notifySuccess(
            `${name} downloaded · ${n === 1 ? '1 skill' : `${n} skills`}`,
        );
    } catch (e: any) {
        const text = String(e?.message || '');
        // A JSON error gives its message; an HTML error page is not shown
        const reason =
            jsonErrorMessage(e) ||
            (text && !/^\s*</.test(text) && text.length < 200
                ? text
                : 'please try again');
        notifyError(`Couldn’t download the annex: ${reason}`);
    } finally {
        if (downloadingAnnexFor.value === pdp.id)
            downloadingAnnexFor.value = null;
    }
}

// PDP modal
// Mentors the PDP had when the modal opened: Save adds/removes only the difference
let mentorsOnOpen: Curator[] = [];
// Loading of those mentors for the PDP modal
const pdpMentorsState = ref<'loading' | 'ready' | 'error'>('ready');
const deletingPdp = ref(false);

const page = usePage();
const me = computed(
    () =>
        (page.props as any).auth?.user as
            | { id: number; name: string; email: string }
            | undefined,
);

// "PDP for" in the PDP modal: you for your own / new PDPs, else the PDP's owner
const pdpModalOwner = computed(() => {
    const id = editingPdpId.value;
    const draft = id
        ? pdps.value.find((p) => p.id === id && p.is_draft)
        : undefined;
    if (draft) {
        // "PDP for" of a draft is chosen in the modal; this is only its fallback
        const o = draft.draft_owner;
        return {
            name: o ? o.name || o.email : 'Not chosen',
            email: o?.email,
            isMe: !o || o.id === me.value?.id,
        };
    }
    const shared = id ? sharedPdps.value.find((p) => p.id === id) : undefined;
    if (shared?.user) {
        return {
            name: shared.user.name || shared.user.email,
            email: shared.user.email,
            isMe: false,
        };
    }
    return {
        name: me.value?.name || me.value?.email || 'You',
        email: me.value?.email,
        isMe: true,
    };
});
// Only the owner can change mentors (the API allows only them)
const pdpModalIsDraft = computed(() =>
    pdps.value.some((p) => p.id === editingPdpId.value && p.is_draft),
);
// Only the owner can change mentors (the API allows only them); for a draft, its creator
const pdpModalCanEditMentors = computed(
    () => pdpModalIsDraft.value || pdpModalOwner.value.isMe,
);

// Publish a draft: "PDP for" and the mentors start seeing it
const publishingDraftId = ref<number | null>(null);
async function publishDraft(p: Pdp) {
    if (publishingDraftId.value) return;
    publishingDraftId.value = p.id;
    try {
        await http(`/pdps/${p.id}/publish.json`, { method: 'POST' });
        const who = [p.draft_owner, ...(p.draft_mentors ?? [])]
            .filter((u, i, a) => u && a.findIndex((x) => x?.id === u.id) === i)
            .map((u) => (u!.id === me.value?.id ? 'you' : u!.name || u!.email));
        notifySuccess(`Published · visible to ${who.join(', ')}`);
    } catch (e) {
        let msg = '';
        try {
            const body = JSON.parse(e instanceof Error ? e.message : '');
            msg = Object.values(body?.errors ?? {})
                .map((v) => (v as string[])[0])
                .join('. ');
            if (!msg) msg = body?.message ?? '';
        } catch {
            // not JSON
        }
        notifyError(
            msg
                ? `Can’t publish yet: ${msg}. Open “Edit draft” to fix it.`
                : 'Couldn’t publish the draft. Try again.',
        );
        publishingDraftId.value = null;
        return;
    }
    // Published. A failed reload keeps the lists as they were (strict: not
    // emptied), so the open PDP is not shown as "not found"
    try {
        await Promise.all([loadPdps(), loadSharedPdps(true)]);
        if (selectedPdpId.value === p.id) {
            // Yours, or one you mentor: you see the mentors. Made for someone else
            // without you as a mentor: the API refuses (403), so don't ask
            if (selectedPdpIsOwner.value || selectedPdpIsCurator.value)
                await loadCurators(p.id);
            else {
                curators.value = [];
                curatorsState.value = 'ready';
            }
        }
    } catch {
        notifyError(
            'Published, but couldn’t refresh the PDP list. Reload the page.',
        );
    } finally {
        publishingDraftId.value = null;
    }
}

// People pickers in the PDP modal: the whole team (up to 100), you first, with levels
async function searchUsers(q: string): Promise<Curator[]> {
    const data = await http(
        '/users.search.json?include_me=1&limit=100&q=' + encodeURIComponent(q),
    );
    return Array.isArray(data) ? data : [];
}

// Approved or returned in "Waiting for your approval": the cards' "to approve" and the
// menu badge follow. Only the latest reload counts; a failed one keeps the cards.
let approvalsSeq = 0;
async function onApprovalsChanged() {
    const seq = ++approvalsSeq;
    await Promise.all([
        http('/pdps.shared.json?with_stats=1')
            .then((data) => {
                if (seq === approvalsSeq && Array.isArray(data))
                    sharedPdps.value = data;
            })
            .catch(() => {}),
        refreshPendingApprovalsCount(),
    ]);
}

// "N to approve" on a mentee's PDP: open its first entry waiting for approval
function openApproval(p: Pdp) {
    const f = p.first_pending;
    router.visit(
        f
            ? `/pdps/${p.id}?skill=${f.skill_id}&criterion=${f.criterion_index}`
            : `/pdps/${p.id}`,
    );
}

// "Add PDP" opens the Create PDP page
function openCreatePdp() {
    router.visit('/pdps/new');
}

function openEditPdp(p: Pdp) {
    // A closed PDP is read-only: it is reopened first ("Reopen" on its banner)
    if (!p.is_draft && p.status === 'Done') {
        notifyError('The PDP is closed. Reopen it to make changes.');
        return;
    }
    editingPdpId.value = p.id;
    mentorsOnOpen = [];
    Object.assign(pdpForm, {
        ...p,
        template_keys: [],
        mentors: [],
        blocked_reason: p.blocked_reason ?? '',
        draft_owner: p.draft_owner ?? null,
    });
    const own = pdps.value.some((x) => x.id === p.id);
    pdpMentorsState.value = own ? 'loading' : 'ready';
    showPdpModal.value = true;
    if (!own) return;
    // The picker and Save wait until the mentors are loaded
    http(`/pdps/${p.id}/curators.json`)
        .then((list: Curator[]) => {
            if (editingPdpId.value !== p.id || !showPdpModal.value) return;
            mentorsOnOpen = Array.isArray(list) ? list : [];
            pdpForm.mentors = [...mentorsOnOpen];
            pdpMentorsState.value = 'ready';
        })
        .catch(() => {
            if (editingPdpId.value !== p.id || !showPdpModal.value) return;
            pdpMentorsState.value = 'error';
        });
}

/** Adds and removes mentors so the PDP has exactly `wanted`. Returns false if any call failed. */
async function syncMentors(pdpId: number, wanted: Curator[], had: Curator[]) {
    const add = wanted.filter((u) => !had.some((h) => h.id === u.id));
    const remove = had.filter((h) => !wanted.some((u) => u.id === h.id));
    const results = await Promise.allSettled([
        ...add.map((u) =>
            http(`/pdps/${pdpId}/assign-curator.json`, {
                method: 'POST',
                body: JSON.stringify({ email: u.email }),
            }),
        ),
        ...remove.map((u) =>
            http(`/pdps/${pdpId}/curators/${u.id}.json`, { method: 'DELETE' }),
        ),
    ]);
    return results.every((r) => r.status === 'fulfilled');
}

async function savePdp() {
    if (!pdpForm.title.trim()) {
        notifyError('Please enter the plan name');
        return;
    }
    const payload: Record<string, unknown> = {
        title: pdpForm.title,
        description: pdpForm.description,
        priority: pdpForm.priority,
        eta: pdpForm.eta,
        status: pdpForm.status,
        blocked_reason:
            pdpForm.status === 'Blocked'
                ? (pdpForm.blocked_reason ?? '')
                : null,
    };
    // Draft: "PDP for" and the whole mentor list go with the PUT (one atomic change)
    const savingDraft = !!editingPdpId.value && pdpModalIsDraft.value;
    if (savingDraft) {
        payload.owner_id = pdpForm.draft_owner?.id ?? null;
        if (pdpMentorsState.value === 'ready')
            payload.mentor_ids = (pdpForm.mentors ?? []).map((m) => m.id);
    }
    if (!editingPdpId.value) {
        payload.template_keys = Array.isArray(pdpForm.template_keys)
            ? pdpForm.template_keys
            : [];
    }
    const body = JSON.stringify(payload);
    const editingId = editingPdpId.value;
    const written = await writeFromModal(savingPdp, 'PDP', () =>
        editingId
            ? http(`/pdps/${editingId}.json`, { method: 'PUT', body })
            : http('/pdps.json', { method: 'POST', body }),
    );
    if (!written) return;
    const pdpIdForMentors = editingId ?? written.result?.id;
    // Only mentors the modal actually showed are changed (not when loading failed);
    // a draft's mentors were already saved with the PUT
    if (
        !savingDraft &&
        pdpModalCanEditMentors.value &&
        pdpMentorsState.value === 'ready' &&
        pdpIdForMentors
    ) {
        // Save stays locked until the mentors are saved too: a second click
        // would send the PDP again (a duplicate PDP when creating)
        savingPdp.value = true;
        try {
            const ok = await syncMentors(
                pdpIdForMentors,
                pdpForm.mentors ?? [],
                editingId ? mentorsOnOpen : [],
            );
            if (!ok)
                notifyError(
                    'The PDP is saved, but some mentors could not be updated. Check the mentors and try again.',
                );
            if (selectedPdpId.value === pdpIdForMentors)
                await loadCurators(pdpIdForMentors).catch(() => {});
        } finally {
            savingPdp.value = false;
        }
    }
    // A draft's mentors went with the PUT: the bar shows them again
    if (savingDraft && editingId && selectedPdpId.value === editingId)
        loadCurators(editingId).catch(() => {});
    if (!editingId) {
        const created = written.result;
        if (!isPdpPage.value) {
            showPdpModal.value = false;
            router.visit(`/pdps/${created.id}`);
            return;
        }
        selectedPdpId.value = created.id;
        loadCurators(created.id);
    }
    showPdpModal.value = false;
    await Promise.all([loadPdps(), loadSharedPdps()]);
    if (selectedPdpId.value) {
        if (activeTab.value === 'Manage') {
            await loadSkills(selectedPdpId.value);
        } else {
            await loadAnnex(selectedPdpId.value);
        }
    }
}

// "Delete PDP" in Edit PDP → Danger zone (the owner only). A PDP asks for the
// reason (DeletePdpModal); a draft, which only you see, just for a confirmation.
const deleteOpen = ref(false);
const deleteTarget = ref<{ id: number; title: string } | null>(null);
const deleteOwnerName = ref('');
const deleteOthers = ref<string[]>([]);
const pdpModalCanDelete = computed(() =>
    pdps.value.some((p) => p.id === editingPdpId.value),
);
async function requestDeletePdp(id: number) {
    const p = pdps.value.find((x) => x.id === id);
    if (!p || deletingPdp.value) return;
    if (p.is_draft) {
        const ok = await confirmDialog(
            `“${p.title}” and its skills are deleted for good.`,
            { title: 'Delete draft?', confirmLabel: 'Delete', danger: true },
        );
        if (ok) await deletePdpRequest(id, null);
        return;
    }
    deleteTarget.value = { id: p.id, title: p.title };
    deleteOwnerName.value = pdpModalOwner.value.name;
    // The mentors the Edit PDP window loaded; if it couldn't, said in general
    deleteOthers.value =
        pdpMentorsState.value === 'ready'
            ? mentorsOnOpen.map((m) => m.name || m.email)
            : ['its mentors'];
    deleteOpen.value = true;
}

async function deletePdpRequest(
    id: number,
    why: { reason: string; comment: string } | null,
) {
    if (deletingPdp.value) return;
    deletingPdp.value = true;
    try {
        await http(`/pdps/${id}.json`, {
            method: 'DELETE',
            body: why ? JSON.stringify(why) : undefined,
        });
    } catch (e: any) {
        notifyError(
            'Couldn’t delete the PDP: ' +
                (jsonErrorMessage(e) || 'please try again'),
        );
        return;
    } finally {
        deletingPdp.value = false;
    }
    deleteOpen.value = false;
    notifySuccess(why ? 'PDP deleted' : 'Draft deleted');
    if (editingPdpId.value === id) {
        showPdpModal.value = false;
        editingPdpId.value = null;
    }
    if (isPdpPage.value && selectedPdpId.value === id) {
        router.visit('/pdps');
        return;
    }
    if (selectedPdpId.value === id) selectedPdpId.value = null;
    await loadPdps();
}

// Skills modal
function openCreateSkill() {
    if (!selectedPdpId.value) return;
    editingSkillId.value = null;
    skillModalFocus.value = null;
    Object.assign(skillForm, {
        id: 0,
        pdp_id: selectedPdpId.value,
        skill: '',
        description: '',
        why: '',
        blocked_reason: '',
        criteria: '',
        entries: {},
        priority: 'Medium',
        eta: '',
        status: 'Planned',
    });
    showSkillModal.value = true;
}

// Criteria the Edit Skill form opened with: the server refuses the save if they changed since
let skillCriteriaOnOpen = '';
// Field to focus when the Skill window opens (the ETA chip opens it on the date)
const skillModalFocus = ref<'eta' | null>(null);
function openEditSkill(s: PdpSkill, focus?: 'eta') {
    editingSkillId.value = s.id;
    skillCriteriaOnOpen = s.criteria ?? '';
    skillModalFocus.value = focus ?? null;
    Object.assign(skillForm, { ...s, blocked_reason: s.blocked_reason ?? '' });
    showSkillModal.value = true;
}

async function saveSkill() {
    if (!selectedPdpId.value) return;
    if (!skillForm.skill.trim()) {
        notifyError('Please fill the "Skill to achieve" field');
        return;
    }
    // Criteria come from the modal as JSON: [{ text, links?, done, comment?, from }]
    const body = JSON.stringify({
        skill: skillForm.skill,
        description: skillForm.description,
        why: skillForm.why ?? '',
        blocked_reason:
            skillForm.status === 'Blocked'
                ? (skillForm.blocked_reason ?? '')
                : '',
        criteria: skillForm.criteria,
        ...(editingSkillId.value ? { criteria_base: skillCriteriaOnOpen } : {}),
        priority: skillForm.priority,
        eta: skillForm.eta,
        status: skillForm.status,
    });
    const pdpId = selectedPdpId.value;
    const skillId = editingSkillId.value;
    const written = await writeFromModal(savingSkill, 'skill', () =>
        skillId
            ? http(`/pdps/${pdpId}/skills/${skillId}.json`, {
                  method: 'PUT',
                  body,
              })
            : http(`/pdps/${pdpId}/skills.json`, { method: 'POST', body }),
    );
    if (!written) return;
    showSkillModal.value = false;
    await loadSkills(selectedPdpId.value);
}

async function deleteSkill(id: number) {
    if (!selectedPdpId.value) return;
    {
        const name = skills.value.find((s) => s.id === id)?.skill;
        const ok = await confirmDialog(
            `${name ? `“${name}”` : 'The skill'} and its progress entries will be deleted. This action can’t be undone.`,
            { title: 'Delete skill?', confirmLabel: 'Delete', danger: true },
        );
        if (!ok) return;
    }
    const pdpId = selectedPdpId.value;
    try {
        await http(`/pdps/${pdpId}/skills/${id}.json`, { method: 'DELETE' });
    } catch {
        notifyError('Couldn’t delete the skill. Try again.');
        return;
    }
    notifySuccess('Skill deleted');
    loadSkills(pdpId).catch(() =>
        notifyError(
            'Deleted, but the list could not be refreshed. Reload the page.',
        ),
    );
}

// derived flags are handled in child components
const selectedPdp = computed(() => {
    const id = selectedPdpId.value;
    if (!id) return null;
    return (
        pdps.value.find((p) => p.id === id) ||
        sharedPdps.value.find((p) => p.id === id) ||
        null
    );
});
const selectedPdpIsOwner = computed(() => {
    const id = selectedPdpId.value;
    if (!id) return false;
    return pdps.value.some((p) => p.id === id);
});
const selectedPdpIsCurator = computed(() => {
    const id = selectedPdpId.value;
    if (!id) return false;
    return sharedPdps.value.some((p) => p.id === id);
});
const selectedPdpIsEditable = computed(
    () => selectedPdpIsOwner.value || selectedPdpIsCurator.value,
);

// Search query for the mentor / share pickers in ManageTab; an empty query lists the first users
const curatorEmail = ref('');
const userOptions = ref<Curator[]>([]);
// The query `userOptions` belong to: Enter picks the first match only when they are current
const userOptionsFor = ref<string | null>(null);
let userSearchTimer: number | null = null;

// Runs only while the "Assign mentor" / "Share PDP" picker is open (it asks on open),
// not on every page load
function searchPickerUsers(v: string) {
    if (userSearchTimer) clearTimeout(userSearchTimer as any);
    userSearchTimer = window.setTimeout(async () => {
        try {
            // The whole team (up to 100), you first, with levels
            const data = await http(
                '/users.search.json?include_me=1&limit=100&q=' +
                    encodeURIComponent(v.trim()),
            );
            // A slower, older search must not overwrite newer results
            if (v !== curatorEmail.value) return;
            userOptions.value = Array.isArray(data) ? data : [];
            userOptionsFor.value = v;
        } catch {
            if (v !== curatorEmail.value) return;
            userOptions.value = [];
            userOptionsFor.value = v;
        }
    }, 200);
}
watch(curatorEmail, (v) => searchPickerUsers(v));

async function shareToUser(u: Curator) {
    if (!selectedPdpId.value) return;
    if (!selectedPdpIsOwner.value) {
        notifyError('Only the owner can share the PDP');
        return;
    }
    // A shared copy can't be taken back, so confirm the recipient
    const pdpId = selectedPdpId.value;
    const title = selectedPdp.value?.title;
    const who = u.name || u.email;
    const ok = await confirmDialog(
        `${who} gets their own copy of ${title ? `“${title}”` : 'this PDP'}. You can’t take it back.`,
        { title: 'Share PDP?', confirmLabel: 'Share' },
    );
    if (!ok) return;
    try {
        await http(`/pdps/${pdpId}/transfer.json`, {
            method: 'POST',
            body: JSON.stringify({ user_id: u.id }),
        });
        notifySuccess(
            `A copy of ${title ? `“${title}”` : 'this PDP'} is shared with ${who}`,
        );
        curatorEmail.value = '';
    } catch (e: any) {
        notifyError('Failed to share: ' + (e?.message || 'Error'));
    }
}

onMounted(async () => {
    let deepPdp: number | null = null;
    let deepSkill: number | null = null;
    let deepCriterion: number | null = null;
    let wantCreate = false;
    try {
        const params = new URLSearchParams(location.search);
        wantCreate = params.get('create') === '1';
        const tab = params.get('tab')?.toLowerCase();
        const oldPdp = parseInt(params.get('pdp') || '', 10);
        if (!isPdpPage.value && Number.isFinite(oldPdp) && oldPdp > 0) {
            // Old links (/pdps?tab=annex&pdp=…, notifications, bookmarks) open the PDP page
            const next = new URLSearchParams();
            if (tab === 'annex') next.set('tab', 'annex');
            for (const k of ['skill', 'criterion', 'entry']) {
                const v = params.get(k);
                if (v != null) next.set(k, v);
            }
            const qs = next.toString();
            router.visit(`/pdps/${oldPdp}${qs ? '?' + qs : ''}`, {
                replace: true,
            });
            return;
        }
        if (isPdpPage.value && tab === 'annex') activeTab.value = 'Annex';
        const p = isPdpPage.value ? Number(props.pdpId) : NaN;
        const s = parseInt(params.get('skill') || '', 10);
        const c = parseInt(params.get('criterion') || '', 10);
        deepPdp = Number.isFinite(p) && p > 0 ? p : null;
        deepSkill = Number.isFinite(s) && s > 0 ? s : null;
        deepCriterion = Number.isFinite(c) && c >= 0 ? c : null;
        // Force Manage tab if deep-link provided to open progress modal
        if (deepPdp && deepSkill != null && deepCriterion != null) {
            activeTab.value = 'Manage';
        }
    } catch {}
    // Old links (/pdps?create=1) open the Create PDP page
    if (wantCreate) {
        router.visit('/pdps/new', { replace: true });
        return;
    }
    try {
        await Promise.all([
            loadPdps(),
            loadSharedPdps(true),
            loadTemplateOptions(),
        ]);
    } catch {
        // The list offers "Try again"; a PDP page says so in a toast
        listFailed.value = true;
        if (isPdpPage.value)
            notifyError(
                'Couldn’t load the PDP. Refresh the page to try again.',
            );
        return;
    }
    pdpsLoaded.value = true;
    // Ensure unseen badges are available on initial page open (without deep links)
    if (!deepPdp) {
        await refreshUnseen();
    }
    // No such PDP, or no access: the page says so
    if (
        deepPdp &&
        ![...pdps.value, ...sharedPdps.value].some((x) => x.id === deepPdp)
    )
        return;
    if (deepPdp) {
        selectedPdpId.value = deepPdp;
        // The owner manages the mentors; a mentor sees them read-only
        loadCurators(deepPdp);
        // Skills are needed on both tabs (tab count, progress-modal deep links)
        try {
            await loadSkills(deepPdp);
        } catch (e: any) {
            tabError.value = activeTab.value === 'Manage';
            notifyError('Failed to load the PDP: ' + (e?.message || 'Error'));
        }
        // A direct link to the annex of a PDP (dashboard link, product tour) must load it
        if (activeTab.value === 'Annex') await loadActiveTab();
        await refreshUnseen();
        if (deepSkill && deepCriterion != null) {
            const s = skills.value.find((sk) => sk.id === deepSkill);
            if (s) {
                openProgressModal(s, deepCriterion);
            }
        }
    }
});

// Helpers: Unseen curator actions via notifications
function parseUnseenType(t: string | undefined | null): UnseenType | null {
    const v = String(t || '').toLowerCase();
    if (v.includes('approve') || v === 'success' || v === 'approved')
        return 'approved';
    if (v.includes('reject') || v === 'warning' || v === 'rejected')
        return 'rejected';
    if (v.includes('comment') || v === 'info') return 'comment';
    return null;
}

// Only the latest answer counts: an older one must not bring back read marks
let unseenSeq = 0;
async function refreshUnseen() {
    const mine = ++unseenSeq;
    try {
        const data = await http('/notifications.unread.json');
        if (mine !== unseenSeq) return;
        const map: Record<string, { ids: number[]; types: UnseenType[] }> = {};
        const byPdp: Record<number, { approved: number; commented: number }> =
            {};
        const arr = Array.isArray(data) ? data : [];
        for (const n of arr) {
            const url: string = n?.url || '';
            try {
                const u = new URL(url, location.origin);
                // New links: /pdps/{id}?skill=…; older notifications: /pdps?pdp={id}&skill=…
                const fromPath = u.pathname.match(/^\/pdps\/(\d+)\/?$/);
                const pdp = parseInt(
                    fromPath ? fromPath[1] : u.searchParams.get('pdp') || '',
                    10,
                );
                const skill = parseInt(u.searchParams.get('skill') || '', 10);
                const criterion = parseInt(
                    u.searchParams.get('criterion') || '',
                    10,
                );
                // Badges come from progress notifications, which always name a skill;
                // "New PDP for you" / "A PDP was shared with you" are not comments
                if (!Number.isFinite(pdp) || !Number.isFinite(skill)) continue;

                // Per-PDP counters (only approved/commented requested for list badges)
                const t = parseUnseenType(n?.type);
                if (!byPdp[pdp]) byPdp[pdp] = { approved: 0, commented: 0 };
                if (t === 'approved') byPdp[pdp].approved += 1;
                if (t === 'comment') byPdp[pdp].commented += 1;

                // Per-criterion only for currently selected PDP
                if (
                    Number.isFinite(skill) &&
                    Number.isFinite(criterion) &&
                    pdp === selectedPdpId.value
                ) {
                    const key = `${pdp}:${skill}:${criterion}`;
                    const type = t;
                    if (!map[key]) map[key] = { ids: [], types: [] };
                    if (Number.isFinite(n?.id)) map[key].ids.push(Number(n.id));
                    if (type) map[key].types.push(type);
                }
            } catch {
                // ignore parse errors
            }
        }
        unseenByCriterion.value = map;
        unseenByPdp.value = byPdp;
    } catch {
        if (mine !== unseenSeq) return;
        unseenByCriterion.value = {};
        unseenByPdp.value = {};
    }
}
</script>

<template>
    <Head :title="pageTitle" />

    <AppLayout
        :title="pageTitle"
        :description="pageDescription"
        :back="isPdpPage ? { label: 'PDP List', href: '/pdps' } : undefined"
    >
        <template v-if="isPdpPage && selectedPdp" #header-meta>
            <span
                class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                :class="
                    isClosed
                        ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                        : statusBadgeClass(selectedPdp.status)
                "
                data-test="pdp-status-badge"
                >{{ isClosed ? 'Closed' : selectedPdp.status }}</span
            >
            <span v-if="selectedPdp.is_draft">· Draft</span>
            <span>{{ selectedPdp.priority }} priority</span>
            <span
                v-if="selectedPdp.eta"
                :class="
                    !isClosed && etaIsOverdue(selectedPdp.eta)
                        ? 'font-medium text-red-600 dark:text-red-400'
                        : ''
                "
                :title="
                    !isClosed && etaIsOverdue(selectedPdp.eta)
                        ? 'The ETA has passed'
                        : undefined
                "
                >· ETA {{ formatEta(selectedPdp.eta) }}</span
            >
            <span v-if="selectedPdpIsCurator && (selectedPdp as any).user">
                · Owner:
                {{
                    (selectedPdp as any).user.name ||
                    (selectedPdp as any).user.email
                }}
            </span>
        </template>

        <!-- Progress & Annex, md up: no scroll box here, so its skill list sticks to the window -->
        <div
            class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4 md:p-6"
            :class="{
                'md:overflow-visible': isPdpPage && activeTab === 'Annex',
            }"
        >
            <!-- PDP List: a card click opens the PDP page -->
            <PdpsLists
                v-if="!isPdpPage"
                :pdps="pdps"
                :shared-pdps="sharedPdps"
                :selected-pdp-id="null"
                active-tab="Manage"
                :unseen-by-pdp="unseenByPdp"
                :me-id="me?.id ?? null"
                :publishing-id="publishingDraftId"
                :to-approve="pendingApprovalsCount"
                :loaded="pdpsLoaded"
                :load-failed="listFailed"
                @retry="retryList"
                @publishDraft="publishDraft"
                @selectPdp="openPdpPage"
                @selectPdpFromShared="openPdpPage"
                @openCreatePdp="openCreatePdp"
                @openApproval="openApproval"
                @approvalsChanged="onApprovalsChanged"
                @openEditPdp="openEditPdp"
            />

            <!-- PDP page -->
            <template v-else-if="selectedPdp">
                <!-- Draft: visible only to its creator until published -->
                <div
                    v-if="isDraft"
                    class="flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-foreground dark:bg-amber-950/40"
                    data-test="pdp-draft-banner"
                >
                    <Lock
                        class="size-4 flex-none text-amber-700 dark:text-amber-300"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <b>Draft — only you can see it.</b>
                        After publishing, it’s visible to
                        {{
                            selectedPdp.draft_owner
                                ? selectedPdp.draft_owner.id === me?.id
                                    ? 'you'
                                    : selectedPdp.draft_owner.name ||
                                      selectedPdp.draft_owner.email
                                : 'the person in “PDP for”'
                        }}{{
                            selectedPdp.draft_mentors?.length
                                ? ' and the mentors'
                                : ''
                        }}.
                    </div>
                    <button
                        type="button"
                        class="rounded-lg bg-primary px-3 py-1.5 text-[13px] font-medium text-primary-foreground hover:opacity-90 disabled:opacity-60"
                        :disabled="publishingDraftId === selectedPdp.id"
                        data-test="pdp-draft-publish"
                        @click="publishDraft(selectedPdp)"
                    >
                        {{
                            publishingDraftId === selectedPdp.id
                                ? 'Publishing…'
                                : 'Publish'
                        }}
                    </button>
                    <HelpTip
                        text="The person in “PDP for” and the mentors will see the PDP. Both are required to publish."
                    />
                </div>

                <!-- Blocked: the reason, for the owner and the mentors -->
                <div
                    v-if="
                        selectedPdp.status === 'Blocked' &&
                        selectedPdp.blocked_reason
                    "
                    class="flex items-start gap-2 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200"
                    data-test="pdp-blocked-reason"
                >
                    <Lock class="mt-0.5 size-4 flex-none" aria-hidden="true" />
                    <span class="min-w-0 break-words"
                        ><b>Blocked:</b> {{ selectedPdp.blocked_reason }}</span
                    >
                </div>
                <!-- Closed PDP (status Done): read-only until reopened -->
                <div
                    v-if="isClosed"
                    class="flex flex-wrap items-center gap-3 rounded-xl bg-[#e8f6ee] px-4 py-3 text-sm text-[#17774a] dark:bg-[#11281c] dark:text-[#6fdba4]"
                    data-test="pdp-closed-banner"
                >
                    <Check class="mt-0.5 size-4 flex-none self-start" />
                    <div class="min-w-0 flex-1">
                        <div>
                            <b
                                >Closed<template v-if="closedOn">
                                    on {{ closedOn }}</template
                                ><template v-if="selectedPdp.closed_by?.name">
                                    by
                                    {{ selectedPdp.closed_by.name }}</template
                                >.</b
                            >
                            The PDP is read-only.
                        </div>
                        <p
                            v-if="selectedPdp.close_summary"
                            class="mt-1 break-words whitespace-pre-line text-foreground/80"
                            data-test="pdp-close-summary"
                        >
                            “{{ selectedPdp.close_summary }}”
                        </p>
                    </div>
                    <button
                        v-if="selectedPdpIsEditable"
                        type="button"
                        class="self-start rounded-lg border border-current/30 bg-background px-3 py-1 text-[13px] font-medium text-foreground hover:bg-muted disabled:opacity-60"
                        :disabled="reopening"
                        data-test="pdp-reopen"
                        @click="reopenPdp"
                    >
                        {{ reopening ? 'Reopening…' : 'Reopen' }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div
                        v-if="!selectedPdpIsOwner"
                        class="flex flex-wrap items-center gap-1.5 text-sm"
                        data-test="pdp-mentors-readonly"
                    >
                        <span class="text-muted-foreground">Mentors:</span>
                        <span
                            v-for="c in curators"
                            :key="c.id"
                            class="rounded-full border px-2.5 py-0.5 text-[13px]"
                            :title="c.email"
                            >{{
                                c.id === me?.id ? 'You' : c.name || c.email
                            }}</span
                        >
                        <span
                            v-if="curatorsState === 'loading'"
                            class="text-muted-foreground"
                            >…</span
                        >
                        <span
                            v-else-if="curatorsState === 'failed'"
                            class="text-muted-foreground"
                            >couldn’t load</span
                        >
                        <span
                            v-else-if="!curators.length"
                            class="text-muted-foreground"
                            >none</span
                        >
                    </div>
                    <PdpMentorsBar
                        v-if="selectedPdpIsOwner"
                        :curators="curators"
                        :curator-email="curatorEmail"
                        :user-options="userOptions"
                        :options-ready="userOptionsFor === curatorEmail"
                        :read-only="isClosed"
                        :hide-share="isDraft"
                        :me-id="me?.id ?? null"
                        @shareToUser="shareToUser"
                        @editMentors="openEditPdp(selectedPdp as any)"
                        @update:curatorEmail="(val) => (curatorEmail = val)"
                        @open="searchPickerUsers(curatorEmail)"
                    />
                    <!-- Phones: the actions fill their own row -->
                    <div
                        class="flex w-full flex-wrap items-center gap-2 md:ml-auto md:w-auto [&>*]:flex-1 md:[&>*]:flex-none"
                        data-tour="pdp-actions"
                    >
                        <button
                            v-if="selectedPdpIsEditable && !isClosed"
                            type="button"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-medium whitespace-nowrap hover:bg-muted"
                            @click="openEditPdp(selectedPdp as any)"
                        >
                            <Pencil class="size-4" />
                            {{ isDraft ? 'Edit draft' : 'Edit PDP' }}
                        </button>
                        <span
                            v-if="
                                selectedPdpIsEditable && !isClosed && !isDraft
                            "
                            class="inline-flex items-center gap-1.5"
                        >
                            <button
                                type="button"
                                class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-medium whitespace-nowrap hover:bg-muted md:flex-none"
                                data-test="close-pdp"
                                @click="closePdp"
                            >
                                <Check class="size-4" />
                                Close PDP
                            </button>
                            <HelpTip
                                text="Close the PDP when the plan is finished or the goals changed: it becomes read-only and moves to Completed. The owner or a mentor can reopen it."
                            />
                        </span>
                        <button
                            type="button"
                            data-tour="annex-download"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-medium whitespace-nowrap hover:bg-muted disabled:cursor-wait disabled:opacity-60"
                            :disabled="downloadingAnnex"
                            :aria-busy="downloadingAnnex"
                            @click="downloadCurrentPdpAnnex"
                        >
                            <Download class="size-4" />
                            Download Annex
                        </button>
                    </div>
                </div>

                <div
                    role="tablist"
                    aria-label="PDP sections"
                    class="inline-flex w-fit max-w-full gap-1 overflow-x-auto rounded-[10px] border p-1"
                >
                    <button
                        v-for="t in pdpTabs"
                        :key="t.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === t.key"
                        :data-test="`pdp-tab-${t.key.toLowerCase()}`"
                        class="inline-flex items-center gap-1.5 rounded-[7px] px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition-colors"
                        :class="
                            activeTab === t.key
                                ? 'bg-primary text-white'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="switchTab(t.key)"
                    >
                        {{ t.label }}
                        <span
                            v-if="t.count !== null"
                            class="inline-block min-w-5 rounded-[9px] px-1.5 text-center text-xs"
                            :class="
                                activeTab === t.key
                                    ? 'bg-white/25 text-white'
                                    : t.key === 'Annex'
                                      ? 'bg-amber-100 font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'
                                      : 'bg-muted text-muted-foreground'
                            "
                            :title="
                                t.key === 'Annex'
                                    ? 'Entries waiting for approval'
                                    : undefined
                            "
                            >{{ t.count }}</span
                        >
                    </button>
                </div>

                <div
                    class="rounded-xl border border-sidebar-border/70 p-5 shadow-sm dark:border-sidebar-border"
                >
                    <template v-if="activeTab === 'Manage'">
                        <p
                            v-if="tabError"
                            class="text-sm text-muted-foreground"
                            data-test="tab-error"
                        >
                            Couldn’t load the skills.
                            <button
                                type="button"
                                class="ml-1 font-medium text-primary"
                                @click="loadActiveTab"
                            >
                                Try again
                            </button>
                        </p>
                        <p
                            v-else-if="!skillsLoaded"
                            class="text-sm text-muted-foreground"
                        >
                            Loading…
                        </p>
                        <ManageTab
                            v-else
                            :selected-pdp="selectedPdp as any"
                            :selected-pdp-is-editable="selectedPdpIsEditable"
                            :read-only="isClosed"
                            :skills="skills"
                            :unseen-by-criterion="unseenByCriterion"
                            :unseen-totals="unseenTotals"
                            :approver="canReviewEntries"
                            @openCreateSkill="openCreateSkill"
                            @openEditSkill="openEditSkill"
                            @deleteSkill="deleteSkill"
                            @openProgressModal="openProgressModal"
                            @toggleCriterionDone="toggleCriterionDone"
                        />
                    </template>

                    <p
                        v-else-if="tabError"
                        class="text-sm text-muted-foreground"
                        data-test="tab-error"
                    >
                        Couldn’t load the annex.
                        <button
                            type="button"
                            class="ml-1 font-medium text-primary"
                            @click="loadActiveTab"
                        >
                            Try again
                        </button>
                    </p>
                    <p v-else-if="!annex" class="text-sm text-muted-foreground">
                        Loading…
                    </p>
                    <AnnexTab
                        v-else
                        hide-heading
                        :selected-pdp="selectedPdp as any"
                        :annex="annex"
                        :can-write="canWriteEntries"
                        :can-review="canReviewEntries"
                        :me-id="me?.id ?? null"
                        :closed="isClosed"
                        :busy-id="annexBusyId"
                        @openProgressModal="openProgressModalFromAnnex"
                        @approve="annexApprove"
                        @return="annexReturn"
                        @delete="annexDelete"
                        @resubmit="annexResubmit"
                        :downloading="downloadingAnnex"
                        @download="downloadCurrentPdpAnnex"
                    />
                </div>
            </template>

            <!-- No such PDP or no access: the title and the description say so -->
            <span
                v-else-if="pdpsLoaded"
                hidden
                data-test="pdp-not-found"
            ></span>

            <!-- PDP Modal -->
            <PdpFormModal
                v-model:open="showPdpModal"
                :saving="savingPdp"
                :form="pdpForm"
                :editing-id="editingPdpId"
                :template-options="templateOptions"
                :owner="pdpModalOwner"
                :can-edit-mentors="pdpModalCanEditMentors"
                :search-users="searchUsers"
                @save="onPdpModalSave"
                :mentors-state="pdpMentorsState"
                :is-draft="pdpModalIsDraft"
                :me="me ?? null"
                :deleting="deletingPdp"
                :can-delete="pdpModalCanDelete"
                @request-delete="requestDeletePdp"
            />
            <DeletePdpModal
                v-model:open="deleteOpen"
                :pdp="deleteTarget"
                :owner-name="deleteOwnerName"
                :others="deleteOthers"
                :deleting="deletingPdp"
                @delete="
                    (v) =>
                        deletePdpRequest(v.id, {
                            reason: v.reason,
                            comment: v.comment,
                        })
                "
            />

            <!-- Skill Modal -->
            <SkillFormModal
                v-model:open="showSkillModal"
                :saving="savingSkill"
                :form="skillForm"
                :pdp-title="selectedPdp?.title"
                :taken-names="skillNamesTaken"
                :focus="skillModalFocus"
                @save="onSkillModalSave"
            />

            <!-- Criterion Progress Modal: skill, criterion with its links, entries with
                 their files and status; the owner adds an entry with images and files -->
            <div
                v-if="showProgressModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            >
                <div
                    class="flex max-h-[calc(100dvh-2rem)] w-full max-w-xl flex-col rounded-xl border border-border bg-background shadow-xl"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="progress-title"
                    data-test="progress-modal"
                >
                    <div
                        class="flex items-center justify-between px-6 pt-5 pb-3"
                    >
                        <h2 id="progress-title" class="text-lg font-semibold">
                            Progress entries
                        </h2>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted"
                            aria-label="Close"
                            @click="closeProgressModal"
                        >
                            <X class="size-4" />
                        </button>
                    </div>

                    <div
                        class="min-h-0 flex-1 space-y-4 overflow-y-auto px-6 pb-4"
                    >
                        <div v-if="progressState.skill">
                            <div class="mb-1 text-sm font-semibold">Skill</div>
                            <div class="text-sm" data-test="progress-skill">
                                {{ progressState.skill }}
                            </div>
                        </div>

                        <div>
                            <div class="mb-1 text-sm font-semibold">
                                Criterion
                            </div>
                            <div class="rounded-md bg-muted px-3 py-2 text-sm">
                                {{ progressState.text }}
                                <CriterionLinkChips
                                    :links="progressState.links"
                                />
                            </div>
                        </div>

                        <div>
                            <div
                                class="mb-1 flex items-center gap-2 text-sm font-semibold"
                            >
                                Entries
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                                    >{{
                                        progressState.loading
                                            ? '…'
                                            : progressState.entries.length
                                    }}</span
                                >
                            </div>
                            <p
                                v-if="progressState.loading"
                                class="text-sm text-muted-foreground"
                            >
                                Loading…
                            </p>
                            <p
                                v-else-if="!progressState.entries.length"
                                class="text-sm text-muted-foreground"
                            >
                                No entries yet.
                            </p>
                            <ul v-else class="space-y-3">
                                <li
                                    v-for="e in progressState.entries"
                                    :key="e.id"
                                    class="border-l-2 py-1 pl-3"
                                    :class="{
                                        'border-amber-400':
                                            e.status === 'pending',
                                        'border-emerald-500':
                                            e.status === 'approved',
                                        'border-red-400':
                                            e.status === 'rejected',
                                    }"
                                    data-test="progress-entry"
                                >
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                                        >
                                            <span
                                                >{{
                                                    e.user?.name ||
                                                    'Deleted user'
                                                }}
                                                ·
                                                {{
                                                    formatKyivDateTime(
                                                        e.created_at,
                                                    )
                                                }}</span
                                            >
                                            <span
                                                class="inline-flex items-center rounded-md px-1.5 py-px text-[11px] font-medium"
                                                :class="{
                                                    'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300':
                                                        e.status === 'approved',
                                                    'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300':
                                                        e.status === 'pending',
                                                    'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300':
                                                        e.status === 'rejected',
                                                }"
                                                >{{
                                                    e.status === 'approved'
                                                        ? 'Approved'
                                                        : e.status ===
                                                            'rejected'
                                                          ? 'Returned'
                                                          : 'Waiting for approval'
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            class="flex shrink-0 items-center gap-1"
                                        >
                                            <button
                                                v-if="
                                                    e.status === 'pending' &&
                                                    canReviewEntries
                                                "
                                                class="rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-emerald-700 dark:bg-emerald-600 dark:hover:bg-emerald-500"
                                                title="Approve: the entry goes to the annex and the criterion is marked as done"
                                                data-test="entry-approve"
                                                @click="
                                                    approveProgressEntry(e.id)
                                                "
                                            >
                                                Approve
                                            </button>
                                            <button
                                                v-if="
                                                    e.status === 'pending' &&
                                                    canReviewEntries
                                                "
                                                class="rounded-md border bg-background px-2.5 py-1 text-[11px] font-medium hover:bg-muted"
                                                title="Return the entry to the owner with a comment on what to change"
                                                data-test="entry-return"
                                                @click="openReturn(e)"
                                            >
                                                Return
                                            </button>
                                            <button
                                                v-if="canDeleteEntry(e)"
                                                class="grid size-7 place-items-center rounded-md text-destructive hover:bg-destructive/10"
                                                aria-label="Delete entry"
                                                title="Delete entry"
                                                data-test="entry-delete"
                                                @click="deleteProgressEntry(e)"
                                            >
                                                <Trash2 class="size-4" />
                                            </button>
                                        </div>
                                    </div>
                                    <div
                                        class="mt-0.5 text-sm whitespace-pre-line"
                                    >
                                        {{ e.note }}
                                    </div>

                                    <EntryFiles
                                        :files="e.files ?? []"
                                        :caption="
                                            entryCaption(
                                                e.user?.name,
                                                formatKyivDateTime(
                                                    e.created_at,
                                                ),
                                            )
                                        "
                                        :can-remove="
                                            canWriteEntries &&
                                            e.status === 'pending'
                                        "
                                        :removing-id="
                                            progressState.removingFileId
                                        "
                                        @remove="removeEntryFile"
                                    />
                                    <label
                                        v-if="
                                            canWriteEntries &&
                                            e.status === 'pending'
                                        "
                                        class="mt-2 inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-primary hover:underline has-[:disabled]:cursor-wait has-[:disabled]:opacity-60"
                                        data-test="entry-add-files"
                                    >
                                        <ImageIcon
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        {{
                                            progressState.uploadingFor === e.id
                                                ? 'Uploading…'
                                                : 'Add images or files'
                                        }}
                                        <input
                                            type="file"
                                            multiple
                                            class="sr-only"
                                            :accept="FILE_ACCEPT"
                                            :disabled="
                                                progressState.uploadingFor !==
                                                null
                                            "
                                            @change="
                                                addFilesToEntry(
                                                    e.id,
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).files,
                                                );
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value = '';
                                            "
                                        />
                                    </label>

                                    <ReturnedNote
                                        v-if="e.curator_comment"
                                        class="mt-2"
                                        :comment="e.curator_comment"
                                        :by="e.returned_by?.name"
                                        :at="e.returned_at"
                                        :active="e.status === 'rejected'"
                                    />
                                    <button
                                        v-if="
                                            e.status === 'rejected' &&
                                            canWriteEntries &&
                                            e.user?.id === me?.id
                                        "
                                        type="button"
                                        class="mt-2 inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-muted"
                                        data-test="entry-resubmit"
                                        @click="openResubmit(e)"
                                    >
                                        <Pencil
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                        Edit and resubmit
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <template v-if="canWriteEntries">
                            <div>
                                <label
                                    for="progress-new-entry"
                                    class="mb-1 block text-sm font-semibold"
                                    >New entry</label
                                >
                                <textarea
                                    id="progress-new-entry"
                                    v-model="progressState.newNote"
                                    rows="3"
                                    class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                                    placeholder="Describe what was done / intermediate result"
                                    :disabled="!!progressState.adding"
                                    data-test="progress-new-note"
                                ></textarea>
                            </div>
                            <div>
                                <div class="mb-1 text-sm font-semibold">
                                    Images and files
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >(optional)</span
                                    >
                                </div>
                                <FileDropzone
                                    v-model="progressState.newFiles"
                                    :disabled="!!progressState.adding"
                                    @problem="notifyError"
                                />
                            </div>
                            <p
                                class="text-xs text-muted-foreground"
                                data-test="progress-hint"
                            >
                                {{
                                    progressHasMentor
                                        ? 'The entry and its files go to the mentor for approval. Approved entries appear in the annex.'
                                        : 'Assign a mentor to get entries approved for the annex.'
                                }}
                            </p>
                        </template>
                    </div>

                    <div class="flex justify-end gap-2 border-t px-6 py-4">
                        <button
                            type="button"
                            class="rounded-md border px-4 py-2 text-sm hover:bg-muted"
                            @click="closeProgressModal"
                        >
                            Close
                        </button>
                        <button
                            v-if="canWriteEntries"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="
                                !!progressState.adding ||
                                !progressState.newNote.trim()
                            "
                            :title="
                                progressState.newNote.trim()
                                    ? undefined
                                    : 'Describe what was done first'
                            "
                            data-test="progress-add"
                            @click="addProgressNote"
                        >
                            <Plus class="size-4" aria-hidden="true" />
                            {{
                                progressState.adding === 'files'
                                    ? 'Uploading…'
                                    : progressState.adding
                                      ? 'Adding…'
                                      : 'Add Entry'
                            }}
                        </button>
                    </div>
                </div>
            </div>
            <ReturnEntryModal
                v-model:open="returnOpen"
                :entry="returnTarget"
                @returned="onReturned"
            />
            <ClosePdpModal
                v-model:open="closeOpen"
                :pdp="selectedPdp"
                :others="closeOthers"
                @closed="afterClosing"
            />
            <ResubmitEntryModal
                v-model:open="resubmitOpen"
                :entry="resubmitEntry"
                :skill="progressState.skill"
                :pdp-id="progressState.pdp_id"
                :skill-id="progressState.skill_id"
                :index="progressState.index"
                @changed="onResubmitChanged"
            />
        </div>
    </AppLayout>
</template>
