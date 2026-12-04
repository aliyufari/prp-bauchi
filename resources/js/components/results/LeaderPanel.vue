<script setup lang="ts">
import { fmt, partyColors } from '@/lib/parties'
import type { TallyReport } from '@/types/analysis'
import { CheckCircle2, Clock, Trophy } from 'lucide-vue-next'
import { computed } from 'vue'

/** Who is ahead, by how much, whether it can still change, and the 25% spread rule. */
const props = defineProps<{ report: TallyReport }>()
const lead = computed(() => props.report.leader)
const ours = computed(() => props.report.ours)
const s = computed(() => props.report.summary)
const colors = computed(() => partyColors(props.report.parties.map((p) => p.party), ours.value.party))
const word = computed(() => (s.value.complete ? 'Winner' : 'Leading'))
</script>

<template>
  <div class="flex h-full flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
    <template v-if="lead">
      <div class="flex items-start gap-3">
        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-white" :style="{ background: colors[lead.party] }">
          <Trophy class="h-6 w-6" />
        </div>
        <div class="min-w-0">
          <p class="text-[11px] font-bold tracking-wider text-gray-500 uppercase">{{ lead.tie ? 'Tie at the top' : word }}</p>
          <p class="text-2xl leading-tight font-black text-gray-900">{{ lead.tie ? `${lead.party} = ${lead.runner_up}` : lead.party }}</p>
          <p class="text-sm text-gray-600">{{ fmt(lead.votes) }} votes · {{ lead.share }}%</p>
        </div>
      </div>

      <dl class="grid grid-cols-2 gap-3 text-sm">
        <div class="rounded-xl bg-gray-50 p-3">
          <dt class="text-[11px] font-semibold text-gray-500">Lead over {{ lead.runner_up ?? 'runner-up' }}</dt>
          <dd class="mt-0.5 text-lg font-black tabular-nums text-gray-900">{{ fmt(lead.margin) }}</dd>
          <dd class="text-[11px] text-gray-500">{{ lead.margin_pct }}% of valid votes</dd>
        </div>
        <div class="rounded-xl bg-gray-50 p-3">
          <dt class="text-[11px] font-semibold text-gray-500">Voters still to report</dt>
          <dd class="mt-0.5 text-lg font-black tabular-nums text-gray-900">{{ fmt(s.outstanding) }}</dd>
          <dd class="text-[11px] text-gray-500">registered, units not yet counted</dd>
        </div>
      </dl>

      <p class="flex items-start gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold" :class="lead.decided ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'">
        <component :is="lead.decided ? CheckCircle2 : Clock" class="mt-0.5 h-4 w-4 shrink-0" />
        {{ lead.decided
          ? 'The lead is larger than all the voters still to report: it can no longer be overturned.'
          : 'The lead can still change: more voters are still to report than the lead.' }}
      </p>

      <div v-if="!ours.leading" class="rounded-xl border border-red-100 bg-red-50/60 p-3 text-sm">
        <p class="font-bold text-red-800">{{ ours.party }}: {{ ours.rank ? `position ${ours.rank}` : 'no votes yet' }}</p>
        <p v-if="ours.rank" class="text-red-900/80">{{ fmt(ours.votes) }} votes ({{ ours.share }}%) · {{ fmt(ours.gap) }} behind {{ lead.party }}</p>
      </div>

      <div v-if="report.spread" class="mt-auto">
        <p class="mb-2 text-[11px] font-bold tracking-wider text-gray-500 uppercase">25% in {{ report.spread.required }} of {{ report.spread.lgas }} LGAs</p>
        <div class="space-y-2">
          <div v-for="p in report.spread.parties" :key="p.party" class="grid grid-cols-[48px_1fr_auto] items-center gap-2 text-xs">
            <span class="font-bold" :class="p.ours ? 'text-red-800' : 'text-gray-800'">{{ p.party }}</span>
            <div class="relative h-2 rounded-full bg-gray-100">
              <div class="h-full rounded-full" :style="{ width: `${(p.lgas / report.spread.lgas) * 100}%`, background: colors[p.party] ?? '#9ca3af' }" />
              <div class="absolute -top-1 h-4 w-0.5 bg-gray-900" :style="{ left: `${(report.spread.required / report.spread.lgas) * 100}%` }" title="Required" />
            </div>
            <span class="w-16 text-right font-semibold tabular-nums" :class="p.met ? 'text-emerald-700' : 'text-gray-500'">{{ p.lgas }} {{ p.met ? '✓' : '' }}</span>
          </div>
        </div>
      </div>
    </template>
    <p v-else class="m-auto py-10 text-center text-sm text-gray-500">No votes counted yet for this selection.</p>
  </div>
</template>
