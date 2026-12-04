<script setup lang="ts">
import type { ActivityItem } from '@/types/situation'
import Button from '@/components/ui/Button.vue'
import { CalendarDays, MapPin } from 'lucide-vue-next'
import { ref } from 'vue'

defineProps<{
  activities: { upcoming: ActivityItem[]; recent: ActivityItem[] }
  effect: { type: string; events: number; pledges: number; perEvent: number }[]
  manageHref?: string | null
}>()

const tab = ref<'upcoming' | 'recent' | 'effect'>('upcoming')
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '')
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-gray-100 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-50 p-5">
      <h3 class="text-sm font-bold text-gray-900">Campaign activities</h3>
      <div class="flex items-center gap-3">
        <div class="inline-flex rounded-lg bg-gray-100 p-0.5 text-xs font-semibold" role="tablist">
          <button v-for="t in ([['upcoming', 'Upcoming'], ['recent', 'Held'], ['effect', 'What works']] as const)" :key="t[0]" type="button" role="tab" :aria-selected="tab === t[0]"
            :class="['rounded-md px-2.5 py-1', tab === t[0] ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500']" @click="tab = t[0]">{{ t[1] }}</button>
        </div>
        <Button v-if="manageHref" variant="ghost" size="sm" :href="manageHref">All</Button>
      </div>
    </div>

    <div v-if="tab === 'effect'" class="p-5">
      <p v-if="!effect.length" class="py-6 text-center text-sm text-gray-400">No tagged pledges yet.</p>
      <ul v-else class="space-y-3">
        <li v-for="e in effect" :key="e.type">
          <div class="flex justify-between text-sm"><span class="font-medium text-gray-700">{{ e.type }}</span><span class="tabular-nums"><b>{{ e.perEvent }}</b> <span class="text-xs text-gray-400">per event · {{ e.events }} held</span></span></div>
          <div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${Math.min(100, (e.perEvent / Math.max(1, ...effect.map((x) => x.perEvent))) * 100)}%` }" /></div>
        </li>
      </ul>
    </div>

    <ul v-else class="divide-y divide-gray-50">
      <li v-for="a in (tab === 'upcoming' ? activities.upcoming : activities.recent)" :key="a.id" class="flex items-start justify-between gap-3 px-5 py-3">
        <div class="min-w-0">
          <p class="truncate text-sm font-semibold text-gray-900">{{ a.title }}</p>
          <p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-500">
            <span class="inline-flex items-center gap-1"><CalendarDays class="h-3 w-3" />{{ when(a.startsAt) }}</span>
            <span v-if="a.venue || a.place" class="inline-flex items-center gap-1"><MapPin class="h-3 w-3" />{{ a.venue || a.place }}</span>
            <span v-if="a.type">{{ a.type }}</span>
          </p>
        </div>
        <div class="shrink-0 text-right text-xs">
          <p v-if="tab === 'recent'" class="font-bold tabular-nums text-gray-900">{{ a.pledges.toLocaleString() }} <span class="font-normal text-gray-400">pledges</span></p>
          <p v-if="tab === 'recent' && a.attended" class="text-gray-400">{{ a.attended.toLocaleString() }} attended</p>
          <p v-if="tab === 'upcoming' && a.expected" class="text-gray-500">~{{ a.expected.toLocaleString() }} expected</p>
        </div>
      </li>
      <li v-if="!(tab === 'upcoming' ? activities.upcoming : activities.recent).length" class="px-5 py-10 text-center text-sm text-gray-400">
        {{ tab === 'upcoming' ? 'Nothing planned yet.' : 'No activities held yet.' }}
      </li>
    </ul>
  </div>
</template>
