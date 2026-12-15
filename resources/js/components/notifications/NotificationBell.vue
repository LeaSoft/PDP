<script setup lang="ts">
// The bell and its "Notifications" panel: the latest notifications, unread ones
// highlighted, "Mark all as read". A click outside, Escape or the bell closes it;
// opening a notification marks it read and goes to its page.
import { notifyError } from '@/composables/useNotify';
import { formatKyivDateTime } from '@/utils/date';
import axios from 'axios';
import { Bell } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

type Notification = {
    id: number;
    title: string;
    message?: string | null;
    type?: string;
    url?: string | null;
    read: boolean | number;
    created_at: string;
};

const open = ref(false);
const items = ref<Notification[]>([]);
const unreadCount = ref(0);
const loading = ref(false);
const failed = ref(false);
const root = ref<HTMLElement | null>(null);
const bell = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);

const isUnread = (n: Notification) => !n.read;
const hasUnread = computed(() => items.value.some(isUnread));

// The badge: every unread one (the panel shows the latest 50). Only the latest
// answer counts, so one from before "Mark all as read" can't bring the number back
let countSeq = 0;
async function loadCount() {
    const mine = ++countSeq;
    try {
        const res = await axios.get('/notifications.unread-count.json');
        if (mine === countSeq) unreadCount.value = Number(res.data?.count) || 0;
    } catch {
        // Keep the last count: a hiccup must not hide unread notifications
    }
}

// Only the latest answer is shown (the panel can be reopened while loading)
let seq = 0;
async function loadList() {
    const mine = ++seq;
    loading.value = true;
    failed.value = false;
    try {
        const res = await axios.get('/notifications.json');
        if (mine !== seq) return;
        items.value = Array.isArray(res.data) ? res.data : [];
    } catch {
        if (mine === seq) failed.value = true;
    } finally {
        if (mine === seq) loading.value = false;
    }
}

async function show() {
    open.value = true;
    await nextTick();
    panel.value?.focus();
    await Promise.all([loadList(), loadCount()]);
}
function hide(returnFocus = false) {
    if (!open.value) return;
    open.value = false;
    if (returnFocus) bell.value?.focus();
}
function toggle() {
    if (open.value) hide();
    else show();
}

// Pages that show their own unread marks (the PDP page) refresh them
function announceRead() {
    window.dispatchEvent(new CustomEvent('notifications:read'));
}

// Marks only what the panel shows (up to its newest one): a notification that
// arrived meanwhile stays unread. The button waits for the list to load.
const marking = ref(false);
async function markAllAsRead() {
    if (loading.value || marking.value || !items.value.length) return;
    marking.value = true;
    // A badge answer read before this must not bring the number back
    countSeq++;
    const upTo = Math.max(...items.value.map((n) => n.id));
    try {
        await axios.post('/notifications/read-all', { up_to: upTo });
        items.value = items.value.map((n) => ({ ...n, read: true }));
        announceRead();
    } catch (e: any) {
        notifyError(
            'Couldn’t mark notifications as read: ' +
                (e?.response?.data?.message || e?.message || 'Error'),
        );
    } finally {
        marking.value = false;
    }
    await Promise.all([loadList(), loadCount()]);
}

async function openNotification(n: Notification) {
    if (isUnread(n)) {
        try {
            await axios.post(`/notifications/${n.id}/read`);
            n.read = true;
            announceRead();
        } catch {
            // Going to the page matters more; it stays unread
        }
    }
    if (n.url) {
        window.location.href = n.url;
        return;
    }
    loadCount();
}

// A click anywhere outside the bell and the panel closes it
function onPointerDown(e: PointerEvent) {
    if (open.value && root.value && !root.value.contains(e.target as Node))
        hide();
}
// Escape closes it wherever the focus is
function onKeydown(e: KeyboardEvent) {
    if (open.value && e.key === 'Escape') {
        e.stopPropagation();
        hide(true);
    }
}
// Something marked notifications read elsewhere (e.g. the PDP page): the badge follows
function onChanged() {
    loadCount();
    if (open.value) loadList();
}

onMounted(() => {
    loadCount();
    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('notifications:changed', onChanged);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onPointerDown, true);
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('notifications:changed', onChanged);
});

const text = (n: Notification) => n.message || n.title;
const when = (iso: string) => formatKyivDateTime(iso);
</script>

<template>
    <div ref="root" class="relative">
        <button
            ref="bell"
            type="button"
            title="Notifications"
            :aria-label="
                unreadCount > 0
                    ? `Notifications, ${unreadCount} unread`
                    : 'Notifications'
            "
            aria-haspopup="dialog"
            :aria-expanded="open"
            aria-controls="notifications-panel"
            class="relative inline-grid size-9.5 place-items-center rounded-[10px] border bg-background text-foreground transition-colors hover:bg-muted"
            data-test="notification-bell"
            @click="toggle"
        >
            <Bell class="size-[18px]" aria-hidden="true" />
            <span
                v-if="unreadCount > 0"
                class="absolute -top-1.5 -right-1.5 min-w-5 rounded-full border-2 border-background bg-red-500 px-1 text-center text-[11px] leading-4 font-bold text-white tabular-nums"
                aria-hidden="true"
                >{{ unreadCount > 99 ? '99+' : unreadCount }}</span
            >
        </button>

        <Transition
            enter-active-class="transition ease-out duration-150"
            enter-from-class="opacity-0 -translate-y-1"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition ease-in duration-100"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 -translate-y-1"
        >
            <div
                v-if="open"
                id="notifications-panel"
                ref="panel"
                role="dialog"
                aria-labelledby="notifications-title"
                tabindex="-1"
                class="absolute top-12 right-0 z-50 flex max-h-[min(70vh,32rem)] w-[min(24rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-xl border bg-popover text-popover-foreground shadow-lg outline-none"
                data-test="notification-panel"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b px-4 py-3"
                >
                    <h2 id="notifications-title" class="text-sm font-semibold">
                        Notifications
                    </h2>
                    <button
                        v-if="hasUnread || unreadCount > 0"
                        type="button"
                        class="text-sm font-medium text-primary hover:underline disabled:opacity-50 disabled:hover:no-underline"
                        :disabled="loading || marking || !items.length"
                        data-test="notifications-read-all"
                        @click="markAllAsRead"
                    >
                        Mark all as read
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto">
                    <p
                        v-if="loading && !items.length"
                        class="px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        Loading…
                    </p>
                    <p
                        v-else-if="failed && !items.length"
                        class="px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        Couldn’t load notifications.
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="loadList"
                        >
                            Try again
                        </button>
                    </p>
                    <p
                        v-else-if="!items.length"
                        class="px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        No notifications yet.
                    </p>
                    <p
                        v-if="failed && items.length"
                        class="border-b px-4 py-2 text-xs text-muted-foreground"
                        role="status"
                    >
                        Couldn’t refresh: this list may be out of date.
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="loadList"
                        >
                            Try again
                        </button>
                    </p>
                    <ul v-if="items.length" class="divide-y">
                        <li v-for="n in items" :key="n.id">
                            <button
                                type="button"
                                class="flex w-full items-start gap-3 px-4 py-3 text-left text-sm transition-colors"
                                :class="
                                    isUnread(n)
                                        ? 'bg-emerald-50 hover:bg-emerald-100/70 dark:bg-emerald-950/30 dark:hover:bg-emerald-900/30'
                                        : 'hover:bg-muted'
                                "
                                :data-unread="isUnread(n) || undefined"
                                data-test="notification-item"
                                @click="openNotification(n)"
                            >
                                <Bell
                                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block break-words">
                                        <span v-if="isUnread(n)" class="sr-only"
                                            >Unread:
                                        </span>
                                        {{ text(n) }}
                                    </span>
                                    <span
                                        class="mt-0.5 block text-xs text-muted-foreground"
                                        >{{ when(n.created_at) }}</span
                                    >
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </Transition>
    </div>
</template>
