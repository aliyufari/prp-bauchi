<script setup lang="ts">
import { AlertOctagon, AlertTriangle, CheckCircle2, Info } from 'lucide-vue-next'

defineProps<{ items: { level: 'high' | 'medium' | 'info'; title: string; detail: string }[] }>()

const STYLE = {
  high: { icon: AlertOctagon, cls: 'border-red-200 bg-red-50 text-red-800' },
  medium: { icon: AlertTriangle, cls: 'border-amber-200 bg-amber-50 text-amber-800' },
  info: { icon: Info, cls: 'border-gray-200 bg-gray-50 text-gray-700' },
} as const
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <h3 class="text-sm font-bold text-gray-900">Needs attention</h3>
    <ul v-if="items.length" class="mt-3 space-y-2">
      <li v-for="(item, i) in items" :key="i" :class="['flex gap-3 rounded-xl border p-3', STYLE[item.level].cls]">
        <component :is="STYLE[item.level].icon" class="mt-0.5 h-4 w-4 shrink-0" />
        <div class="min-w-0">
          <p class="text-sm font-semibold">{{ item.title }}</p>
          <p class="mt-0.5 text-xs opacity-80">{{ item.detail }}</p>
        </div>
      </li>
    </ul>
    <p v-else class="mt-3 flex items-center gap-2 text-sm text-gray-500"><CheckCircle2 class="h-4 w-4 text-emerald-600" />Nothing urgent.</p>
  </div>
</template>
