<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { TOUR_STEPS, type TourStep } from '@/tour/steps';
import { useTour } from '@/tour/useTour';
import { router } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const PAD = 6;
const GAP = 12;
const CARD_W = 340;
const POLL_MS = 100;
const WAIT_MS = 3000;
const GRACE_MS = 600; // how long a step stays blank before the centred card appears

const { active, index, step, pdpId, next, back, end } = useTour();

const total = TOUR_STEPS.length;
const isLast = () => index.value === total - 1;

const cardEl = ref<HTMLElement | null>(null);
const text = ref('');
const rect = ref<{
    top: number;
    left: number;
    width: number;
    height: number;
} | null>(null);
// Hidden by opacity, not visibility: a visibility:hidden element cannot take focus
const HIDDEN = { opacity: '0', pointerEvents: 'none' };
const cardStyle = ref<Record<string, string>>(HIDDEN);

let targetEl: HTMLElement | null = null;
let pollTimer: ReturnType<typeof setTimeout> | undefined;
let runId = 0;
let previousFocus: HTMLElement | null = null;
let listening = false;
let observer: ResizeObserver | undefined; // re-measures when the target or the page changes size
let ready = false; // false while a step navigates or waits for its target

function findVisible(name: string): HTMLElement | null {
    const els = document.querySelectorAll<HTMLElement>(`[data-tour="${name}"]`);
    for (const el of els) {
        const r = el.getBoundingClientRect();
        if (r.width > 0 && r.height > 0) return el;
    }
    return null;
}

function placeCard() {
    const card = cardEl.value;
    if (!card) return;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const w = Math.min(CARD_W, vw - 24);
    const h = card.offsetHeight;
    const clamp = (v: number, min: number, max: number) =>
        Math.max(min, Math.min(v, Math.max(min, max)));
    let left: number;
    let top: number;
    const r = rect.value;
    if (!r) {
        left = (vw - w) / 2;
        top = (vh - h) / 2;
    } else {
        const right = r.left + r.width;
        const bottom = r.top + r.height;
        if (bottom + GAP + h <= vh - GAP) {
            top = bottom + GAP;
            left = clamp(r.left, GAP, vw - w - GAP);
        } else if (r.top - GAP - h >= GAP) {
            top = r.top - GAP - h;
            left = clamp(r.left, GAP, vw - w - GAP);
        } else if (right + GAP + w <= vw - GAP) {
            left = right + GAP;
            top = clamp(r.top, GAP, vh - h - GAP);
        } else if (r.left - GAP - w >= GAP) {
            left = r.left - GAP - w;
            top = clamp(r.top, GAP, vh - h - GAP);
        } else {
            left = vw - w - GAP;
            top = vh - h - GAP;
        }
    }
    cardStyle.value = {
        left: `${left}px`,
        top: `${top}px`,
        opacity: '1',
    };
}

function measure() {
    if (!ready) return; // a scroll/resize must not reveal a half-prepared step
    if (targetEl && !targetEl.isConnected) {
        // Page re-rendered under us: look again for an equivalent element.
        targetEl = step.value ? findVisible(step.value.target) : null;
    }
    if (!targetEl) {
        rect.value = null;
    } else {
        const r = targetEl.getBoundingClientRect();
        rect.value = {
            top: r.top - PAD,
            left: r.left - PAD,
            width: r.width + PAD * 2,
            height: r.height + PAD * 2,
        };
    }
    placeCard();
}

function currentUrl() {
    return location.pathname + location.search;
}

function visit(url: string): Promise<void> {
    return new Promise((resolve) => {
        router.visit(url, { onFinish: () => resolve() });
    });
}

function waitForTarget(
    name: string,
    id: number,
    ms: number,
): Promise<HTMLElement | null> {
    return new Promise((resolve) => {
        const started = Date.now();
        const tick = () => {
            if (id !== runId) return resolve(null);
            const el = findVisible(name);
            if (el || Date.now() - started >= ms) return resolve(el);
            pollTimer = setTimeout(tick, POLL_MS);
        };
        tick();
    });
}

async function showStep() {
    const s = step.value;
    if (!s) return;
    const id = ++runId;
    ready = false;
    clearTimeout(pollTimer);
    observer?.disconnect();
    // A visit still in flight (previous step, or the user's own) would make location lie about the page
    router.cancel();
    targetEl = null;
    rect.value = null;
    text.value = s.text;
    cardStyle.value = { ...cardStyle.value, ...HIDDEN };

    let el: HTMLElement | null = null;
    let stillLooking = false;
    if (s.needsPdp && pdpId.value === null) {
        // Nothing to open: explain in the centre instead.
    } else {
        const url = s.url.replace('{pdp}', String(pdpId.value ?? ''));
        if (url !== currentUrl()) await visit(url);
        if (id !== runId) return;
        el = await waitForTarget(s.target, id, GRACE_MS);
        if (id !== runId) return;
        stillLooking = !el;
    }

    await present(s, el, id, true);
    if (!stillLooking || id !== runId) return;
    // The centred card is already up; move it if the target shows up late
    el = await waitForTarget(s.target, id, WAIT_MS - GRACE_MS);
    if (el && id === runId) await present(s, el, id, false);
}

async function present(
    s: TourStep,
    el: HTMLElement | null,
    id: number,
    focus: boolean,
) {
    observer?.disconnect();
    if (el) {
        el.scrollIntoView({ block: 'center' });
        targetEl = el;
        text.value = s.text;
    } else {
        text.value = s.fallback ?? s.text;
    }
    await nextTick();
    if (id !== runId) return;
    ready = true;
    measure();
    // Pages fill their cards after mount: follow the target as it grows or moves
    observer = new ResizeObserver(measure);
    observer.observe(document.body);
    if (targetEl) observer.observe(targetEl);
    if (!focus) return;
    await nextTick();
    if (id !== runId) return;
    cardEl.value?.querySelector<HTMLElement>('[data-tour-next]')?.focus();
}

function onKeydown(e: KeyboardEvent) {
    if (!active.value) return;
    if (e.altKey || e.ctrlKey || e.metaKey) return; // e.g. Alt+← is the browser's Back
    if (e.key === 'ArrowRight') {
        e.preventDefault();
        e.stopPropagation();
        next();
    } else if (e.key === 'ArrowLeft') {
        e.preventDefault();
        e.stopPropagation();
        back();
    } else if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        end(false);
    } else if (e.key === 'Tab' && cardEl.value) {
        const items = Array.from(
            cardEl.value.querySelectorAll<HTMLElement>('button'),
        );
        if (items.length === 0) return;
        const first = items[0];
        const last = items[items.length - 1];
        const cur = document.activeElement;
        if (e.shiftKey && (cur === first || !cardEl.value.contains(cur))) {
            e.preventDefault();
            last.focus();
        } else if (
            !e.shiftKey &&
            (cur === last || !cardEl.value.contains(cur))
        ) {
            e.preventDefault();
            first.focus();
        }
    }
}

function listen() {
    if (listening) return;
    listening = true;
    window.addEventListener('keydown', onKeydown, true);
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
}

function unlisten() {
    if (!listening) return;
    listening = false;
    window.removeEventListener('keydown', onKeydown, true);
    window.removeEventListener('resize', measure);
    window.removeEventListener('scroll', measure, true);
}

function cleanup() {
    runId++; // cancels any pending step
    ready = false;
    observer?.disconnect();
    router.cancel(); // Esc during navigation: stay on the current page
    clearTimeout(pollTimer);
    unlisten();
    targetEl = null;
    rect.value = null;
}

watch(active, (on) => {
    if (on) {
        previousFocus = document.activeElement as HTMLElement | null;
        listen();
        showStep();
    } else {
        cleanup();
        const el = previousFocus;
        previousFocus = null;
        if (el && el.isConnected) el.focus();
    }
});

watch(index, () => {
    if (active.value) showStep();
});

onBeforeUnmount(cleanup);
</script>

<template>
    <Teleport to="body">
        <template v-if="active && step">
            <!-- Swallows clicks on the page -->
            <div class="fixed inset-0 z-[80]" aria-hidden="true"></div>
            <!-- The huge shadow spread is the dim; without a target the box is 0x0, so everything is dimmed -->
            <div
                class="pointer-events-none fixed z-[81] shadow-[0_0_0_9999px_rgba(0,0,0,.55)] transition-all duration-200"
                :class="rect ? 'rounded-xl outline-2 outline-primary' : ''"
                :style="
                    rect
                        ? {
                              top: rect.top + 'px',
                              left: rect.left + 'px',
                              width: rect.width + 'px',
                              height: rect.height + 'px',
                          }
                        : { top: '50%', left: '50%', width: '0', height: '0' }
                "
                data-tour-highlight
                aria-hidden="true"
            ></div>
            <div
                ref="cardEl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="tour-title"
                class="fixed z-[82] w-[340px] max-w-[calc(100vw-24px)] rounded-[14px] border bg-background px-[18px] pt-4 pb-3.5 text-foreground shadow-xl"
                :style="cardStyle"
            >
                <div class="text-xs font-semibold text-primary">
                    {{ index + 1 }} / {{ total }}
                </div>
                <h3
                    id="tour-title"
                    class="mt-0.5 mb-1.5 text-base font-semibold"
                >
                    {{ step.title }}
                </h3>
                <p
                    class="mb-3 text-[13.5px] leading-normal text-muted-foreground"
                >
                    {{ text }}
                </p>
                <div class="mb-3 flex gap-[5px]" aria-hidden="true">
                    <i
                        v-for="(_, i) in TOUR_STEPS"
                        :key="i"
                        class="h-1.5 rounded-full"
                        :class="
                            i === index
                                ? 'w-4 bg-primary'
                                : 'w-1.5 bg-muted-foreground/30'
                        "
                    ></i>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="end(false)"
                        >{{ isLast() ? 'Close' : 'Skip tour' }}</Button
                    >
                    <div class="ml-auto flex gap-2">
                        <Button
                            v-if="index > 0"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="back()"
                            >Back</Button
                        >
                        <Button
                            data-tour-next
                            type="button"
                            size="sm"
                            @click="next()"
                            >{{ isLast() ? 'Finish' : 'Next' }}</Button
                        >
                    </div>
                </div>
            </div>
        </template>
    </Teleport>
</template>
