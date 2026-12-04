<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ steps: { key: string; label: string; value: number }[] }>()

const max = computed(() => Math.max(1, ...props.steps.map((s) => Number(s.value) || 0)))
const COLORS: Record<string, string> = {
  registered: 'bg-neutral-300', target: 'bg-neutral-500', pledged: 'bg-red-400',
  verified: 'bg-red-600', voted: 'bg-red-800', ourVotes: 'bg-neutral-900',
}
/** Share of the step above, so leakage between steps is visible. */
const rate = (i: number) => {
  if (i === 0) return null
  const prev = Number(props.steps[i - 1]?.value) || 0
  return prev > 0 ? Math.round(((Number(props.steps[i].value) || 0) / prev) * 100) : null
}
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <h3 class="text-sm font-bold text-gray-900">From voter to vote</h3>
    <ol class="mt-4 space-y-3">
      <li v-for="(s, i) in steps" :key="s.key">
        <div class="flex items-baseline justify-between gap-3 text-sm">
          <span class="font-medium text-gray-700">{{ s.label }}</span>
          <span class="tabular-nums">
            <b class="text-gray-900">{{ (Number(s.value) || 0).toLocaleString() }}</b>
            <span v-if="rate(i) !== null" class="ml-1.5 text-xs text-gray-400">{{ rate(i) }}%</span>
          </span>
        </div>
        <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-gray-100">
          <div :class="['h-full rounded-full', COLORS[s.key] ?? 'bg-gray-400']" :style="{ width: `${Math.max(Number(s.value) > 0 ? 1 : 0, ((Number(s.value) || 0) / max) * 100)}%` }" />
        </div>
      </li>
    </ol>
  </div>
</template>
