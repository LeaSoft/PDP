import { computed, ref, watch, type Ref } from 'vue';

/**
 * Asks "Discard unsaved changes?" before a form modal closes.
 *
 * `snapshot` returns the form state; it is compared (as JSON) with the state
 * captured by `markClean()` (call it once the form is filled: on open, after
 * loading). Every way of closing (Cancel, ×, Esc, click outside) goes through
 * `requestClose()`; while `saving` is true the modal stays open.
 */
export function useDiscardGuard(options: {
    open: () => boolean;
    snapshot: () => unknown;
    close: () => void;
    saving?: () => boolean;
}) {
    const baseline = ref('');
    const confirmOpen = ref(false);

    const serialize = () => JSON.stringify(options.snapshot() ?? null);
    const isDirty = computed(() => serialize() !== baseline.value);

    function markClean() {
        baseline.value = serialize();
    }

    function requestClose() {
        if (options.saving?.()) return;
        if (isDirty.value) {
            confirmOpen.value = true;
            return;
        }
        options.close();
    }

    function discard() {
        confirmOpen.value = false;
        options.close();
    }

    // Root `update:open` handler for <Dialog>: only closing is guarded.
    function onOpenChange(value: boolean) {
        if (!value) requestClose();
    }

    watch(options.open, (isOpen) => {
        if (!isOpen) confirmOpen.value = false;
    });

    return {
        isDirty,
        confirmOpen: confirmOpen as Ref<boolean>,
        markClean,
        requestClose,
        discard,
        onOpenChange,
    };
}
