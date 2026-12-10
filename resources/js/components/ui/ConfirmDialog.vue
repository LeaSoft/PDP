<script setup lang="ts">
import type { ConfirmOptions } from '@/composables/useConfirm'
import { useEscapableModal } from '@/composables/useEscapableModal'
import { X } from 'lucide-vue-next'
import { computed, nextTick, onMounted, onBeforeUnmount, ref } from 'vue'

const open = ref(false)
const message = ref('')
const options = ref<ConfirmOptions>({})
const cancelBtn = ref<HTMLButtonElement | null>(null)
let resolver: null | ((v: boolean) => void) = null

function onOpen(e: CustomEvent) {
  const d = e.detail as { message: string; resolve: (v: boolean) => void } & ConfirmOptions
  // A dialog still open is answered "no" before the new one replaces it
  if (resolver) resolver(false)
  message.value = d.message || ''
  options.value = { title: d.title, confirmLabel: d.confirmLabel, danger: d.danger }
  resolver = d.resolve
  open.value = true
  // Enter must not confirm a delete by accident: focus starts on Cancel
  nextTick(() => cancelBtn.value?.focus())
}

function close(v: boolean) {
  open.value = false
  if (resolver) resolver(v)
  resolver = null
}

useEscapableModal(computed(() => open.value), () => close(false))

onMounted(() => {
  window.addEventListener('app:confirm:open', onOpen as EventListener)
})

onBeforeUnmount(() => {
  window.removeEventListener('app:confirm:open', onOpen as EventListener)
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" role="alertdialog" aria-modal="true" :aria-labelledby="options.title ? 'confirm-title' : undefined" aria-describedby="confirm-message" data-confirm-dialog>
      <!-- With a title: header, text and footer as in the prototype; without: the short message box -->
      <div v-if="options.title" class="w-full max-w-md rounded-xl border border-border bg-background shadow-xl">
        <div class="flex items-start justify-between gap-4 px-6 pt-5">
          <h2 id="confirm-title" class="text-lg font-semibold">{{ options.title }}</h2>
          <button type="button" class="-mr-2 grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" aria-label="Close" @click="close(false)">
            <X class="size-4" />
          </button>
        </div>
        <p id="confirm-message" class="px-6 pt-3 pb-5 text-sm break-words text-muted-foreground">{{ message }}</p>
        <div class="flex justify-end gap-2 border-t px-6 py-4">
          <button ref="cancelBtn" class="rounded-md border px-4 py-2 text-sm hover:bg-muted" @click="close(false)">Cancel</button>
          <button
            class="rounded-md px-4 py-2 text-sm font-medium hover:opacity-90"
            :class="options.danger ? 'bg-destructive text-white' : 'bg-primary text-primary-foreground'"
            data-test="confirm-ok"
            @click="close(true)"
          >
            {{ options.confirmLabel || 'OK' }}
          </button>
        </div>
      </div>
      <div v-else class="w-full max-w-sm rounded-xl border border-border bg-background p-4 shadow-xl">
        <div id="confirm-message" class="mb-2 text-sm break-words">{{ message }}</div>
        <div class="mt-4 flex justify-end gap-2">
          <button ref="cancelBtn" class="rounded border px-3 py-2 text-xs hover:bg-muted" @click="close(false)">Cancel</button>
          <button
            class="rounded px-3 py-2 text-xs font-medium hover:opacity-90"
            :class="options.danger ? 'bg-destructive text-white' : 'bg-primary text-primary-foreground'"
            @click="close(true)"
          >
            {{ options.confirmLabel || 'OK' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
