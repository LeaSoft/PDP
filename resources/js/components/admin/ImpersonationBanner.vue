<script setup lang="ts">
// "Login as": a super admin is in someone else's account. A bar fixed at the bottom,
// above dialogs too, with the way back, so it is never mistaken for their own.
import type { AppPageProps } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage<AppPageProps>();
const admin = computed(() => page.props.auth?.impersonator ?? null);
const user = computed(() => page.props.auth?.user);
const leaving = ref(false);

function back() {
    leaving.value = true;
    router.post(
        '/login-as/stop',
        {},
        { onFinish: () => (leaving.value = false) },
    );
}
</script>

<template>
    <div
        v-if="admin"
        class="fixed bottom-4 left-1/2 z-[100] flex max-w-[calc(100vw-2rem)] -translate-x-1/2 flex-wrap items-center justify-center gap-x-3 gap-y-1.5 rounded-xl bg-amber-400 px-4 py-2 text-sm text-amber-950 shadow-lg ring-1 ring-amber-600/40"
        role="status"
        data-test="impersonation-banner"
    >
        <span>
            Logged in as <b>{{ user?.name }}</b> ({{ user?.email }}). Everything
            you do here is done as them.
        </span>
        <button
            type="button"
            class="rounded-md bg-amber-950 px-3 py-1 text-xs font-semibold text-amber-50 hover:bg-amber-900 disabled:opacity-60"
            :disabled="leaving"
            data-test="impersonation-back"
            @click="back"
        >
            Back to my account
        </button>
    </div>
</template>
