<script setup lang="ts">
import type { TallyFlag } from '@/types/analysis'
import { AlertTriangle, ShieldCheck } from 'lucide-vue-next'
import { computed, ref } from 'vue'

/** Results that need a second look, serious ones first. */
const props = defineProps<{ flags: TallyFlag[]; counts: Record<string, number> }>()
const emit = defineEmits<{ open: [flag: TallyFlag] }>()
const LABELS: Record<string, string> = {
  over_voting: 'Over-voting', over_accreditation: 'Over-accreditation', disputed: 'Disputed',
  high_turnout: 'Turnout 80%+', no_votes: 'No valid votes', no_evidence: 'No sheet photo',
}
const SERIOUS = ['over_voting', 'over_accreditation', 'disputed']
const type = ref<string>('')
const chips = computed(() => Object.keys(LABELS).filter((k) => props.counts[k]).map((k) => ({ key: k, label: LABELS[k], n: props.counts[k], serious: SERIOUS.includes(k) })))
const list = computed(() => props.flags.filter((f) => (type.value ? f.type === type.value : f.severity === 'critical')).slice(0, 40))
</script>

<template>
  <div class="flex h-full flex-col rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <div class="flex items-center justify-between gap-2">
      <h3 class="text-sm font-bold text-gray-900">Checks</h3>
      <span class="text-xs text-gray-500">{{ type ? LABELS[type] : 'Serious problems' }}</span>
    </div>
    <div class="mt-3 flex flex-wrap gap-1.5">
      <button
        v-for="c in chips" :key="c.key" type="button"
        class="rounded-full border px-2.5 py-1 text-[11px] font-bold transition"
        :class="type === c.key ? 'border-gray-900 bg-gray-900 text-white' : c.serious ? 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100' : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'"
        @click="type = type === c.key ? '' : c.key"
      >{{ c.label }} · {{ c.n.toLocaleString() }}</button>
    </div>
    <ul v-if="list.length" class="mt-3 max-h-72 divide-y divide-gray-100 overflow-y-auto">
      <li v-for="f in list" :key="`${f.type}-${f.pu_id}`">
        <button type="button" class="flex w-full items-start gap-2.5 py-2 text-left hover:bg-gray-50" @click="emit('open', f)">
          <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" :class="f.severity === 'critical' ? 'text-red-600' : 'text-amber-500'" />
          <span class="min-w-0">
            <span class="block truncate text-sm font-semibold text-gray-900">{{ f.pu }} <span class="font-normal text-gray-400">{{ f.code }}</span></span>
            <span class="block truncate text-xs text-gray-500">{{ f.label }} · {{ f.ward }}, {{ f.lga }}</span>
          </span>
        </button>
      </li>
    </ul>
    <p v-else class="m-auto flex items-center gap-2 py-8 text-sm text-emerald-700"><ShieldCheck class="h-4 w-4" /> Nothing serious to check.</p>
  </div>
</template>
