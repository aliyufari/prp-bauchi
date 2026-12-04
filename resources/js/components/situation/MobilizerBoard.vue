<script setup lang="ts">
import type { MobilizerRow } from '@/types/situation'
import Button from '@/components/ui/Button.vue'

defineProps<{ rows: MobilizerRow[]; manageHref?: string | null }>()

const since = (iso: string | null) => {
  if (!iso) return 'No records yet'
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000)
  return days <= 0 ? 'Active today' : days === 1 ? 'Last record yesterday' : `Last record ${days} days ago`
}
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-gray-100 bg-white shadow-sm">
    <div class="flex items-center justify-between gap-3 border-b border-gray-50 p-5">
      <h3 class="text-sm font-bold text-gray-900">Mobilizers</h3>
      <Button v-if="manageHref" variant="ghost" size="sm" :href="manageHref">Manage</Button>
    </div>
    <p v-if="!rows.length" class="p-8 text-center text-sm text-gray-400">No mobilizers in this area yet.</p>
    <ul v-else class="max-h-[26rem] divide-y divide-gray-50 overflow-auto">
      <li v-for="m in rows" :key="m.id" :class="['px-5 py-3', m.inactive || m.suspended ? 'bg-red-50/40' : '']">
        <div class="flex items-baseline justify-between gap-3">
          <p class="truncate text-sm font-semibold text-gray-900">{{ m.name }}<span v-if="m.suspended" class="ml-1.5 text-[10px] font-bold uppercase text-red-700">suspended</span></p>
          <p class="shrink-0 tabular-nums text-sm"><b>{{ m.pledged.toLocaleString() }}</b><span class="text-gray-400"> / {{ m.target ? m.target.toLocaleString() : '—' }}</span></p>
        </div>
        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${m.progress ?? 0}%` }" /></div>
        <p class="mt-1 flex justify-between gap-2 text-[11px] text-gray-500">
          <span class="truncate">{{ m.place ?? '—' }} · {{ m.verified.toLocaleString() }} verified</span>
          <span :class="m.inactive ? 'font-semibold text-red-700' : ''">{{ since(m.lastActivityAt) }}</span>
        </p>
      </li>
    </ul>
  </div>
</template>
