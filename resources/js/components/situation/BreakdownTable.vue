<script setup lang="ts">
import type { BreakdownRow } from '@/types/situation'
import { Search } from 'lucide-vue-next'
import { computed, ref } from 'vue'

const props = withDefaults(defineProps<{
  level: string | null
  rows: BreakdownRow[]
  areaName?: string | null
  /** Hide the people columns (aspirants see totals of their constituency, not staffing). */
  compact?: boolean
}>(), { areaName: null, compact: false })

const LEVEL: Record<string, string> = { zone: 'Zones', lga: 'LGAs', ward: 'Wards', pu: 'Polling units' }
type Key = keyof BreakdownRow
const search = ref('')
const sortKey = ref<Key>('registered')
const sortDir = ref<'asc' | 'desc'>('desc')

const columns = computed(() => [
  { key: 'name', label: 'Name' },
  { key: 'registered', label: 'Registered' },
  { key: 'target', label: 'Target' },
  { key: 'pledged', label: 'Pledged' },
  { key: 'pledgedPct', label: '% target' },
  { key: 'verified', label: 'Verified' },
  ...(props.compact ? [] : [
    { key: 'mobilizers', label: 'Mobilizers' },
    { key: 'agentCoveragePct', label: 'PU agents' },
  ]),
  { key: 'activities', label: 'Activities' },
  { key: 'ourVotes', label: 'Our votes' },
  { key: 'conversionPct', label: 'Pledge → vote' },
] as { key: Key; label: string }[])

const sorted = computed(() => {
  const q = search.value.trim().toLowerCase()
  const dir = sortDir.value === 'asc' ? 1 : -1
  return props.rows
    .filter((r) => !q || r.name.toLowerCase().includes(q))
    .sort((a, b) => {
      const x = a[sortKey.value], y = b[sortKey.value]
      if (typeof x === 'string' || typeof y === 'string') return String(x ?? '').localeCompare(String(y ?? '')) * dir
      return ((Number(x) || 0) - (Number(y) || 0)) * dir
    })
})
function sortBy(key: Key) {
  if (sortKey.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  else { sortKey.value = key; sortDir.value = key === 'name' ? 'asc' : 'desc' }
}
const fmt = (n: number | null | undefined) => (Number(n) || 0).toLocaleString()
const tone = (pct: number) => (pct >= 60 ? 'bg-emerald-600' : pct >= 25 ? 'bg-amber-500' : 'bg-red-600')
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-gray-100 bg-white shadow-sm">
    <div class="flex flex-col gap-3 border-b border-gray-50 p-5 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h3 class="text-sm font-bold text-gray-900">{{ LEVEL[level ?? ''] ?? 'Areas' }}<span v-if="areaName"> in {{ areaName }}</span></h3>
      </div>
      <label class="relative block w-full sm:w-56">
        <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
        <input v-model="search" type="search" placeholder="Search…" aria-label="Search areas" class="h-10 w-full rounded-xl border border-gray-200 bg-white pr-3 pl-9 text-sm text-gray-900 outline-none focus:border-red-600 focus:ring-2 focus:ring-red-600/20" />
      </label>
    </div>
    <p v-if="!rows.length" class="p-8 text-center text-sm text-gray-400">No areas below this level.</p>
    <div v-else class="max-h-[30rem] overflow-auto">
      <table class="w-full min-w-[56rem] text-left text-sm">
        <thead class="sticky top-0 z-10 bg-gray-50 text-[11px] font-semibold uppercase tracking-wide text-gray-500">
          <tr>
            <th v-for="c in columns" :key="c.key" scope="col" class="whitespace-nowrap px-4 py-2.5" :aria-sort="sortKey === c.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
              <button type="button" class="inline-flex items-center gap-1 hover:text-red-700" @click="sortBy(c.key)">{{ c.label }}<span v-if="sortKey === c.key" aria-hidden="true">{{ sortDir === 'asc' ? '↑' : '↓' }}</span></button>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="r in sorted" :key="r.id" class="hover:bg-red-50/30">
            <td class="whitespace-nowrap px-4 py-2.5 font-medium text-gray-900">{{ r.name }}</td>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ fmt(r.registered) }}</td>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ fmt(r.target) }}</td>
            <td class="px-4 py-2.5 tabular-nums font-semibold text-gray-900">{{ fmt(r.pledged) }}</td>
            <td class="px-4 py-2.5">
              <div class="flex items-center gap-2">
                <div class="h-1.5 w-16 overflow-hidden rounded-full bg-gray-100"><div :class="['h-full rounded-full', tone(r.pledgedPct)]" :style="{ width: `${Math.min(100, r.pledgedPct)}%` }" /></div>
                <span class="tabular-nums text-xs text-gray-600">{{ r.pledgedPct }}%</span>
              </div>
            </td>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ fmt(r.verified) }}</td>
            <template v-if="!compact">
              <td class="px-4 py-2.5 tabular-nums" :class="r.mobilizers ? 'text-gray-700' : 'font-semibold text-red-700'">{{ fmt(r.mobilizers) }}</td>
              <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ r.agentCoveragePct }}%</td>
            </template>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ fmt(r.activities) }}</td>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ r.reportedPus ? fmt(r.ourVotes) : '—' }}<span v-if="r.leader && r.reportedPus" class="ml-1 text-[10px] text-gray-400">lead {{ r.leader }}</span></td>
            <td class="px-4 py-2.5 tabular-nums text-gray-700">{{ r.conversionPct === null ? '—' : `${r.conversionPct}%` }}</td>
          </tr>
          <tr v-if="!sorted.length"><td :colspan="columns.length" class="px-4 py-10 text-center text-sm text-gray-500">Nothing matches your search.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
