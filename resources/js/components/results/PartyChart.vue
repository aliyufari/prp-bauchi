<script setup lang="ts">
import '@/plugins/echarts'
import { compact } from '@/lib/charts'
import { partyColors } from '@/lib/parties'
import type { TallyParty } from '@/types/analysis'
import { computed } from 'vue'
import VChart from 'vue-echarts'

/** Votes per party as horizontal bars, our party in red. */
const props = withDefaults(defineProps<{ parties: TallyParty[]; ours: string; max?: number; renderer?: 'canvas' | 'svg'; animate?: boolean }>(), {
  max: 10, renderer: 'canvas', animate: true,
})

const shown = computed(() => props.parties.slice(0, props.max))
const colors = computed(() => partyColors(props.parties.map((p) => p.party), props.ours))
const option = computed(() => ({
  animation: props.animate,
  aria: { enabled: true },
  grid: { left: 4, right: 92, top: 4, bottom: 4, containLabel: true },
  tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' }, confine: true, valueFormatter: (v: number) => v.toLocaleString() },
  xAxis: { type: 'value', axisLabel: { fontSize: 10, color: '#9ca3af', formatter: (v: number) => compact(v) }, splitLine: { lineStyle: { color: '#f3f4f6' } } },
  yAxis: {
    type: 'category', inverse: true, data: shown.value.map((p) => p.party), axisTick: { show: false }, axisLine: { show: false },
    axisLabel: { fontSize: 12, fontWeight: 700, color: '#111827' },
  },
  series: [{
    type: 'bar', barMaxWidth: 22, barCategoryGap: '28%',
    data: shown.value.map((p) => ({ value: p.votes, itemStyle: { color: colors.value[p.party], borderRadius: [0, 4, 4, 0] } })),
    label: {
      show: true, position: 'right', fontSize: 11, color: '#374151',
      formatter: (x: any) => `${x.value.toLocaleString()}  ·  ${shown.value[x.dataIndex].share}%`,
    },
  }],
}))
</script>

<template>
  <VChart :option="option" :init-options="{ renderer }" autoresize class="h-full w-full" />
</template>
