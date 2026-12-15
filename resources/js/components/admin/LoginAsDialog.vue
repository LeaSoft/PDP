<script setup lang="ts">
// "Log in as …?": who it is and what it means, before the admin enters their account.
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useEscapableModal } from '@/composables/useEscapableModal';
import { AlertTriangle, LogIn } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    user: { name: string; email: string } | null;
    busy?: boolean;
}>();
const emit = defineEmits<{
    (e: 'cancel'): void;
    (e: 'confirm'): void;
}>();

const open = computed(() => !!props.user);
const initials = computed(() =>
    (props.user?.name || props.user?.email || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join(''),
);
function cancel() {
    if (!props.busy) emit('cancel');
}
useEscapableModal(open, cancel);
</script>

<template>
    <Dialog :open="open" @update:open="(v) => !v && cancel()">
        <DialogContent class="gap-0 overflow-hidden p-0 sm:max-w-md">
            <div class="px-6 pt-6 pb-5 text-center" data-test="login-as-dialog">
                <div
                    class="mx-auto grid size-12 place-items-center rounded-full bg-primary/10 text-primary"
                >
                    <LogIn class="size-6" aria-hidden="true" />
                </div>
                <DialogTitle class="mt-4 text-lg font-semibold">
                    Log in as this user?
                </DialogTitle>
                <DialogDescription class="sr-only">
                    You will work in their account until you go back to yours.
                </DialogDescription>

                <div
                    v-if="user"
                    class="mt-4 flex items-center gap-3 rounded-lg border bg-muted/40 px-3 py-2.5 text-left"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-full bg-primary text-xs font-semibold text-primary-foreground"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium">{{
                            user.name
                        }}</span>
                        <span
                            class="block truncate text-xs text-muted-foreground"
                            >{{ user.email }}</span
                        >
                    </span>
                </div>

                <div
                    class="mt-4 flex gap-2.5 rounded-lg bg-amber-50 px-3 py-2.5 text-left text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <AlertTriangle
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        Everything you do there is done as them. A bar at the
                        bottom of the screen leads back to your account.
                    </span>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t bg-muted/30 px-6 py-4">
                <button
                    type="button"
                    class="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                    :disabled="busy"
                    @click="cancel"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                    :disabled="busy"
                    data-test="login-as-confirm"
                    @click="emit('confirm')"
                >
                    <LogIn class="size-4" aria-hidden="true" />
                    {{ busy ? 'Logging in…' : 'Log in' }}
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
