<script setup lang="ts">
import { downloadFile, downloading } from '@/lib/download'
/**
 * Aspirant dashboard: a read-only campaign report for his constituency.
 * Area figures are totals only; names appear only for his own campaign teams.
 */
import '@/plugins/echarts'
import SituationRoom from '@/components/situation/SituationRoom.vue'
import Button from '@/components/ui/Button.vue'
import type { Situation } from '@/types/situation'
import { escapeHtml } from '@/lib/charts'
import { Link } from '@inertiajs/vue3'
import { AlertTriangle, Download, MapPin, Users2 } from 'lucide-vue-next'
import { computed } from 'vue'
import VChart from 'vue-echarts'

const props = defineProps<{
  profile: { name: string; title: string | null; office: string | null; constituency: string | null; vision: string | null; mission: string | null; imageUrl: string | null }
  notice: string | null
  situation: Situation | null
  tasks: { total: number; officials: number; evidence: number; figures: number; done: number } | null
  momentum: { labels: string[]; members: number[]; agents: number[]; mobilizers: number[] } | null
  team: {
    teams: { id: string; name: string; lead: string | null; members: number; active: boolean }[]
    people: number; active: number; joinedLast30: number
    recent: { id: string; name: string; joinedAt: string | null }[]
  }
}>()

const initials = computed(() => props.profile.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase())
const updated = computed(() => (props.situation ? new Date(props.situation.generatedAt).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : ''))
const pct = (n: number, d: number) => (d > 0 ? Math.round((n / d) * 100) : 0)

const taskRows = computed(() => (props.tasks ? [
  { label: 'Officials recorded', value: props.tasks.officials },
  { label: 'Evidence uploaded', value: props.tasks.evidence },
  { label: 'Party figures entered', value: props.tasks.figures },
  { label: 'All four tasks done', value: props.tasks.done },
] : []))

const hasMomentum = computed(() => !!props.momentum && [...props.momentum.members, ...props.momentum.agents, ...props.momentum.mobilizers].some((n) => n > 0))
const momentumOption = computed(() => ({
  aria: { enabled: true },
  color: ['#dc2626', '#171717', '#f59e0b'],
  legend: { top: 0, right: 0, itemWidth: 10, itemHeight: 10, textStyle: { fontSize: 11, color: '#6b7280' } },
  tooltip: {
    trigger: 'axis', confine: true,
    formatter: (ps: any[]) => `<b>Week of ${escapeHtml(String(ps[0]?.axisValue ?? ''))}</b><br/>` + ps.map((p) => `${p.marker} ${escapeHtml(p.seriesName)}: <b>${p.value}</b>`).join('<br/>'),
  },
  grid: { left: 4, right: 8, top: 32, bottom: 4, containLabel: true },
  xAxis: { type: 'category', data: props.momentum?.labels ?? [], axisLabel: { fontSize: 10, color: '#6b7280' }, axisTick: { show: false } },
  yAxis: { type: 'value', minInterval: 1, axisLabel: { fontSize: 10, color: '#9ca3af' }, splitLine: { lineStyle: { color: '#f0f0f0' } } },
  series: [
    { name: 'Members', type: 'line', smooth: true, data: props.momentum?.members ?? [] },
    { name: 'Party agents', type: 'line', smooth: true, data: props.momentum?.agents ?? [] },
    { name: 'Mobilizers', type: 'line', smooth: true, data: props.momentum?.mobilizers ?? [] },
  ],
}))
const card = 'rounded-2xl border border-gray-100 bg-white p-5 shadow-sm'
const heading = 'text-[11px] font-bold uppercase tracking-wider text-gray-400'
</script>

<template>
  <div class="space-y-6 sm:space-y-8">
    <!-- Hero -->
    <section class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
      <div class="flex h-1.5"><span class="flex-1 bg-red-600" /><span class="flex-1 bg-white" /><span class="flex-1 bg-neutral-900" /></div>
      <div class="flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:p-6">
        <img v-if="profile.imageUrl" :src="profile.imageUrl" :alt="profile.name" class="h-20 w-20 shrink-0 rounded-2xl object-cover ring-4 ring-red-50" />
        <div v-else class="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl bg-red-700 text-2xl font-black text-white">{{ initials }}</div>
        <div class="min-w-0 flex-1">
          <p class="text-xs font-bold uppercase tracking-wider text-red-700">{{ profile.office ?? 'Aspirant' }}</p>
          <h2 class="mt-0.5 text-xl font-black text-gray-900 sm:text-2xl">{{ profile.name }}</h2>
          <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500">
            <span v-if="profile.constituency" class="inline-flex items-center gap-1"><MapPin class="h-3.5 w-3.5" />{{ profile.constituency }}</span>
            <span v-if="updated">Updated {{ updated }}</span>
          </p>
          <p v-if="profile.vision" class="mt-2 line-clamp-2 text-sm text-gray-600">{{ profile.vision }}</p>
        </div>
        <Button :loading="downloading" @click="downloadFile(route('dashboard.export'))"><Download class="h-4 w-4" />Report</Button>
      </div>
    </section>

    <div v-if="notice" class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
      <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />{{ notice }}
    </div>

    <!-- His own campaign machinery -->
    <section class="space-y-3" aria-labelledby="asp-team">
      <h3 id="asp-team" :class="heading">My campaign</h3>
      <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
        <div :class="card">
          <h4 class="flex items-center gap-2 text-sm font-bold text-gray-900"><Users2 class="h-4 w-4 text-red-700" />Campaign teams</h4>
          <dl class="mt-4 grid grid-cols-3 gap-3 text-center">
            <div><dt class="text-[11px] text-gray-500">People</dt><dd class="text-xl font-black tabular-nums">{{ team.people.toLocaleString() }}</dd></div>
            <div><dt class="text-[11px] text-gray-500">Active</dt><dd class="text-xl font-black tabular-nums">{{ team.active.toLocaleString() }}</dd></div>
            <div><dt class="text-[11px] text-gray-500">New (30d)</dt><dd class="text-xl font-black tabular-nums text-red-700">+{{ team.joinedLast30.toLocaleString() }}</dd></div>
          </dl>
          <ul class="mt-4 divide-y divide-gray-50 text-sm">
            <li v-for="t in team.teams" :key="t.id" class="flex items-center justify-between gap-3 py-2">
              <Link :href="route('campaign-teams.show', t.id)" class="min-w-0 truncate font-medium text-gray-900 hover:text-red-700">{{ t.name }}</Link>
              <span class="shrink-0 text-xs text-gray-500">{{ t.members }} members<span v-if="t.lead"> · {{ t.lead }}</span></span>
            </li>
            <li v-if="!team.teams.length" class="py-4 text-center text-gray-400">No campaign team yet.</li>
          </ul>
        </div>

        <div :class="card">
          <h4 class="text-sm font-bold text-gray-900">Election-day readiness<span v-if="profile.office" class="font-normal text-gray-500"> · {{ profile.office }}</span></h4>
          <ul v-if="tasks" class="mt-4 space-y-3">
            <li v-for="r in taskRows" :key="r.label">
              <div class="flex justify-between text-sm"><span class="text-gray-600">{{ r.label }}</span><span class="tabular-nums"><b>{{ r.value.toLocaleString() }}</b><span class="text-xs text-gray-400"> / {{ tasks.total.toLocaleString() }}</span></span></div>
              <div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${pct(r.value, tasks.total)}%` }" /></div>
            </li>
          </ul>
          <p v-else class="py-6 text-center text-sm text-gray-400">Not available until your constituency is on the map.</p>
        </div>

        <div :class="card">
          <h4 class="text-sm font-bold text-gray-900">Sign-ups</h4>
          <div v-if="hasMomentum" class="mt-2 h-52"><VChart :option="momentumOption" autoresize class="h-full w-full" /></div>
          <p v-else class="py-10 text-center text-sm text-gray-400">No new sign-ups in the last 12 weeks.</p>
        </div>
      </div>
    </section>

    <SituationRoom v-if="situation" :situation="situation" compact :office-label="profile.office" />
  </div>
</template>
