<script setup lang="ts">
import '@/plugins/echarts'
import { computed } from 'vue'
import VChart from 'vue-echarts'

/** Results received hour by hour (bars) and the running total (line). */
const props = defineProps<{ timeline: { hour: string; received: number; total: number }[]; total: number }>()
const label = (h: string) => new Date(h.replace(' ', 'T')).toLocaleString([], { hour: 'numeric', day: 'numeric', month: 'short' })
const option = computed(() => ({
  aria: { enabled: true },
  grid: { left: 4, right: 8, top: 24, bottom: 4, containLabel: true },
  tooltip: { trigger: 'axis', confine: true },
  legend: { top: 0, right: 0, itemWidth: 10, itemHeight: 10, textStyle: { fontSize: 11, color: '#6b7280' } },
  xAxis: { type: 'category', data: props.timeline.map((t) => label(t.hour)), axisLabel: { fontSize: 10, color: '#9ca3af' }, axisTick: { show: false } },
  yAxis: [
    { type: 'value', max: props.total || undefined, axisLabel: { fontSize: 10, color: '#9ca3af' }, splitLine: { lineStyle: { color: '#f3f4f6' } } },
    { type: 'value', show: false },
  ],
  series: [
    { name: 'Total in', type: 'line', smooth: true, symbol: 'none', data: props.timeline.map((t) => t.total), lineStyle: { width: 3, color: '#991b1b' }, areaStyle: { color: 'rgba(153,27,27,0.08)' } },
    { name: 'Per hour', type: 'bar', yAxisIndex: 1, barMaxWidth: 10, data: props.timeline.map((t) => t.received), itemStyle: { color: '#d1d5db', borderRadius: [3, 3, 0, 0] } },
  ],
}))
</script>

<template>
  <VChart v-if="timeline.length" :option="option" autoresize class="h-full w-full" />
  <p v-else class="flex h-full items-center justify-center text-sm text-gray-400">No results received yet.</p>
</template>
