<script setup lang="ts">
// Create PDP page (/pdps/new): People → Plan → Skills, with a sticky Summary.
// Publish needs "PDP for" and a mentor; a draft (visible only to you) needs a name.
import DiscardChangesDialog from '@/components/common/DiscardChangesDialog.vue';
import MentorsPicker, {
    type PickedUser,
} from '@/components/common/MentorsPicker.vue';
import SavingLabel from '@/components/common/SavingLabel.vue';
import CriterionLinkChips from '@/components/pdps/CriterionLinkChips.vue';
import WhyItMatters from '@/components/pdps/WhyItMatters.vue';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import AppLayout from '@/layouts/AppLayout.vue';
import { fetchJson, jsonErrorMessage } from '@/lib/csrf';
import { parseCriteriaItems, type ParsedCriterion } from '@/utils/criteria';
import { initials } from '@/utils/initials';
import { statusBadgeClass } from '@/utils/status';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

type TemplateSkill = {
    key: string;
    skill: string;
    description?: string | null;
    why?: string | null;
    criteria?: string | null;
    /** Parsed win criteria (with links), set when the templates load */
    items?: ParsedCriterion[];
};
type Template = {
    key: string;
    title: string;
    description?: string | null;
    skills_count: number;
    skills?: TemplateSkill[];
};

const TITLE_MAX = 255;
const DESC_MAX = 2000;
const REASON_MAX = 500;
const STATUSES = ['Planned', 'In Progress', 'Blocked'] as const;
const TPL_HINT =
    'Pick a template to pre-fill skills. Open “View skills” to read them; untick the skills you don’t need. You can also add skills later.';
const BACK = { label: 'PDP List', href: '/pdps' };

const page = usePage();
const me = computed<PickedUser | null>(() => {
    const u = (page.props as any).auth?.user;
    return u ? { id: u.id, name: u.name, email: u.email } : null;
});

// Form
const owner = ref<PickedUser[]>([]);
const mentors = ref<PickedUser[]>([]);
const form = reactive({
    title: '',
    priority: 'Medium' as 'Low' | 'Medium' | 'High',
    eta: '',
    status: 'Planned' as (typeof STATUSES)[number],
    blockedReason: '',
    description: '',
});
// Templates: ticked templates, unticked skills ("<tpl>:<skill>"), opened "View skills"
const templates = ref<Template[]>([]);
const templatesState = ref<'loading' | 'ready' | 'error'>('loading');
const pickedTemplates = ref<string[]>([]);
const untickedSkills = ref<string[]>([]);
const openedTemplates = ref<string[]>([]);

const errors = reactive<Record<string, string>>({});
const submitting = ref<'publish' | 'draft' | null>(null);
// "Add yourself as a mentor" happens once, when someone else is chosen in "PDP for"
let addedMeAsMentor = false;

const ownerId = computed(() => owner.value[0]?.id ?? null);
const isMe = (u?: PickedUser | null) => !!u && u.id === me.value?.id;
const nameOf = (u: PickedUser) => u.name || u.email;

// Owner can't be their own mentor
watch(ownerId, (id) => {
    delete errors.owner;
    if (id != null) mentors.value = mentors.value.filter((m) => m.id !== id);
    if (
        id != null &&
        me.value &&
        id !== me.value.id &&
        !addedMeAsMentor &&
        !mentors.value.some((m) => isMe(m))
    ) {
        mentors.value = [...mentors.value, me.value];
        addedMeAsMentor = true;
    }
});
watch(mentors, () => delete errors.mentors);
watch(
    () => form.title,
    () => delete errors.title,
);
watch(
    () => form.blockedReason,
    () => delete errors.blocked,
);
watch(
    () => form.eta,
    () => delete errors.eta,
);

const mentorsHint = computed(() => {
    const own = owner.value[0];
    if (!own)
        return 'They approve progress entries. You can add several mentors.';
    if (isMe(own))
        return 'They approve your progress entries. You can add several mentors.';
    return mentors.value.some((m) => isMe(m))
        ? 'The PDP will appear in your Mentees’ PDPs.'
        : 'Add yourself as a mentor: you created this PDP and need to keep access to it.';
});

// Skills
const skillId = (t: Template, k: TemplateSkill) => `${t.key}:${k.key}`;

/**
 * Ticked skills in order, each skill once (the server copies a skill key once,
 * even when several templates have it), plus "also in" notes for the repeats.
 */
const picked = computed(() => {
    const seen = new Map<string, string>(); // skill key → first template's title
    const list: { tpl: Template; skill: TemplateSkill }[] = [];
    const dupOf: Record<string, string> = {};
    for (const t of templates.value) {
        if (!pickedTemplates.value.includes(t.key)) continue;
        for (const k of t.skills ?? []) {
            if (untickedSkills.value.includes(skillId(t, k))) continue;
            const first = seen.get(k.key);
            if (first) {
                dupOf[skillId(t, k)] = first;
                continue;
            }
            seen.set(k.key, t.title);
            list.push({ tpl: t, skill: k });
        }
    }
    return { list, dupOf };
});
const skillsCount = computed(() => picked.value.list.length);
const templatesWithSkills = computed(
    () => new Set(picked.value.list.map((x) => x.tpl.key)).size,
);
const plural = (n: number, one: string, many = one + 's') =>
    `${n} ${n === 1 ? one : many}`;
const skillsHint = computed(() =>
    skillsCount.value
        ? `${plural(skillsCount.value, 'skill')} will be added to the new PDP.`
        : TPL_HINT,
);

function toggleTemplate(t: Template, on: boolean) {
    if (on) {
        if (!pickedTemplates.value.includes(t.key))
            pickedTemplates.value = [...pickedTemplates.value, t.key];
        // Show what was ticked, with every skill ticked
        untickedSkills.value = untickedSkills.value.filter(
            (id) => !id.startsWith(t.key + ':'),
        );
        if (!openedTemplates.value.includes(t.key))
            openedTemplates.value = [...openedTemplates.value, t.key];
    } else {
        pickedTemplates.value = pickedTemplates.value.filter(
            (k) => k !== t.key,
        );
    }
}
function toggleSkill(t: Template, k: TemplateSkill, on: boolean) {
    const id = skillId(t, k);
    untickedSkills.value = on
        ? untickedSkills.value.filter((x) => x !== id)
        : [...untickedSkills.value, id];
}
function toggleView(t: Template) {
    openedTemplates.value = openedTemplates.value.includes(t.key)
        ? openedTemplates.value.filter((k) => k !== t.key)
        : [...openedTemplates.value, t.key];
}

// Summary
const audience = computed(() => {
    const ids = new Set<number>();
    const names: string[] = [];
    for (const u of [...owner.value, ...mentors.value]) {
        if (ids.has(u.id)) continue;
        ids.add(u.id);
        names.push(isMe(u) ? 'you' : nameOf(u));
    }
    return names;
});
const visibilityText = computed(() =>
    owner.value.length && mentors.value.length
        ? `After publishing: visible to ${audience.value.join(', ')}.`
        : 'Choose “PDP for” and at least one mentor to publish. A draft is visible only to you.',
);

// Unsaved changes: anything typed or chosen
const snapshot = () =>
    JSON.stringify({
        o: owner.value.map((u) => u.id),
        m: mentors.value.map((u) => u.id),
        f: form,
        t: pickedTemplates.value,
        u: untickedSkills.value,
    });
const baseline = ref('');
const isDirty = computed(() => snapshot() !== baseline.value);
let leaving = false;

// Validation: `full` for Publish (people too), otherwise for a draft
function validDate(v: string) {
    if (!v) return true;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return false;
    // Parsed and compared in UTC: a local midnight is the day before in UTC east of it (Kyiv)
    const d = new Date(v + 'T00:00:00Z');
    return !isNaN(d.getTime()) && d.toISOString().slice(0, 10) === v;
}
function check(full: boolean): boolean {
    for (const k of Object.keys(errors)) delete errors[k];
    if (full) {
        if (!owner.value.length) errors.owner = 'Choose who the PDP is for';
        if (!mentors.value.length) errors.mentors = 'Add at least one mentor';
        else if (
            owner.value[0] &&
            !isMe(owner.value[0]) &&
            !mentors.value.some((m) => isMe(m))
        )
            errors.mentors =
                'Add yourself as a mentor or choose yourself in “PDP for”';
    }
    if (!form.title.trim()) errors.title = 'Enter the plan name';
    else if (form.title.length > TITLE_MAX)
        errors.title = `The plan name must not be greater than ${TITLE_MAX} characters`;
    if (!validDate(form.eta)) errors.eta = 'Enter a valid date';
    if (form.status === 'Blocked' && !form.blockedReason.trim())
        errors.blocked = 'Describe why it is blocked';
    return Object.keys(errors).length === 0;
}

async function focusFirstError() {
    await nextTick();
    const el = document.querySelector<HTMLElement>(
        '[aria-invalid="true"], [data-invalid="true"] [role="combobox"]',
    );
    el?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    el?.focus({ preventScroll: true });
}

// Server field → form field
const FIELD: Record<string, string> = {
    owner_id: 'owner',
    mentor_ids: 'mentors',
    title: 'title',
    eta: 'eta',
    blocked_reason: 'blocked',
    description: 'description',
};

async function submit(publish: boolean) {
    if (submitting.value) return;
    if (!check(publish)) {
        focusFirstError();
        return;
    }
    const template_skills: Record<string, string[]> = {};
    for (const key of pickedTemplates.value) template_skills[key] = [];
    for (const { tpl, skill } of picked.value.list)
        template_skills[tpl.key].push(skill.key);
    const templateKeys = pickedTemplates.value.filter(
        (k) => template_skills[k].length,
    );

    submitting.value = publish ? 'publish' : 'draft';
    try {
        const created = await fetchJson('/pdps.json', {
            method: 'POST',
            body: JSON.stringify({
                draft: !publish,
                owner_id: ownerId.value,
                mentor_ids: mentors.value.map((m) => m.id),
                title: form.title.trim(),
                description: form.description,
                priority: form.priority,
                eta: form.eta || null,
                status: form.status,
                blocked_reason:
                    form.status === 'Blocked'
                        ? form.blockedReason.trim()
                        : null,
                template_keys: templateKeys,
                template_skills,
            }),
        });
        leaving = true;
        notifySuccess(
            publish
                ? `Published · visible to ${audience.value.join(', ')}`
                : 'Draft saved · only you can see it',
        );
        router.visit(`/pdps/${created.id}`);
    } catch (e) {
        let body: any = null;
        try {
            body = JSON.parse(e instanceof Error ? e.message : '');
        } catch {
            // not JSON
        }
        if (body?.errors && typeof body.errors === 'object') {
            for (const [k, v] of Object.entries(body.errors)) {
                const field = FIELD[k.split('.')[0]];
                if (field) errors[field] = String((v as string[])[0] ?? '');
            }
            focusFirstError();
        }
        const shown = body?.errors
            ? Object.keys(body.errors).some((k) => FIELD[k.split('.')[0]])
            : false;
        if (!shown)
            notifyError(
                `Couldn’t ${publish ? 'publish the PDP' : 'save the draft'}: ${jsonErrorMessage(e, 'something went wrong')}. Try again.`,
            );
    } finally {
        submitting.value = null;
    }
}

// Leaving with changes: Cancel, sidebar links, browser back/close
const discardOpen = ref(false);
let pendingUrl: string | null = null;

function cancel() {
    goTo(BACK.href);
}
function goTo(url: string) {
    if (isDirty.value && !leaving) {
        pendingUrl = url;
        discardOpen.value = true;
        return;
    }
    leaving = true;
    router.visit(url);
}
function discard() {
    discardOpen.value = false;
    leaving = true;
    router.visit(pendingUrl ?? BACK.href);
}

let removeBefore: (() => void) | null = null;
function onBeforeUnload(e: BeforeUnloadEvent) {
    if (isDirty.value && !leaving) e.preventDefault();
}

async function searchUsers(q: string): Promise<PickedUser[]> {
    const data = await fetchJson(
        // The whole team (up to 100), you first, each with their level
        '/users.search.json?include_me=1&limit=100&q=' + encodeURIComponent(q),
    );
    return Array.isArray(data) ? data : [];
}

async function loadTemplates() {
    templatesState.value = 'loading';
    try {
        const list = await fetchJson('/pdps/templates.json');
        templates.value = (Array.isArray(list) ? list : []).map(
            (t: Template) => ({
                ...t,
                skills: (t.skills ?? []).map((k) => ({
                    ...k,
                    items: parseCriteriaItems(k.criteria ?? ''),
                })),
            }),
        );
        templatesState.value = 'ready';
        prefillTemplate();
    } catch {
        templatesState.value = 'error';
    }
}

// "Add to My PDP" with no active PDP opens /pdps/new?template=<key>: that template
// is picked, as a starting point rather than an unsaved change
async function prefillTemplate() {
    const key = new URLSearchParams(location.search).get('template');
    if (!key || isDirty.value) return;
    if (!templates.value.some((t) => t.key === key)) return;
    pickedTemplates.value = [key];
    // Opened, as a template ticked by hand: its skills are in view
    if (!openedTemplates.value.includes(key))
        openedTemplates.value = [...openedTemplates.value, key];
    await nextTick();
    baseline.value = snapshot();
}

// "Create a PDP for them" (Share PDP) opens /pdps/new?for=<email>: that person is
// pre-filled in "PDP for" (you are added as a mentor, as when picking them by hand)
async function prefillOwner(): Promise<boolean> {
    const email = new URLSearchParams(location.search).get('for')?.trim();
    if (!email) return false;
    try {
        const found = (await searchUsers(email)).find(
            (u) => u.email?.toLowerCase() === email.toLowerCase(),
        );
        // Only into an untouched form: what the person already typed is kept as is
        if (!found || isDirty.value) return false;
        owner.value = [found];
        return true;
    } catch {
        // Not found or offline: "PDP for" stays empty, the person picks it by hand
        return false;
    }
}

onMounted(async () => {
    baseline.value = snapshot();
    loadTemplates();
    window.addEventListener('beforeunload', onBeforeUnload);
    removeBefore = router.on('before', (event) => {
        if (leaving || !isDirty.value) return;
        const visit = event.detail.visit;
        // Only page changes (not partial reloads on this page)
        if (visit.method !== 'get') return;
        pendingUrl = visit.url.pathname + visit.url.search + visit.url.hash;
        discardOpen.value = true;
        return false;
    });
    // A pre-filled person is the starting point, not an unsaved change
    if (await prefillOwner()) {
        await nextTick();
        baseline.value = snapshot();
    }
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    removeBefore?.();
});

const inputCls =
    'w-full rounded-md border bg-transparent px-3 py-2 text-sm aria-[invalid=true]:border-destructive';
</script>

<template>
    <Head title="Create PDP" />
    <AppLayout
        title="Create PDP"
        description="Choose who the PDP is for and the mentors, name the plan and pre-fill skills from templates."
        :back="BACK"
    >
        <form
            class="grid items-start gap-5 p-4 md:p-6 lg:grid-cols-[minmax(0,1fr)_300px]"
            novalidate
            @submit.prevent
        >
            <div class="min-w-0 space-y-4">
                <!-- 1 People -->
                <section class="rounded-xl border bg-card p-5 shadow-sm">
                    <h2
                        class="mb-4 flex items-center gap-2.5 text-lg font-semibold"
                    >
                        <span
                            class="grid size-6 place-items-center rounded-full bg-primary text-[13px] text-primary-foreground"
                            >1</span
                        >
                        People
                    </h2>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div :data-invalid="!!errors.owner || undefined">
                            <label
                                for="cp-owner"
                                class="mb-1.5 block text-sm font-semibold"
                            >
                                PDP for
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                >
                            </label>
                            <MentorsPicker
                                v-model="owner"
                                input-id="cp-owner"
                                single
                                noun="person"
                                placeholder="Select a person"
                                :me="me"
                                :search="searchUsers"
                                :invalid="!!errors.owner"
                                :disabled="!!submitting"
                            />
                            <p class="mt-1 text-xs text-muted-foreground">
                                The person who will work on this PDP
                            </p>
                            <p
                                v-if="errors.owner"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ errors.owner }}
                            </p>
                        </div>
                        <div :data-invalid="!!errors.mentors || undefined">
                            <label
                                for="cp-mentors"
                                class="mb-1.5 block text-sm font-semibold"
                            >
                                Mentors
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                >
                            </label>
                            <MentorsPicker
                                v-model="mentors"
                                input-id="cp-mentors"
                                placeholder="Add mentors"
                                :me="me"
                                :owner-id="ownerId"
                                :search="searchUsers"
                                :invalid="!!errors.mentors"
                                :disabled="!!submitting"
                            />
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ mentorsHint }}
                            </p>
                            <p
                                v-if="errors.mentors"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ errors.mentors }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- 2 Plan -->
                <section class="rounded-xl border bg-card p-5 shadow-sm">
                    <h2
                        class="mb-4 flex items-center gap-2.5 text-lg font-semibold"
                    >
                        <span
                            class="grid size-6 place-items-center rounded-full bg-primary text-[13px] text-primary-foreground"
                            >2</span
                        >
                        Plan
                    </h2>
                    <div class="space-y-4">
                        <div>
                            <label
                                for="cp-title"
                                class="mb-1.5 block text-sm font-semibold"
                            >
                                Plan name
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                >
                            </label>
                            <input
                                id="cp-title"
                                v-model="form.title"
                                type="text"
                                :maxlength="TITLE_MAX"
                                :class="inputCls"
                                :aria-invalid="!!errors.title"
                                placeholder="e.g. Strong Junior QA/QC Engineer PDP"
                            />
                            <div
                                class="mt-1 flex justify-between gap-2 text-xs"
                            >
                                <span class="text-destructive">{{
                                    errors.title
                                }}</span>
                                <span class="text-muted-foreground tabular-nums"
                                    >{{ form.title.length }} /
                                    {{ TITLE_MAX }}</span
                                >
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label
                                    for="cp-priority"
                                    class="mb-1.5 block text-sm font-semibold"
                                    >Priority</label
                                >
                                <select
                                    id="cp-priority"
                                    v-model="form.priority"
                                    :class="inputCls"
                                >
                                    <option>Low</option>
                                    <option>Medium</option>
                                    <option>High</option>
                                </select>
                            </div>
                            <div>
                                <label
                                    for="cp-eta"
                                    class="mb-1.5 block text-sm font-semibold"
                                    >ETA</label
                                >
                                <input
                                    id="cp-eta"
                                    v-model="form.eta"
                                    type="date"
                                    min="2015-01-01"
                                    max="2040-12-31"
                                    :class="inputCls"
                                    :aria-invalid="!!errors.eta"
                                />
                                <p
                                    v-if="errors.eta"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ errors.eta }}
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
                                    for="cp-status"
                                    class="mb-1.5 block text-sm font-semibold"
                                    >Status</label
                                >
                                <select
                                    id="cp-status"
                                    v-model="form.status"
                                    :class="inputCls"
                                >
                                    <option v-for="st in STATUSES" :key="st">
                                        {{ st }}
                                    </option>
                                </select>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Completed with “Close PDP”.
                                </p>
                            </div>
                        </div>

                        <div v-if="form.status === 'Blocked'">
                            <label
                                for="cp-blocked"
                                class="mb-1.5 block text-sm font-semibold"
                            >
                                Why is it blocked?
                                <span
                                    class="text-destructive"
                                    aria-hidden="true"
                                    >*</span
                                >
                            </label>
                            <textarea
                                id="cp-blocked"
                                v-model="form.blockedReason"
                                rows="2"
                                :maxlength="REASON_MAX"
                                :class="inputCls"
                                :aria-invalid="!!errors.blocked"
                                placeholder="e.g. Waiting for access to the client project"
                            ></textarea>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Shown next to the status to the owner and the
                                mentors.
                            </p>
                            <p
                                v-if="errors.blocked"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ errors.blocked }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="cp-desc"
                                class="mb-1.5 block text-sm font-semibold"
                                >Description</label
                            >
                            <textarea
                                id="cp-desc"
                                v-model="form.description"
                                rows="3"
                                :maxlength="DESC_MAX"
                                :class="inputCls"
                            ></textarea>
                            <div
                                class="mt-1 flex justify-between gap-2 text-xs text-muted-foreground"
                            >
                                <span
                                    >Goals of the plan, the context and
                                    agreements with the mentor.</span
                                >
                                <span class="shrink-0 tabular-nums"
                                    >{{ form.description.length }} /
                                    {{ DESC_MAX }}</span
                                >
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 3 Skills -->
                <section
                    class="rounded-xl border bg-card p-5 shadow-sm"
                    aria-labelledby="cp-skills-h"
                >
                    <h2
                        id="cp-skills-h"
                        class="mb-2 flex items-center gap-2.5 text-lg font-semibold"
                    >
                        <span
                            class="grid size-6 place-items-center rounded-full bg-primary text-[13px] text-primary-foreground"
                            >3</span
                        >
                        Skills
                        <span class="text-sm font-normal text-muted-foreground"
                            >(optional)</span
                        >
                    </h2>
                    <p
                        class="mb-3 text-sm text-muted-foreground"
                        aria-live="polite"
                    >
                        {{ skillsHint }}
                    </p>

                    <p
                        v-if="templatesState === 'loading'"
                        class="text-sm text-muted-foreground"
                    >
                        Loading templates…
                    </p>
                    <p
                        v-else-if="templatesState === 'error'"
                        class="text-sm text-destructive"
                    >
                        Couldn’t load the templates.
                        <button
                            type="button"
                            class="underline underline-offset-2"
                            @click="loadTemplates"
                        >
                            Try again</button
                        >. You can also add skills later.
                    </p>
                    <p
                        v-else-if="!templates.length"
                        class="text-sm text-muted-foreground"
                    >
                        No templates yet. You can add skills after creating the
                        PDP.
                    </p>
                    <div
                        v-else
                        class="divide-y rounded-lg border px-3"
                        role="group"
                        aria-labelledby="cp-skills-h"
                    >
                        <div v-for="t in templates" :key="t.key" class="py-2">
                            <div class="flex items-center gap-3">
                                <label
                                    class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 py-1 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        class="size-4"
                                        :checked="
                                            pickedTemplates.includes(t.key)
                                        "
                                        :disabled="!!submitting"
                                        @change="
                                            toggleTemplate(
                                                t,
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    <span class="min-w-0">
                                        <b class="font-semibold">{{
                                            t.title
                                        }}</b>
                                        <span
                                            class="text-xs text-muted-foreground"
                                        >
                                            ·
                                            {{
                                                plural(t.skills_count, 'skill')
                                            }}</span
                                        >
                                    </span>
                                </label>
                                <button
                                    v-if="(t.skills ?? []).length"
                                    type="button"
                                    class="shrink-0 text-sm font-medium text-primary hover:underline"
                                    :aria-expanded="
                                        openedTemplates.includes(t.key)
                                    "
                                    @click="toggleView(t)"
                                >
                                    {{
                                        openedTemplates.includes(t.key)
                                            ? 'Hide skills'
                                            : 'View skills'
                                    }}
                                </button>
                            </div>
                            <div
                                v-if="openedTemplates.includes(t.key)"
                                class="mt-1 mb-1 ml-7 space-y-1"
                            >
                                <p
                                    v-if="t.description"
                                    class="mb-2 line-clamp-5 text-[13px] text-muted-foreground"
                                >
                                    {{ t.description }}
                                </p>
                                <div
                                    v-for="k in t.skills"
                                    :key="k.key"
                                    class="border-l-2 py-1 pl-3"
                                >
                                    <WhyItMatters
                                        :text="k.why"
                                        toggle-class="ml-6.5"
                                    >
                                        <label
                                            class="flex items-start gap-2.5 text-sm"
                                            :class="
                                                pickedTemplates.includes(t.key)
                                                    ? 'cursor-pointer'
                                                    : 'opacity-75'
                                            "
                                        >
                                            <input
                                                type="checkbox"
                                                class="mt-0.5 size-4"
                                                :checked="
                                                    pickedTemplates.includes(
                                                        t.key,
                                                    ) &&
                                                    !untickedSkills.includes(
                                                        skillId(t, k),
                                                    )
                                                "
                                                :disabled="
                                                    !pickedTemplates.includes(
                                                        t.key,
                                                    ) || !!submitting
                                                "
                                                @change="
                                                    toggleSkill(
                                                        t,
                                                        k,
                                                        (
                                                            $event.target as HTMLInputElement
                                                        ).checked,
                                                    )
                                                "
                                            />
                                            <span class="min-w-0">
                                                <b class="font-semibold">{{
                                                    k.skill
                                                }}</b>
                                                <span
                                                    v-if="
                                                        picked.dupOf[
                                                            skillId(t, k)
                                                        ]
                                                    "
                                                    class="ml-1.5 rounded-full bg-amber-100 px-2 py-px text-[11.5px] font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-200"
                                                    >Also in
                                                    {{
                                                        picked.dupOf[
                                                            skillId(t, k)
                                                        ]
                                                    }}
                                                    · added once</span
                                                >
                                                <span
                                                    v-if="k.description"
                                                    class="block text-[13px] text-muted-foreground"
                                                    >{{ k.description }}</span
                                                >
                                            </span>
                                        </label>
                                    </WhyItMatters>
                                    <details class="mt-1 ml-6.5 text-[12.5px]">
                                        <summary
                                            class="cursor-pointer text-muted-foreground"
                                        >
                                            {{
                                                plural(
                                                    k.items?.length ?? 0,
                                                    'win criterion',
                                                    'win criteria',
                                                )
                                            }}
                                        </summary>
                                        <ul
                                            class="mt-1 list-disc space-y-1 pl-5"
                                        >
                                            <li
                                                v-for="(c, ci) in k.items"
                                                :key="ci"
                                            >
                                                {{ c.text }}
                                                <CriterionLinkChips
                                                    :links="c.links"
                                                />
                                            </li>
                                            <li
                                                v-if="!k.items?.length"
                                                class="text-muted-foreground"
                                            >
                                                No criteria
                                            </li>
                                        </ul>
                                    </details>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Summary -->
            <aside class="lg:sticky lg:top-4">
                <section
                    class="rounded-xl border bg-card p-5 shadow-sm"
                    aria-labelledby="cp-sum-h"
                >
                    <h2 id="cp-sum-h" class="mb-3.5 text-lg font-semibold">
                        Summary
                    </h2>
                    <dl
                        class="mb-3.5 grid grid-cols-[76px_minmax(0,1fr)] gap-x-2.5 gap-y-2 text-[13.5px]"
                    >
                        <dt class="text-muted-foreground">Plan</dt>
                        <dd class="break-words">
                            <b v-if="form.title.trim()">{{
                                form.title.trim()
                            }}</b>
                            <span v-else class="text-muted-foreground"
                                >No name yet</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">PDP for</dt>
                        <dd>
                            <span
                                v-for="u in owner"
                                :key="u.id"
                                class="flex items-center gap-1.5"
                            >
                                <span
                                    class="grid size-5 shrink-0 place-items-center rounded-full border text-[9px] font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(u) }}</span
                                >
                                {{ nameOf(u) }}
                                <small
                                    v-if="isMe(u)"
                                    class="text-xs text-muted-foreground"
                                    >(you)</small
                                >
                            </span>
                            <span
                                v-if="!owner.length"
                                class="text-muted-foreground"
                                >Not chosen</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">Mentors</dt>
                        <dd class="flex flex-col gap-1">
                            <span
                                v-for="u in mentors"
                                :key="u.id"
                                class="flex items-center gap-1.5"
                            >
                                <span
                                    class="grid size-5 shrink-0 place-items-center rounded-full border text-[9px] font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(u) }}</span
                                >
                                {{ nameOf(u) }}
                                <small
                                    v-if="isMe(u)"
                                    class="text-xs text-muted-foreground"
                                    >(you)</small
                                >
                            </span>
                            <span
                                v-if="!mentors.length"
                                class="text-muted-foreground"
                                >None yet</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">Status</dt>
                        <dd>
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="statusBadgeClass(form.status)"
                                >{{ form.status }}</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">Skills</dt>
                        <dd>
                            <template v-if="skillsCount">
                                <b>{{ plural(skillsCount, 'skill') }}</b>
                                <span class="text-muted-foreground">
                                    from
                                    {{
                                        plural(templatesWithSkills, 'template')
                                    }}</span
                                >
                            </template>
                            <span v-else class="text-muted-foreground"
                                >None yet · can be added later</span
                            >
                        </dd>
                    </dl>
                    <div
                        class="mb-3.5 flex items-start gap-2 rounded-lg bg-muted px-2.5 py-2 text-[12.5px] text-muted-foreground"
                    >
                        <Lock
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>{{ visibilityText }}</span>
                    </div>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="flex-1 rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!!submitting"
                                :aria-busy="submitting === 'publish'"
                                data-test="cp-publish"
                                @click="submit(true)"
                            >
                                <SavingLabel
                                    :saving="submitting === 'publish'"
                                    busy-text="Publishing…"
                                    >Publish</SavingLabel
                                >
                            </button>
                            <span
                                class="group relative grid size-5.5 shrink-0 cursor-help place-items-center rounded-full border text-xs font-bold text-muted-foreground"
                                tabindex="0"
                                aria-label="The person in “PDP for” and the mentors will see the PDP. Both fields are required."
                                >?<span
                                    role="tooltip"
                                    class="pointer-events-none absolute top-full right-0 z-30 mt-2 hidden w-60 rounded-lg bg-neutral-900 px-2.5 py-2 text-left text-[12.5px] font-normal text-white shadow-lg group-hover:block group-focus:block dark:border dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-100"
                                    >The person in “PDP for” and the mentors
                                    will see the PDP. Both fields are
                                    required.</span
                                ></span
                            >
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="flex-1 rounded-md border bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!!submitting"
                                :aria-busy="submitting === 'draft'"
                                data-test="cp-draft"
                                @click="submit(false)"
                            >
                                <SavingLabel :saving="submitting === 'draft'"
                                    >Save as draft</SavingLabel
                                >
                            </button>
                            <span
                                class="group relative grid size-5.5 shrink-0 cursor-help place-items-center rounded-full border text-xs font-bold text-muted-foreground"
                                tabindex="0"
                                aria-label="Only you can see a draft. “PDP for” and mentors can be left empty for now."
                                >?<span
                                    role="tooltip"
                                    class="pointer-events-none absolute top-full right-0 z-30 mt-2 hidden w-60 rounded-lg bg-neutral-900 px-2.5 py-2 text-left text-[12.5px] font-normal text-white shadow-lg group-hover:block group-focus:block dark:border dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-100"
                                    >Only you can see a draft. “PDP for” and
                                    mentors can be left empty for now.</span
                                ></span
                            >
                        </div>
                        <button
                            type="button"
                            class="rounded-md px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-60"
                            :disabled="!!submitting"
                            @click="cancel"
                        >
                            Cancel
                        </button>
                    </div>
                </section>
            </aside>
        </form>

        <DiscardChangesDialog
            v-model:open="discardOpen"
            title="Discard the new PDP?"
            description="The PDP you started on this page will not be saved."
            @discard="discard"
        />
    </AppLayout>
</template>
