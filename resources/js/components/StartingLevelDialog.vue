<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { notifyError, notifySuccess } from '@/composables/useNotify';
import { fetchJson } from '@/lib/csrf';
import type { User } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';

interface Level {
    key: string;
    title: string;
    description: string;
    threshold: number;
}

const ALREADY_SET = 'Initial level already set';

const page = usePage();
const open = ref(false);
const levels = ref<Level[]>([]);
const selectedKey = ref('');
const loading = ref(false);
const saving = ref(false);
const loadError = ref(false);

const dialogEl = ref<HTMLElement | null>(null);
const tileEls = ref<HTMLElement[]>([]);

const selected = computed(
    () => levels.value.find((l) => l.key === selectedKey.value) ?? null,
);

// fetchJson throws Error(<response body text>) without the status, so read the message from the JSON body.
function errorMessage(e: unknown): string {
    const raw = e instanceof Error ? e.message : '';
    try {
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed.message === 'string') return parsed.message;
    } catch {
        // not JSON (e.g. an HTML error page): do not surface it
    }
    return '';
}

function focusSelected() {
    nextTick(() => {
        const idx = levels.value.findIndex((l) => l.key === selectedKey.value);
        const el = idx >= 0 ? tileEls.value[idx] : null;
        if (el) el.focus();
        else
            dialogEl.value
                ?.querySelector<HTMLElement>('button:not([disabled])')
                ?.focus();
    });
}

async function loadLevels() {
    loading.value = true;
    loadError.value = false;
    tileEls.value = [];
    try {
        const data = await fetchJson('/profile/pro-level.json');
        const list = Array.isArray(data?.levels) ? data.levels : [];
        levels.value = list.map((l: any) => ({
            key: String(l.key),
            title: String(l.title),
            description: String(l.description ?? ''),
            threshold: Number(l.threshold ?? 0),
        }));
        if (levels.value.length === 0) loadError.value = true;
        else if (!levels.value.some((l) => l.key === selectedKey.value))
            selectedKey.value = levels.value[0].key;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
        focusSelected();
    }
}

function select(index: number) {
    selectedKey.value = levels.value[index].key;
    nextTick(() => tileEls.value[index]?.focus());
}

function onTileKeydown(e: KeyboardEvent, index: number) {
    const n = levels.value.length;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
        e.preventDefault();
        select((index + 1) % n);
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
        e.preventDefault();
        select((index - 1 + n) % n);
    }
}

function onDialogKeydown(e: KeyboardEvent) {
    if (e.key !== 'Tab' || !dialogEl.value) return;
    const focusable = Array.from(
        dialogEl.value.querySelectorAll<HTMLElement>(
            'button:not([disabled]):not([tabindex="-1"]), [tabindex="0"]',
        ),
    );
    if (focusable.length === 0) {
        e.preventDefault();
        return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement;
    if (e.shiftKey && (active === first || !dialogEl.value.contains(active))) {
        e.preventDefault();
        last.focus();
    } else if (
        !e.shiftKey &&
        (active === last || !dialogEl.value.contains(active))
    ) {
        e.preventDefault();
        first.focus();
    }
}

async function submit() {
    if (!selected.value || saving.value) return;
    const title = selected.value.title;
    saving.value = true;
    try {
        await fetchJson('/profile/pro-level.json', {
            method: 'POST',
            body: JSON.stringify({ level_key: selected.value.key }),
        });
        notifySuccess('Starting level: ' + title);
        open.value = false;
        // Let level widgets (e.g. Dashboard) refresh immediately
        window.dispatchEvent(new CustomEvent('pro-level:updated'));
        router.reload({ only: ['auth'] });
    } catch (e) {
        const message = errorMessage(e);
        if (message === ALREADY_SET) {
            open.value = false;
            window.dispatchEvent(new CustomEvent('pro-level:updated'));
            router.reload({ only: ['auth'] });
        } else {
            notifyError(message || 'Could not save the level');
        }
    } finally {
        saving.value = false;
        if (open.value) focusSelected();
    }
}

watch(open, (isOpen) => {
    if (isOpen) document.addEventListener('keydown', onDialogKeydown);
    else document.removeEventListener('keydown', onDialogKeydown);
});

onBeforeUnmount(() => document.removeEventListener('keydown', onDialogKeydown));

onMounted(async () => {
    const user = (page.props.auth as { user: User | null } | undefined)?.user;
    if (user && user.pro_level_key === null) {
        await loadLevels();
        open.value = true;
        focusSelected();
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div
                ref="dialogEl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="starting-level-title"
                class="w-full max-w-[560px] rounded-xl border bg-background shadow-xl"
            >
                <div class="px-6 pt-6">
                    <h2 id="starting-level-title" class="text-lg font-semibold">
                        Choose your starting level
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        It is used to calculate your progress to the next level.
                        A moderator or an admin can change it later.
                    </p>
                </div>

                <div class="px-6 py-5">
                    <div v-if="loading" class="text-sm text-muted-foreground">
                        Loading…
                    </div>
                    <div
                        v-else-if="loadError"
                        class="flex items-center justify-between gap-3"
                    >
                        <span class="text-sm text-muted-foreground"
                            >Could not load levels.</span
                        >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="loadLevels"
                            >Retry</Button
                        >
                    </div>
                    <div
                        v-else
                        role="radiogroup"
                        aria-label="Starting level"
                        class="grid grid-cols-1 gap-2.5 sm:grid-cols-2"
                    >
                        <button
                            v-for="(lvl, i) in levels"
                            :key="lvl.key"
                            :ref="
                                (el) => {
                                    if (el) tileEls[i] = el as HTMLElement;
                                }
                            "
                            type="button"
                            role="radio"
                            :aria-checked="lvl.key === selectedKey"
                            :tabindex="lvl.key === selectedKey ? 0 : -1"
                            class="rounded-lg border p-3 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            :class="
                                lvl.key === selectedKey
                                    ? 'border-primary bg-primary/5'
                                    : 'border-border hover:bg-muted/40'
                            "
                            @click="select(i)"
                            @keydown="onTileKeydown($event, i)"
                        >
                            <div class="font-semibold">{{ lvl.title }}</div>
                            <div
                                v-if="lvl.description"
                                class="text-sm text-muted-foreground"
                            >
                                {{ lvl.description }}
                            </div>
                        </button>
                    </div>
                </div>

                <div class="flex justify-end border-t px-6 py-4">
                    <Button
                        type="button"
                        :disabled="saving || !selected || loading || loadError"
                        @click="submit"
                        >Continue</Button
                    >
                </div>
            </div>
        </div>
    </Teleport>
</template>
