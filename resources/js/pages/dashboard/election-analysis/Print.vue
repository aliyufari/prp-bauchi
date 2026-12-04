<script setup lang="ts">
import CollationTable from '@/components/results/CollationTable.vue'
import PartyChart from '@/components/results/PartyChart.vue'
import Button from '@/components/ui/Button.vue'
import { fmt, partyColors } from '@/lib/parties'
import type { TallyReport } from '@/types/analysis'
import { Head } from '@inertiajs/vue3'
import { ArrowLeft, Printer } from 'lucide-vue-next'
import { computed, onMounted } from 'vue'

/** The analysis as a clean A4 document. Opens the print dialog; choose "Save as PDF" for a PDF. */
const props = defineProps<{ report: TallyReport }>()
const r = computed(() => props.report)
const s = computed(() => props.report.summary)
const colors = computed(() => partyColors(r.value.parties.map((p) => p.party), r.value.meta.our_party))
const generated = new Date(props.report.meta.generated_at).toLocaleString([], { day: 'numeric', month: 'long', year: 'numeric', hour: 'numeric', minute: '2-digit' })
const serious = computed(() => r.value.flags.filter((f) => f.severity === 'critical').slice(0, 30))
const groupTitle = computed(() => ({ lga: 'Collation by LGA', ward: 'Collation by ward', pu: 'Polling units' })[r.value.meta.group ?? 'lga'])

const print = () => window.print()
const back = () => (window.history.length > 1 ? window.history.back() : window.close())
onMounted(() => setTimeout(print, 900))
</script>

<template>
  <Head :title="`${r.meta.election.name} · ${r.meta.office_label}`" />
  <div class="min-h-screen bg-gray-100 py-6 print:bg-white print:py-0">
    <div class="no-print mx-auto mb-4 flex max-w-[210mm] items-center justify-between px-2">
      <Button variant="neutral" @click="back"><ArrowLeft class="h-4 w-4" />Back</Button>
      <Button @click="print"><Printer class="h-4 w-4" />Print / Save as PDF</Button>
    </div>

    <article class="sheet mx-auto max-w-[210mm] bg-white p-[14mm] text-[11px] text-gray-900 shadow-lg print:max-w-none print:p-0 print:shadow-none">
      <header class="flex items-start justify-between border-b-[3px] border-red-800 pb-4">
        <div>
          <p class="text-[10px] font-black tracking-[0.2em] text-red-800 uppercase">Election result analysis · {{ r.meta.trail.map((t) => t.name).join(' › ') }}</p>
          <h1 class="mt-1 text-2xl leading-tight font-black">{{ r.meta.election.name }}</h1>
          <p class="text-sm text-gray-600">{{ r.meta.office_label }}<span v-if="r.meta.election.date"> · {{ r.meta.election.date }}</span></p>
        </div>
        <div class="text-right">
          <span class="rounded-full px-3 py-1 text-[10px] font-black tracking-wider text-white" :class="s.complete ? 'bg-emerald-600' : 'bg-amber-500'">{{ s.complete ? 'FINAL' : 'PROVISIONAL' }}</span>
          <p class="mt-2 text-[10px] text-gray-500">{{ generated }}</p>
        </div>
      </header>

      <section class="mt-5 grid grid-cols-4 gap-2.5">
        <div v-for="k in [
          { l: 'Polling units counted', v: `${fmt(s.counted)} / ${fmt(s.pus_total)}`, n: `${s.reported_pct}% · ${fmt(s.verified)} verified` },
          { l: 'Turnout', v: `${s.turnout}%`, n: `${fmt(s.accredited)} of ${fmt(s.registered_counted)}` },
          { l: 'Valid votes', v: fmt(s.valid), n: `${fmt(s.rejected)} rejected (${s.rejected_pct}%)` },
          { l: 'Still to report', v: fmt(s.outstanding), n: 'registered voters' },
        ]" :key="k.l" class="rounded-lg border border-gray-200 p-3">
          <p class="text-[9px] font-bold tracking-wide text-gray-500 uppercase">{{ k.l }}</p>
          <p class="mt-1 text-lg font-black tabular-nums">{{ k.v }}</p>
          <p class="text-[9px] text-gray-500">{{ k.n }}</p>
        </div>
      </section>

      <section class="avoid mt-5 grid grid-cols-[1fr_1.5fr] gap-5">
        <div v-if="r.leader" class="space-y-3">
          <div class="rounded-lg p-4 text-white" :style="{ background: colors[r.leader.party] }">
            <p class="text-[9px] font-bold tracking-widest uppercase opacity-80">{{ s.complete ? 'Winner' : 'Leading' }}</p>
            <p class="text-3xl font-black">{{ r.leader.tie ? 'TIE' : r.leader.party }}</p>
            <p class="font-semibold">{{ fmt(r.leader.votes) }} votes · {{ r.leader.share }}%</p>
            <p class="mt-2 opacity-90">Ahead of {{ r.leader.runner_up }} by {{ fmt(r.leader.margin) }} ({{ r.leader.margin_pct }}%).</p>
            <p class="opacity-90">{{ r.leader.decided ? 'The lead can no longer be overturned.' : 'The lead can still change.' }}</p>
          </div>
          <div v-if="!r.ours.leading" class="rounded-lg border border-red-200 bg-red-50 p-3">
            <p class="font-bold text-red-800">{{ r.ours.party }}: {{ r.ours.rank ? `position ${r.ours.rank}` : 'no votes yet' }}</p>
            <p v-if="r.ours.rank">{{ fmt(r.ours.votes) }} votes ({{ r.ours.share }}%), {{ fmt(r.ours.gap) }} behind.</p>
          </div>
          <table v-if="r.spread" class="w-full">
            <caption class="pb-1 text-left text-[9px] font-bold tracking-wide text-gray-500 uppercase">25% of votes in {{ r.spread.required }} of {{ r.spread.lgas }} LGAs</caption>
            <tr v-for="p in r.spread.parties" :key="p.party" class="border-b border-gray-100">
              <td class="py-1 font-bold">{{ p.party }}</td>
              <td class="py-1 text-right tabular-nums">{{ p.lgas }} LGAs</td>
              <td class="py-1 text-right font-semibold" :class="p.met ? 'text-emerald-700' : 'text-gray-500'">{{ p.met ? 'Met' : 'Not yet' }}</td>
            </tr>
          </table>
        </div>
        <div>
          <p class="mb-1 text-[9px] font-bold tracking-wide text-gray-500 uppercase">Votes by party</p>
          <div :style="{ height: `${Math.max(150, Math.min(10, r.parties.length) * 26)}px` }">
            <PartyChart v-if="r.parties.length" :parties="r.parties" :ours="r.meta.our_party" renderer="svg" :animate="false" />
          </div>
          <table class="mt-2 w-full tabular-nums">
            <tr class="border-b border-gray-200 text-[9px] text-gray-500 uppercase"><th class="py-1 text-left">#</th><th class="text-left">Party</th><th class="text-right">Votes</th><th class="text-right">Share</th></tr>
            <tr v-for="(p, i) in r.parties" :key="p.party" class="border-b border-gray-100" :class="p.ours && 'bg-red-50 font-bold text-red-800'">
              <td class="py-0.5">{{ i + 1 }}</td><td>{{ p.party }}</td><td class="text-right">{{ fmt(p.votes) }}</td><td class="text-right">{{ p.share }}%</td>
            </tr>
            <tr class="font-bold"><td /><td class="py-1">Total</td><td class="text-right">{{ fmt(s.valid) }}</td><td class="text-right">100%</td></tr>
          </table>
        </div>
      </section>

      <section v-if="r.meta.group && r.rows.length" class="mt-6">
        <h2 class="mb-1 text-[10px] font-black tracking-wide text-red-800 uppercase">{{ groupTitle }}</h2>
        <CollationTable :rows="r.rows" :group="r.meta.group" :ours="r.meta.our_party" :ranked="r.parties.map((p) => p.party)" compact />
      </section>

      <section class="mt-6">
        <h2 class="mb-1 text-[10px] font-black tracking-wide text-red-800 uppercase">Serious checks ({{ fmt(s.flags) }})</h2>
        <p v-if="!serious.length" class="text-emerald-700">No over-voting, over-accreditation or disputed results.</p>
        <table v-else class="w-full text-[10px]">
          <tr class="border-b border-gray-200 text-[9px] text-gray-500 uppercase"><th class="py-1 text-left">Check</th><th class="text-left">Polling unit</th><th class="text-left">Ward</th><th class="text-left">LGA</th></tr>
          <tr v-for="f in serious" :key="`${f.type}-${f.pu_id}`" class="border-b border-gray-100">
            <td class="py-0.5 font-semibold text-red-700">{{ f.label }}</td><td>{{ f.pu }} <span class="text-gray-400">{{ f.code }}</span></td><td>{{ f.ward }}</td><td>{{ f.lga }}</td>
          </tr>
        </table>
        <p v-if="s.flags > serious.length" class="mt-1 text-[9px] text-gray-500">Showing {{ serious.length }} of {{ fmt(s.flags) }}. The full list is in the Excel download.</p>
      </section>

      <footer class="mt-6 border-t border-gray-200 pt-2 text-[9px] text-gray-500">
        {{ r.meta.basis_label }}. Registered voters from the polling-unit register; turnout = accredited ÷ registered in counted units.
        A party is called the winner only when every polling unit has a verified result.
      </footer>
    </article>
  </div>
</template>

<style>
@media print {
  @page { size: A4 portrait; margin: 12mm; }
  .no-print { display: none !important; }
  .sheet * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
  .avoid, .sheet tr { break-inside: avoid; }
  .sheet thead { display: table-header-group; }
}
</style>
