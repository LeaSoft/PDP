<script setup lang="ts">
import { computed } from 'vue'
import EntryFiles from '@/components/pdps/EntryFiles.vue'
import { formatKyivDateTime } from '@/utils/date'
import { entryCaption } from '@/utils/progressFiles'

type Pdp = {
  id: number
  title: string
}

const props = defineProps<{
  selectedPdp: Pdp | null
  annex: any | null
  isOwner: boolean
  hideHeading?: boolean
  /** Criteria with entries waiting for approval (not part of the annex document) */
  pending?: { skillId: number; skill: string; index: number; text: string; count: number }[]
  /** You are a mentor of this PDP: the pending entries are yours to approve */
  isMentor?: boolean
}>()

const emit = defineEmits<{
  (e: 'openProgressModal', skillId: number, criterionIndex: number, criterionText: string): void
  (e: 'openPending', skillId: number, criterionIndex: number): void
}>()

const pendingTotal = computed(() => (props.pending ?? []).reduce((n, p) => n + p.count, 0))
</script>

<template>
  <template v-if="selectedPdp">
    <h3 v-if="!hideHeading" class="mb-3 text-lg font-semibold">{{ selectedPdp.title }}</h3>
    <!-- Entries waiting for approval: the tab's amber count leads here; they join the annex once approved -->
    <section
      v-if="pendingTotal"
      class="mb-4 rounded-md border border-[#f5d9a8] bg-[#fff8eb] p-3 dark:border-[#5a4318] dark:bg-[#2a2010]"
      data-test="annex-pending"
    >
      <h4 class="mb-1 text-[12.5px] font-semibold tracking-[.4px] text-[#b45309] uppercase dark:text-[#f0b25a]">
        Waiting for approval · {{ pendingTotal }}
      </h4>
      <p class="mb-2 text-xs text-muted-foreground">
        {{ isMentor ? 'Open a criterion to approve or return its entries.' : 'Your mentor approves these entries; then they join the annex.' }}
      </p>
      <ul class="space-y-1 text-sm">
        <li v-for="p in pending" :key="p.skillId + ':' + p.index">
          <button
            type="button"
            class="w-full rounded px-2 py-1 text-left hover:bg-[#fdecc8] dark:hover:bg-[#3a2c14]"
            @click="emit('openPending', p.skillId, p.index)"
          >
            <span class="text-muted-foreground">{{ p.skill }} →</span>
            {{ p.text }}
            <span class="text-xs text-[#b45309] dark:text-[#f0b25a]">· {{ p.count === 1 ? '1 entry' : `${p.count} entries` }}</span>
          </button>
        </li>
      </ul>
    </section>
    <div v-if="(annex?.skills || []).length" class="grid grid-cols-1 gap-4 md:grid-cols-4">
      <!-- Sidebar: skills list -->
      <div data-tour="annex-skills" class="md:col-span-1 border rounded-md p-2 max-h-[60vh] overflow-auto">
        <h3 class="mb-2 text-xs font-semibold text-muted-foreground">Skills</h3>
        <ul class="space-y-1 text-sm">
          <li v-for="s in (annex?.skills || [])" :key="s.id">
            <a class="block rounded px-2 py-1 hover:bg-muted" :href="'#skill-' + s.id">{{ s.skill }}</a>
          </li>
        </ul>
      </div>
      <!-- Document body -->
      <div class="md:col-span-3 space-y-6">
        <div v-for="(s, si) in (annex?.skills || [])" :key="s.id" :id="'skill-' + s.id" class="rounded-md border">
          <div class="border-b bg-muted/50 px-3 py-2">
            <h4 class="font-semibold">{{ s.skill }}</h4>
            <div class="text-xs text-muted-foreground">{{ s.description }}</div>
          </div>
          <div class="p-3 space-y-4">
            <div v-for="(c, ci) in s.criteria" :key="c.index" :data-tour="si === 0 && ci === 0 ? 'annex-criterion' : undefined">
              <div class="flex items-start justify-between gap-2">
                <div class="font-medium">• {{ c.text }}</div>
                <button
                  v-if="isOwner"
                  class="shrink-0 rounded-md border px-2.5 py-1 text-[11px] font-medium hover:bg-muted"
                  @click="emit('openProgressModal', s.id, c.index, c.text)"
                >
                  + Add Entry
                </button>
              </div>
              <div v-if="c.entries && c.entries.length" class="mt-1 space-y-2">
                <div v-for="e in c.entries" :key="e.id" class="rounded-md bg-muted/40 px-3 py-2 text-sm">
                  <div class="mb-1 text-[11px] text-muted-foreground">{{ formatKyivDateTime(e.created_at) }}<span v-if="e.user"> · {{ e.user.name }}</span></div>
                  <div class="whitespace-pre-line">{{ e.note }}</div>
                  <EntryFiles :files="e.files ?? []" :caption="entryCaption(e.user?.name, formatKyivDateTime(e.created_at))" />
                </div>
              </div>
              <div v-else class="mt-1 text-sm text-muted-foreground">No approved entries.</div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <p v-else class="text-sm text-muted-foreground">There are no skills in the PDP.</p>
  </template>
  <p v-else class="text-sm text-muted-foreground">Select a PDP to generate the Annex.</p>
</template>