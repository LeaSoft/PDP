<script setup lang="ts">
// Win criteria of a template skill: one row per criterion, each with optional
// links (article, doc, Jira, Confluence) shown as chips on Create PDP.
// Pasting several lines into a criterion splits them into criteria.
import { LINKS_MAX, type EditorCriterion } from '@/utils/templateSkill';
import { Link2, Plus, X } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

const list = defineModel<EditorCriterion[]>({ required: true });
const props = defineProps<{
    /** Asked before a criterion is removed (e.g. it has progress entries); false keeps it */
    beforeRemove?: (i: number) => boolean | Promise<boolean>;
    /** A problem with the criteria, shown under them; empty criteria get a red border */
    error?: string;
    /** id for the error text (aria-describedby of the criteria) */
    errorId?: string;
    /** The error is about missing criteria: empty rows get a red border */
    markEmpty?: boolean;
}>();
const root = ref<HTMLDivElement | null>(null);

async function focusLast(selector: string) {
    await nextTick();
    const all = root.value?.querySelectorAll<HTMLInputElement>(selector);
    all?.[all.length - 1]?.focus();
}

function addCriterion() {
    list.value.push({ text: '', links: [] });
    focusLast('[data-crit-text]');
}
async function removeCriterion(i: number) {
    const item = list.value[i];
    if (props.beforeRemove && !(await props.beforeRemove(i))) return;
    // The list may have changed while the question was open
    const at = list.value.indexOf(item);
    if (at >= 0) list.value.splice(at, 1);
}
async function addLink(i: number) {
    list.value[i].links.push({ title: '', url: '' });
    await nextTick();
    root.value
        ?.querySelectorAll<HTMLElement>('[data-crit]')
        [i]?.querySelectorAll<HTMLInputElement>('[data-link-url]')
        ?.[list.value[i].links.length - 1]?.focus();
}
function removeLink(i: number, j: number) {
    list.value[i].links.splice(j, 1);
}

function onPaste(i: number, e: ClipboardEvent) {
    const text = e.clipboardData?.getData('text') ?? '';
    const lines = text
        .split(/\r?\n/)
        .map((l) => l.replace(/^\s*(?:[-*•]|\d+[.)])\s+/, '').trim())
        .filter(Boolean);
    if (lines.length < 2) return;
    e.preventDefault();
    const cur = list.value[i];
    const rest = lines.map((t) => ({ text: t, links: [] }));
    if (!cur.text.trim()) {
        cur.text = rest.shift()!.text;
    }
    list.value.splice(i + 1, 0, ...rest);
}

const inputCls =
    'w-full min-w-0 rounded-md border bg-transparent px-2.5 py-1.5 text-sm';
</script>

<template>
    <div ref="root">
        <p v-if="!list.length" class="mb-2 text-xs text-muted-foreground">
            No criteria yet.
        </p>
        <ol class="space-y-2">
            <li
                v-for="(c, i) in list"
                :key="i"
                data-crit
                class="rounded-md border border-dashed p-2"
            >
                <div class="flex items-center gap-2">
                    <span
                        class="w-4 shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                        >{{ i + 1 }}</span
                    >
                    <input
                        v-model="c.text"
                        data-crit-text
                        type="text"
                        maxlength="1000"
                        :class="[
                            inputCls,
                            props.error && props.markEmpty && !c.text.trim()
                                ? 'border-destructive'
                                : '',
                        ]"
                        :aria-label="`Criterion ${i + 1}`"
                        :aria-invalid="
                            !!props.error && !!props.markEmpty && !c.text.trim()
                        "
                        :aria-describedby="
                            props.error ? props.errorId : undefined
                        "
                        placeholder="e.g. Built a Postman collection with environments for 1 project"
                        @paste="onPaste(i, $event)"
                    />
                    <button
                        type="button"
                        class="grid size-7 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive"
                        :aria-label="`Remove criterion ${i + 1}`"
                        title="Remove criterion"
                        @click="removeCriterion(i)"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <div
                    v-for="(l, j) in c.links"
                    :key="j"
                    class="mt-1.5 ml-6 flex flex-wrap items-center gap-2 sm:flex-nowrap"
                >
                    <Link2
                        class="size-3.5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        v-model="l.url"
                        data-link-url
                        type="url"
                        maxlength="2048"
                        :class="inputCls"
                        aria-label="Link address"
                        placeholder="https://… (article, doc, Jira, Confluence)"
                    />
                    <input
                        v-model="l.title"
                        type="text"
                        maxlength="255"
                        :class="inputCls"
                        aria-label="Link title"
                        placeholder="Title, e.g. Postman: Environments"
                    />
                    <button
                        type="button"
                        class="grid size-7 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive"
                        aria-label="Remove link"
                        title="Remove link"
                        @click="removeLink(i, j)"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <button
                    v-if="c.links.length < LINKS_MAX"
                    type="button"
                    class="mt-1.5 ml-6 inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                    @click="addLink(i)"
                >
                    <Link2 class="size-3.5" aria-hidden="true" /> Add link
                </button>
            </li>
        </ol>
        <p
            v-if="props.error"
            :id="props.errorId"
            class="mt-1.5 text-xs text-destructive"
            role="alert"
            tabindex="-1"
            data-field-error
        >
            {{ props.error }}
        </p>
        <button
            type="button"
            class="mt-2 inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs hover:bg-muted"
            @click="addCriterion"
        >
            <Plus class="size-3.5" aria-hidden="true" /> Add criterion
        </button>
    </div>
</template>
