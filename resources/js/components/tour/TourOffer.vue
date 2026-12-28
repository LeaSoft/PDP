<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { notifySuccess } from '@/composables/useNotify';
import { useTour } from '@/tour/useTour';
import type { User } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { Compass } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const page = usePage();
const { active, start, markSeen } = useTour();

const visible = ref(false);
// Set once the user answered, or the tour ran, so the offer cannot flash back
// before the refreshed flag arrives from the server.
const dismissed = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

const eligible = computed(() => {
    const user = (page.props.auth as { user: User | null } | undefined)?.user;
    return (
        page.component === 'Dashboard' &&
        !!user &&
        user.tour_seen_at === null &&
        user.pro_level_key !== null &&
        !active.value &&
        !dismissed.value
    );
});

watch(
    eligible,
    (ok) => {
        clearTimeout(timer);
        if (ok) timer = setTimeout(() => (visible.value = true), 600);
        else visible.value = false;
    },
    { immediate: true },
);

watch(active, (on) => {
    if (on) dismissed.value = true;
});

function notNow() {
    dismissed.value = true;
    visible.value = false;
    void markSeen();
    notifySuccess('You can start the tour any time from “Product tour”');
}

function startTour() {
    dismissed.value = true;
    visible.value = false;
    void start();
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="visible"
            role="dialog"
            aria-label="Product tour"
            class="fixed right-5 bottom-5 z-40 flex w-[min(300px,calc(100vw-2.5rem))] flex-col gap-1.5 rounded-[14px] border bg-background px-4 py-3.5 shadow-xl"
        >
            <div class="flex items-center gap-2 font-bold">
                <Compass class="size-4 text-primary" />
                New here?
            </div>
            <p class="mb-1.5 text-[13.5px] text-muted-foreground">
                Take a 3-minute tour of PDP Tracker.
            </p>
            <div class="flex justify-end gap-2">
                <Button type="button" variant="ghost" size="sm" @click="notNow"
                    >Not now</Button
                >
                <Button type="button" size="sm" @click="startTour"
                    >Start the tour</Button
                >
            </div>
        </div>
    </Teleport>
</template>
