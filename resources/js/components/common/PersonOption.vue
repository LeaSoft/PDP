<script setup lang="ts">
// One person in a people dropdown: initials, name (you), "email · level";
// a picked person is highlighted with a check, an unavailable one is greyed with a note.
import { initials } from '@/utils/initials';
import { Check } from 'lucide-vue-next';

defineProps<{
    user: { id: number; name?: string; email: string; level?: string | null };
    isMe?: boolean;
    selected?: boolean;
    disabled?: boolean;
    /** Shown on the right instead of the check, e.g. "PDP owner". */
    note?: string;
    /** Tooltip, e.g. why the person can't be picked; the note by default */
    hint?: string;
}>();
const emit = defineEmits<{ (e: 'pick'): void }>();
</script>

<template>
    <button
        type="button"
        role="option"
        class="flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left text-sm transition-colors"
        :class="[
            disabled
                ? 'cursor-not-allowed opacity-60'
                : selected
                  ? 'bg-primary/10 hover:bg-primary/15'
                  : 'hover:bg-muted',
        ]"
        :aria-selected="!!selected"
        :aria-disabled="disabled || undefined"
        :disabled="disabled"
        :title="hint ?? note"
        @click="emit('pick')"
    >
        <span
            class="grid size-7 shrink-0 place-items-center rounded-full border bg-background text-[10px] font-semibold"
            aria-hidden="true"
            >{{ initials(user) }}</span
        >
        <span class="min-w-0 flex-1">
            <span class="block truncate font-medium"
                >{{ user.name || user.email }}
                <small
                    v-if="isMe"
                    class="text-xs font-normal text-muted-foreground"
                    >(you)</small
                ></span
            >
            <span class="block truncate text-xs text-muted-foreground"
                >{{ user.email
                }}<template v-if="user.level">
                    · {{ user.level }}</template
                ></span
            >
        </span>
        <span
            v-if="note"
            class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground"
            >{{ note }}</span
        >
        <Check
            v-else-if="selected"
            class="size-4 shrink-0 text-primary"
            aria-label="Selected"
        />
    </button>
</template>
