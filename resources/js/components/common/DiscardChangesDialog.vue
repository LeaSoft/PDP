<script setup lang="ts">
// Nested dialog shown on top of a form modal when it is closed with changes
// (or, with title/description/confirmLabel, any red confirm inside a form modal).
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{
    open: boolean;
    title?: string;
    description?: string;
    confirmLabel?: string;
}>();
const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'discard'): void;
}>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="z-[60] gap-0 p-0 sm:max-w-md"
            @open-auto-focus.prevent
        >
            <div class="px-5 pt-5 pr-12 pb-4" data-test="discard-dialog">
                <DialogTitle class="text-lg font-semibold">
                    {{ title ?? 'Discard unsaved changes?' }}
                </DialogTitle>
                <DialogDescription class="mt-3 text-sm text-muted-foreground">
                    {{
                        description ??
                        'The changes you made in this window will be lost.'
                    }}
                </DialogDescription>
            </div>
            <div class="flex justify-end gap-2 border-t px-5 py-4">
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 text-sm font-medium hover:bg-muted"
                    data-test="discard-cancel"
                    @click="emit('update:open', false)"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-md bg-red-600 px-3 py-2 text-sm font-medium text-white hover:bg-red-700"
                    data-test="discard-confirm"
                    @click="emit('discard')"
                >
                    {{ confirmLabel ?? 'Discard' }}
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
