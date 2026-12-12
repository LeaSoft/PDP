<script setup lang="ts">
// "↩ Returned by Oleh Shevchuk · 09.11.2026" and the mentor's comment. Red while the
// entry waits for the owner; muted once it was resubmitted or approved.
import { formatKyivDateTime } from '@/utils/date';
import { Undo2 } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    comment: string;
    by?: string | null;
    at?: string | null;
    /** The entry is returned now (not resubmitted yet) */
    active?: boolean;
}>();

const head = computed(() => {
    const who = props.by ? `Returned by ${props.by}` : 'Returned by the mentor';
    return props.at ? `${who} · ${formatKyivDateTime(props.at)}` : who;
});
</script>

<template>
    <div
        class="flex gap-2 rounded-lg px-3 py-2 text-sm"
        :class="
            active
                ? 'bg-red-50 text-red-950 dark:bg-red-950/30 dark:text-red-100'
                : 'bg-muted/60'
        "
        data-test="returned-note"
    >
        <Undo2
            class="mt-0.5 size-4 shrink-0"
            :class="
                active
                    ? 'text-red-600 dark:text-red-400'
                    : 'text-muted-foreground'
            "
            aria-hidden="true"
        />
        <div class="min-w-0">
            <div class="font-semibold">{{ head }}</div>
            <div class="whitespace-pre-line">{{ comment }}</div>
        </div>
    </div>
</template>
