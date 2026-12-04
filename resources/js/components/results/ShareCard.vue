<script setup lang="ts">
import { fmt, partyColors } from '@/lib/parties'
import type { TallyReport } from '@/types/analysis'
import { computed } from 'vue'

/**
 * A fixed-size, self-contained summary (1200px wide) turned into the PNG download.
 * Plain HTML bars, no canvas, so the picture is sharp at any zoom.
 */
const props = defineProps<{ report: TallyReport }>()
const r = computed(() => props.report)
const s = computed(() => props.report.summary)
const colors = computed(() => partyColors(r.value.parties.map((p) => p.party), r.value.meta.our_party))
const parties = computed(() => r.value.parties.slice(0, 8))
const maxVotes = computed(() => Math.max(1, ...parties.value.map((p) => p.votes)))
const rows = computed(() => [...r.value.rows].sort((a, b) => b.valid - a.valid).slice(0, 12))
const when = new Date().toLocaleString([], { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' })
</script>

<template>
  <div class="w-[1200px] bg-white p-12 font-sans text-gray-900">
    <div class="flex items-start justify-between border-b-4 border-red-800 pb-6">
      <div>
        <p class="text-sm font-black tracking-[0.25em] text-red-800 uppercase">Election result · {{ r.meta.area.name }}</p>
        <h1 class="mt-2 text-4xl font-black">{{ r.meta.election.name }}</h1>
        <p class="mt-1 text-xl text-gray-500">{{ r.meta.office_label }}</p>
      </div>
      <div class="text-right">
        <span class="rounded-full px-4 py-1.5 text-sm font-black tracking-wider text-white" :class="s.complete ? 'bg-emerald-600' : 'bg-amber-500'">{{ s.complete ? 'FINAL' : 'PROVISIONAL' }}</span>
        <p class="mt-3 text-sm text-gray-500">{{ when }}</p>
      </div>
    </div>

    <div class="mt-8 grid grid-cols-4 gap-4">
      <div v-for="k in [
        { l: 'Polling units counted', v: `${fmt(s.counted)} / ${fmt(s.pus_total)}`, n: `${s.reported_pct}%` },
        { l: 'Turnout', v: `${s.turnout}%`, n: `${fmt(s.accredited)} accredited` },
        { l: 'Valid votes', v: fmt(s.valid), n: `${fmt(s.rejected)} rejected` },
        { l: 'Still to report', v: fmt(s.outstanding), n: 'registered voters' },
      ]" :key="k.l" class="rounded-2xl bg-gray-50 p-5">
        <p class="text-sm font-semibold text-gray-500">{{ k.l }}</p>
        <p class="mt-1 text-3xl font-black tabular-nums">{{ k.v }}</p>
        <p class="text-sm text-gray-500">{{ k.n }}</p>
      </div>
    </div>

    <div class="mt-8 grid grid-cols-[1fr_1.4fr] gap-8">
      <div v-if="r.leader" class="rounded-2xl p-6 text-white" :style="{ background: colors[r.leader.party] }">
        <p class="text-sm font-bold tracking-widest uppercase opacity-80">{{ s.complete ? 'Winner' : 'Leading' }}</p>
        <p class="mt-1 text-6xl font-black">{{ r.leader.tie ? 'TIE' : r.leader.party }}</p>
        <p class="mt-2 text-2xl font-bold">{{ fmt(r.leader.votes) }} votes · {{ r.leader.share }}%</p>
        <p class="mt-4 text-lg opacity-90">Ahead of {{ r.leader.runner_up }} by {{ fmt(r.leader.margin) }}</p>
        <p class="mt-1 text-base opacity-80">{{ r.leader.decided ? 'The lead can no longer be overturned.' : 'The lead can still change.' }}</p>
        <p v-if="r.spread" class="mt-4 text-base opacity-90">
          25% in {{ r.spread.parties.find((p) => p.party === r.leader?.party)?.lgas ?? 0 }} of {{ r.spread.lgas }} LGAs (needs {{ r.spread.required }})
        </p>
      </div>
      <div>
        <p class="mb-3 text-sm font-black tracking-widest text-gray-500 uppercase">Votes by party</p>
        <div class="space-y-3">
          <div v-for="p in parties" :key="p.party" class="grid grid-cols-[70px_1fr_190px] items-center gap-3">
            <span class="text-lg font-black" :class="p.ours ? 'text-red-800' : ''">{{ p.party }}</span>
            <div class="h-7 rounded-md bg-gray-100"><div class="h-full rounded-md" :style="{ width: `${(p.votes / maxVotes) * 100}%`, background: colors[p.party] }" /></div>
            <span class="text-right text-lg font-bold tabular-nums">{{ fmt(p.votes) }} <span class="font-normal text-gray-500">{{ p.share }}%</span></span>
          </div>
        </div>
      </div>
    </div>

    <div v-if="r.meta.group && rows.length" class="mt-10">
      <p class="mb-3 text-sm font-black tracking-widest text-gray-500 uppercase">{{ { lga: 'By LGA', ward: 'By ward', pu: 'By polling unit' }[r.meta.group] }} (largest first)</p>
      <table class="w-full text-base">
        <thead><tr class="border-b-2 border-gray-200 text-left text-sm text-gray-500">
          <th class="py-2">{{ { lga: 'LGA', ward: 'Ward', pu: 'Polling unit' }[r.meta.group] }}</th><th class="py-2 text-right">Counted</th><th class="py-2 text-right">Valid votes</th><th class="py-2 pl-6">Leading</th><th class="py-2 text-right">{{ r.meta.our_party }}</th>
        </tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id" class="border-b border-gray-100">
            <td class="py-2 font-semibold">{{ row.name }}</td>
            <td class="py-2 text-right tabular-nums text-gray-600">{{ row.counted }}/{{ row.pus }}</td>
            <td class="py-2 text-right font-semibold tabular-nums">{{ fmt(row.valid) }}</td>
            <td class="py-2 pl-6 font-bold"><span class="mr-2 inline-block h-3 w-3 rounded-sm align-middle" :style="{ background: colors[row.leader ?? ''] ?? '#d1d5db' }" />{{ row.tie ? 'Tie' : row.leader ?? '—' }} <span class="font-normal text-gray-500">{{ row.leader_share }}%</span></td>
            <td class="py-2 text-right tabular-nums" :class="row.leader === r.meta.our_party ? 'font-bold text-red-800' : ''">{{ row.ours_share }}%</td>
          </tr>
        </tbody>
      </table>
    </div>

    <p class="mt-8 border-t border-gray-200 pt-4 text-sm text-gray-500">
      {{ r.meta.basis_label }} · {{ fmt(s.verified) }} verified, {{ fmt(s.pending) }} pending, {{ fmt(s.disputed) }} disputed · {{ r.meta.our_party }} Situation Room
    </p>
  </div>
</template>
