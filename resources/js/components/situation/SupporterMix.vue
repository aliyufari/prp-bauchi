<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ mix: { gender: Record<string, number>; age: Record<string, number>; pvc: { yes: number; no: number; unknown: number } } }>()

const groups = computed(() => [
  { title: 'PVC in hand', rows: [['Has PVC', props.mix.pvc.yes], ['No PVC', props.mix.pvc.no], ['Not asked', props.mix.pvc.unknown]] },
  { title: 'Gender', rows: Object.entries(props.mix.gender).map(([k, v]) => [k === 'unknown' ? 'Not given' : k[0].toUpperCase() + k.slice(1), v]) },
  { title: 'Age', rows: Object.entries(props.mix.age).sort().map(([k, v]) => [k === 'unknown' ? 'Not given' : k, v]) },
].map((g) => ({ ...g, total: g.rows.reduce((s, [, v]) => s + Number(v), 0) })))
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <h3 class="text-sm font-bold text-gray-900">Supporters</h3>
    <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-3">
      <div v-for="g in groups" :key="g.title">
        <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400">{{ g.title }}</p>
        <ul class="mt-2 space-y-2">
          <li v-for="[label, value] in g.rows" :key="String(label)">
            <div class="flex justify-between text-xs"><span class="text-gray-600">{{ label }}</span><span class="tabular-nums font-semibold">{{ Number(value).toLocaleString() }}</span></div>
            <div class="mt-0.5 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-neutral-800" :style="{ width: `${g.total ? (Number(value) / g.total) * 100 : 0}%` }" /></div>
          </li>
          <li v-if="!g.total" class="text-xs text-gray-400">No data yet.</li>
        </ul>
      </div>
    </div>
  </div>
</template>
