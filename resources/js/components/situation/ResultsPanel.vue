<script setup lang="ts">
import '@/plugins/echarts'
import { compact } from '@/lib/charts'
import type { Situation } from '@/types/situation'
import { computed } from 'vue'
import VChart from 'vue-echarts'

const props = defineProps<{ results: Situation['results']; pollingUnits: number; officeLabel?: string | null }>()

const reportedPct = computed(() => (props.pollingUnits ? Math.round((props.results.reportedPus / props.pollingUnits) * 100) : 0))
const option = computed(() => ({
  aria: { enabled: true },
  grid: { left: 4, right: 36, top: 4, bottom: 4, containLabel: true },
  tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' }, confine: true },
  xAxis: { type: 'value', axisLabel: { fontSize: 10, color: '#9ca3af', formatter: (v: number) => compact(v) }, splitLine: { lineStyle: { color: '#f0f0f0' } } },
  yAxis: { type: 'category', inverse: true, data: props.results.parties.map((p) => p.party), axisTick: { show: false }, axisLabel: { fontSize: 11, color: '#374151', fontWeight: 600 } },
  series: [{
    type: 'bar', barMaxWidth: 16,
    data: props.results.parties.map((p) => ({ value: p.votes, itemStyle: { color: p.party === props.results.ourParty ? '#dc2626' : '#a3a3a3', borderRadius: [0, 4, 4, 0] } })),
    label: { show: true, position: 'right', fontSize: 10, color: '#6b7280', formatter: (p: any) => compact(p.value) },
  }],
}))
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-3">
      <div>
        <h3 class="text-sm font-bold text-gray-900">Results{{ officeLabel ? ` · ${officeLabel}` : '' }}</h3>
        <p class="mt-1 text-xs text-gray-500">{{ results.reportedPus.toLocaleString() }} of {{ pollingUnits.toLocaleString() }} polling units reported ({{ reportedPct }}%)</p>
      </div>
      <div class="text-right">
        <p class="text-2xl font-black tabular-nums text-red-700">{{ results.ourShare }}%</p>
        <p class="text-[11px] text-gray-500">{{ results.ourParty }} share · {{ results.ourVotes.toLocaleString() }} votes</p>
      </div>
    </div>
    <div v-if="results.parties.length" class="mt-3 h-56"><VChart :option="option" autoresize class="h-full w-full" /></div>
    <p v-else class="py-10 text-center text-sm text-gray-400">No results for the active election yet.</p>
  </div>
</template>
