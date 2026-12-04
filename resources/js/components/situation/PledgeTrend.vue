<script setup lang="ts">
import '@/plugins/echarts'
import { escapeHtml } from '@/lib/charts'
import { computed } from 'vue'
import VChart from 'vue-echarts'

const props = defineProps<{ trend: { labels: string[]; pledged: number[]; verified: number[]; activities: number[] } }>()

const empty = computed(() => ![...props.trend.pledged, ...props.trend.activities].some((n) => Number(n) > 0))

const option = computed(() => ({
  aria: { enabled: true },
  color: ['#dc2626', '#171717', '#fbbf24'],
  legend: { top: 0, right: 0, itemWidth: 10, itemHeight: 10, textStyle: { fontSize: 11, color: '#6b7280' } },
  tooltip: {
    trigger: 'axis', confine: true,
    formatter: (ps: any[]) => `<b>Week of ${escapeHtml(String(ps[0]?.axisValue ?? ''))}</b><br/>`
      + ps.map((p) => `${p.marker} ${escapeHtml(p.seriesName)}: <b>${Number(p.value).toLocaleString()}</b>`).join('<br/>'),
  },
  grid: { left: 4, right: 4, top: 36, bottom: 4, containLabel: true },
  xAxis: { type: 'category', data: props.trend.labels, axisLabel: { fontSize: 10, color: '#6b7280', hideOverlap: true }, axisTick: { show: false }, axisLine: { lineStyle: { color: '#e5e7eb' } } },
  yAxis: [
    { type: 'value', minInterval: 1, axisLabel: { fontSize: 10, color: '#9ca3af' }, splitLine: { lineStyle: { color: '#f0f0f0' } } },
    { type: 'value', minInterval: 1, axisLabel: { fontSize: 10, color: '#d97706' }, splitLine: { show: false } },
  ],
  series: [
    { name: 'Pledged', type: 'line', smooth: true, symbolSize: 6, data: props.trend.pledged, areaStyle: { opacity: 0.08 } },
    { name: 'Verified', type: 'line', smooth: true, symbolSize: 6, data: props.trend.verified },
    { name: 'Activities held', type: 'bar', yAxisIndex: 1, barMaxWidth: 14, data: props.trend.activities, itemStyle: { borderRadius: [3, 3, 0, 0], opacity: 0.85 } },
  ],
}))
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <h3 class="text-sm font-bold text-gray-900">Weekly pledges vs activities</h3>
    <div v-if="!empty" class="mt-3 h-72"><VChart :option="option" autoresize class="h-full w-full" /></div>
    <p v-else class="mt-6 py-10 text-center text-sm text-gray-400">No data in the last 12 weeks.</p>
  </div>
</template>
