<script setup lang="ts">
import { fmt, partyColors } from '@/lib/parties'
import type { TallyRow } from '@/types/analysis'
import { ChevronRight } from 'lucide-vue-next'
import { computed } from 'vue'

/**
 * Collation by unit (LGA, ward or polling unit). Click a row to go one level down.
 * The same table is used on screen and in the printed report (`compact`).
 */
const props = withDefaults(defineProps<{
  rows: TallyRow[]
  group: 'lga' | 'ward' | 'pu'
  ours: string
  ranked: string[]
  compact?: boolean
}>(), { compact: false })
const emit = defineEmits<{ open: [row: TallyRow] }>()

const colors = computed(() => partyColors(props.ranked, props.ours))
const isPu = computed(() => props.group === 'pu')
const label = computed(() => ({ lga: 'LGA', ward: 'Ward', pu: 'Polling unit' })[props.group])
const STATUS: Record<string, string> = {
  verified: 'bg-emerald-50 text-emerald-700', pending: 'bg-amber-50 text-amber-700',
  disputed: 'bg-red-50 text-red-700', missing: 'bg-gray-100 text-gray-500',
}
const statusText = (s: string | null) => (s === 'missing' || !s ? 'Not in' : s[0].toUpperCase() + s.slice(1))
</script>

<template>
  <div class="overflow-x-auto">
    <table class="w-full text-left" :class="compact ? 'text-[10px]' : 'min-w-[860px] text-sm'">
      <thead>
        <tr class="border-b border-gray-200 text-[11px] font-bold tracking-wide text-gray-500 uppercase" :class="compact && 'text-[9px]'">
          <th class="py-2 pr-3">{{ label }}</th>
          <th class="py-2 pr-3">{{ isPu ? 'Status' : 'Reported' }}</th>
          <th class="py-2 pr-3 text-right">Turnout</th>
          <th class="py-2 pr-3 text-right">Valid votes</th>
          <th class="py-2 pr-3">Leading</th>
          <th class="py-2 pr-3 text-right">Lead</th>
          <th class="py-2 pr-3 text-right">{{ ours }}</th>
          <th class="py-2 text-right">Checks</th>
          <th v-if="!compact" class="w-6" />
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="row in rows"
          :key="row.id"
          class="border-b border-gray-100 last:border-0"
          :class="!compact && 'cursor-pointer transition hover:bg-red-50/40'"
          @click="!compact && emit('open', row)"
        >
          <td class="py-2.5 pr-3" :class="compact && 'py-1'">
            <p class="font-semibold text-gray-900">{{ row.name }}</p>
            <p v-if="row.code" class="text-xs text-gray-400" :class="compact && 'text-[9px]'">{{ row.code }}</p>
          </td>
          <td class="py-2.5 pr-3" :class="compact && 'py-1'">
            <span v-if="isPu" class="rounded-full px-2 py-0.5 text-[11px] font-bold" :class="STATUS[row.status ?? 'missing']">{{ statusText(row.status) }}</span>
            <div v-else class="min-w-[110px]">
              <p class="tabular-nums text-gray-700">{{ fmt(row.counted) }} <span class="text-gray-400">/ {{ fmt(row.pus) }}</span></p>
              <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${row.reported_pct}%` }" /></div>
            </div>
          </td>
          <td class="py-2.5 pr-3 text-right tabular-nums text-gray-700" :class="compact && 'py-1'">{{ row.counted ? `${row.turnout}%` : '—' }}</td>
          <td class="py-2.5 pr-3 text-right font-semibold tabular-nums text-gray-900" :class="compact && 'py-1'">{{ row.counted ? fmt(row.valid) : '—' }}</td>
          <td class="py-2.5 pr-3" :class="compact && 'py-1'">
            <span v-if="row.tie" class="font-bold text-amber-700">Tie</span>
            <span v-else-if="row.leader" class="inline-flex items-center gap-1.5 font-bold" :class="row.leader === ours ? 'text-red-800' : 'text-gray-900'">
              <span class="h-2.5 w-2.5 rounded-sm" :style="{ background: colors[row.leader] ?? '#9ca3af' }" />{{ row.leader }}
              <span class="font-normal text-gray-500">{{ row.leader_share }}%</span>
            </span>
            <span v-else class="text-gray-400">—</span>
          </td>
          <td class="py-2.5 pr-3 text-right tabular-nums text-gray-700" :class="compact && 'py-1'">{{ row.leader ? fmt(row.margin) : '—' }}</td>
          <td class="py-2.5 pr-3 text-right tabular-nums" :class="[compact && 'py-1', row.leader === ours && !row.tie ? 'font-bold text-red-800' : 'text-gray-700']">
            {{ row.counted ? `${row.ours_share}%` : '—' }}
          </td>
          <td class="py-2.5 text-right" :class="compact && 'py-1'">
            <span v-if="row.flags" class="rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-bold text-red-700">{{ row.flags }}</span>
            <span v-else class="text-gray-300">—</span>
          </td>
          <td v-if="!compact" class="py-2.5 pl-1"><ChevronRight class="h-4 w-4 text-gray-300" /></td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
