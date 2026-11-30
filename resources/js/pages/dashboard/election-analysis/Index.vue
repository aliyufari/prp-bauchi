<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { BarChart3, FileImage, FileSpreadsheet, FileText, Printer, Trophy } from 'lucide-vue-next'
import { computed, ref } from 'vue'

interface ElectionOption { id: string; name: string; type: string; type_label: string; date: string | null; is_active: boolean }
interface OfficeOption { value: string; label: string }
interface PartyTotal { party: string; votes: number; share: number }
interface LgaTotal { lga: string; polling_units: number; results: number; counted_results: number; coverage: number; valid_votes: number; leading_party: string | null; leading_votes: number }
interface ResultRow {
  id: string; pu: string | null; code: string | null; ward: string | null; lga: string | null
  status: string | null; party_votes: Record<string, number>; valid_votes: number
  accredited_voters: number; rejected_votes: number
}

const props = defineProps<{
  elections: ElectionOption[]
  electionTypes: OfficeOption[]
  offices: OfficeOption[]
  allOffices: OfficeOption[]
  officeGroups: Record<string, string[]>
  parties: { value: string; label: string }[]
  selectedElectionId: string | null
  selectedOffice: string
  includePending: boolean
  summary: {
    submitted: number; verified: number; pending: number; disputed: number; counted: number
    polling_units: number; coverage: number; complete: boolean; valid_votes: number
    accredited_voters: number; rejected_votes: number
  }
  partyTotals: PartyTotal[]
  winner: { label: string; parties: string[]; votes: number; is_final: boolean; status_label: string } | null
  lgaBreakdown: LgaTotal[]
  rows: ResultRow[]
}>()

const electionId = ref(props.selectedElectionId ?? '')
const office = ref(props.selectedOffice)
const includePending = ref(props.includePending)
const selectedElection = computed(() => props.elections.find((item) => item.id === electionId.value) ?? null)
const availableOffices = computed(() => {
  const allowed = selectedElection.value ? props.officeGroups[selectedElection.value.type] ?? [] : props.allOffices.map((item) => item.value)
  return props.allOffices.filter((item) => allowed.includes(item.value))
})
const reportTitle = computed(() => `${selectedElection.value?.name ?? 'Election'} · ${props.offices.find((item) => item.value === office.value)?.label ?? office.value}`)

function applyFilters() {
  router.get(route('election-analysis.index'), {
    election_id: electionId.value || undefined,
    office: office.value || undefined,
    include_pending: includePending.value ? 1 : undefined,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

function changeElection() {
  if (!availableOffices.value.some((item) => item.value === office.value)) {
    office.value = availableOffices.value[0]?.value ?? ''
  }
  applyFilters()
}

const electionForm = useForm({ name: '', type: 'federal', date: '', description: '' })
function createElection() {
  electionForm.post(route('election-analysis.elections.store'), {
    preserveScroll: true,
    onSuccess: () => electionForm.reset(),
  })
}
function toggleElection(item: ElectionOption) {
  router.patch(route('election-analysis.elections.toggle', item.id), { is_active: !item.is_active }, { preserveScroll: true })
}

function printReport() {
  window.print()
}

function downloadImage() {
  const canvas = document.createElement('canvas')
  const width = 1600
  const rowHeight = 76
  const height = 700 + props.partyTotals.length * rowHeight + Math.max(1, props.lgaBreakdown.length) * 54
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d')
  if (!context) return

  context.fillStyle = '#ffffff'
  context.fillRect(0, 0, width, height)
  context.fillStyle = '#111827'
  context.font = 'bold 48px Arial'
  context.fillText('Election Result Analysis', 80, 90)
  context.font = '28px Arial'
  context.fillStyle = '#4b5563'
  context.fillText(reportTitle.value, 80, 145)
  context.font = '22px Arial'
  context.fillText(`Generated: ${new Date().toLocaleString()}`, 80, 190)

  const cards = [
    ['Polling units', `${props.summary.submitted} / ${props.summary.polling_units}`],
    ['Verified', props.summary.verified.toLocaleString()],
    ['Valid votes', props.summary.valid_votes.toLocaleString()],
    ['Coverage', `${props.summary.coverage}%`],
  ]
  const cardWidth = 345
  cards.forEach(([label, value], index) => {
    const x = 80 + index * (cardWidth + 35)
    context.fillStyle = '#f3f4f6'
    context.fillRect(x, 225, cardWidth, 115)
    context.fillStyle = '#6b7280'
    context.font = '20px Arial'
    context.fillText(label, x + 22, 265)
    context.fillStyle = '#111827'
    context.font = 'bold 34px Arial'
    context.fillText(value, x + 22, 315)
  })

  context.fillStyle = '#111827'
  context.font = 'bold 30px Arial'
  context.fillText(props.winner ? `${props.winner.status_label}: ${props.winner.label}` : 'No leading party yet', 80, 405)
  context.font = 'bold 26px Arial'
  context.fillText('Party performance', 80, 475)

  const maxVotes = Math.max(1, ...props.partyTotals.map((item) => item.votes))
  props.partyTotals.forEach((item, index) => {
    const y = 525 + index * rowHeight
    context.fillStyle = '#111827'
    context.font = 'bold 22px Arial'
    context.fillText(item.party, 80, y + 28)
    context.fillStyle = '#e5e7eb'
    context.fillRect(260, y, 1000, 30)
    context.fillStyle = '#b91c1c'
    context.fillRect(260, y, (item.votes / maxVotes) * 1000, 30)
    context.fillStyle = '#374151'
    context.font = '20px Arial'
    context.fillText(`${item.votes.toLocaleString()} (${item.share}%)`, 1290, y + 25)
  })

  const lgaStart = 555 + props.partyTotals.length * rowHeight
  context.fillStyle = '#111827'
  context.font = 'bold 26px Arial'
  context.fillText('LGA breakdown', 80, lgaStart)
  props.lgaBreakdown.forEach((item, index) => {
    context.fillStyle = '#374151'
    context.font = '20px Arial'
    context.fillText(`${item.lga} · ${item.results}/${item.polling_units} results (${item.coverage}%) · ${item.valid_votes.toLocaleString()} valid votes · Leader: ${item.leading_party ?? '—'}`, 80, lgaStart + 48 + index * 45)
  })

  canvas.toBlob((blob) => {
    if (!blob) return
    const url = URL.createObjectURL(blob)
    const anchor = document.createElement('a')
    anchor.href = url
    anchor.download = `election-analysis-${office.value || 'report'}.png`
    anchor.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
  }, 'image/png')
}

const exportParams = computed(() => ({ election_id: electionId.value, office: office.value, include_pending: includePending.value ? 1 : undefined }))
const csvUrl = computed(() => route('election-analysis.export', exportParams.value))
const excelUrl = computed(() => route('election-analysis.export.excel', exportParams.value))
const format = (value: number) => value.toLocaleString()
</script>

<template>
  <Head title="Election Analysis" />
  <AppLayout>
    <div class="space-y-6">
      <div class="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-xl font-black text-neutral-900">Election Result Analysis</h1>
          <p class="mt-1 text-sm text-neutral-500">Track verified party performance, result coverage and the current leader.</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-neutral-300 bg-white px-3 text-sm font-bold text-neutral-700 hover:bg-neutral-50" :disabled="!selectedElection || !office" @click="printReport"><Printer class="h-4 w-4" /> Download PDF / Print</button>
          <button type="button" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-neutral-300 bg-white px-3 text-sm font-bold text-neutral-700 hover:bg-neutral-50" :disabled="!selectedElection || !office" @click="downloadImage"><FileImage class="h-4 w-4" /> Export image</button>
          <a v-if="selectedElection && office" :href="csvUrl" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-neutral-300 bg-white px-3 text-sm font-bold text-neutral-700 hover:bg-neutral-50"><FileText class="h-4 w-4" /> Export CSV</a>
          <a v-if="selectedElection && office" :href="excelUrl" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-green-700 px-3 text-sm font-bold text-white hover:bg-green-800"><FileSpreadsheet class="h-4 w-4" /> Export Excel + Charts</a>
        </div>
      </div>

      <section class="no-print rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-3">
          <label class="block text-sm font-semibold text-neutral-700">Election
            <select v-model="electionId" class="mt-1.5 min-h-11 w-full rounded-lg border border-neutral-300 bg-white px-3" @change="changeElection">
              <option value="">Select election</option>
              <option v-for="item in elections" :key="item.id" :value="item.id">{{ item.name }} · {{ item.type_label }}{{ item.date ? ` · ${item.date}` : '' }}</option>
            </select>
          </label>
          <label class="block text-sm font-semibold text-neutral-700">Office
            <select v-model="office" class="mt-1.5 min-h-11 w-full rounded-lg border border-neutral-300 bg-white px-3" :disabled="offices.length === 0" @change="applyFilters">
              <option v-for="item in availableOffices" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
          </label>
          <label class="flex min-h-11 items-center gap-2 self-end rounded-lg border border-neutral-200 px-3 text-sm font-semibold text-neutral-700">
            <input v-model="includePending" type="checkbox" class="h-4 w-4 accent-red-600" @change="applyFilters" /> Include pending results in analysis
          </label>
        </div>
        <p class="mt-2 text-xs text-neutral-500">By default, only verified results are counted. Disputed results are never included.</p>
      </section>

      <details class="no-print rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm" :open="!elections.length">
        <summary class="cursor-pointer font-black text-neutral-900">{{ elections.length ? 'Create another election' : 'Create an election' }}</summary>
        <p class="mt-1 text-sm text-neutral-500">Create a federal, state or local-government election group. Each group only accepts its corresponding offices.</p>
        <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="createElection">
          <label class="text-sm font-semibold">Election name
            <input v-model="electionForm.name" required maxlength="160" class="mt-1.5 min-h-11 w-full rounded-lg border border-neutral-300 px-3" placeholder="e.g. 2027 Governorship Election" />
            <span v-if="electionForm.errors.name" class="mt-1 block text-xs text-red-600">{{ electionForm.errors.name }}</span>
          </label>
          <label class="text-sm font-semibold">Election category
            <select v-model="electionForm.type" required class="mt-1.5 min-h-11 w-full rounded-lg border border-neutral-300 bg-white px-3">
              <option v-for="item in electionTypes" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
            <span v-if="electionForm.errors.type" class="mt-1 block text-xs text-red-600">{{ electionForm.errors.type }}</span>
          </label>
          <label class="text-sm font-semibold">Election date (if announced)
            <input v-model="electionForm.date" type="date" class="mt-1.5 min-h-11 w-full rounded-lg border border-neutral-300 px-3" />
            <span v-if="electionForm.errors.date" class="mt-1 block text-xs text-red-600">{{ electionForm.errors.date }}</span>
          </label>
          <label class="text-sm font-semibold sm:col-span-2">Description (optional)
            <textarea v-model="electionForm.description" rows="2" class="mt-1.5 w-full rounded-lg border border-neutral-300 px-3 py-2" placeholder="Election details" />
          </label>
          <button type="submit" :disabled="electionForm.processing" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-red-600 px-4 text-sm font-bold text-white disabled:opacity-50 sm:col-span-2">{{ electionForm.processing ? 'Creating…' : 'Create election' }}</button>
        </form>
      </details>

      <template v-if="selectedElection && office">
        <div id="analysis-report" class="print-report space-y-6 rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm sm:p-6">
          <div class="flex flex-col gap-2 border-b border-neutral-100 pb-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
              <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-red-700"><BarChart3 class="h-4 w-4" /> Official result analysis</div>
              <p class="text-[11px] font-black tracking-[0.2em] text-neutral-500">BAUCHI STATE · ELECTION MONITORING</p>
              <h2 class="mt-1 text-xl font-black text-neutral-900">{{ reportTitle }}</h2>
              <p class="mt-1 text-xs text-neutral-500">{{ selectedElection.type_label }} · Election date: {{ selectedElection.date ?? 'Not specified' }} · Generated {{ new Date().toLocaleDateString() }}</p>
            </div>
            <span class="w-fit rounded-full px-3 py-1 text-xs font-bold" :class="summary.complete ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-800'">{{ summary.complete ? 'All polling units verified' : 'Provisional analysis' }}</span>
          </div>

          <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <div class="rounded-xl bg-neutral-50 p-4"><p class="text-xs font-semibold text-neutral-500">Results submitted</p><p class="mt-1 text-2xl font-black tabular-nums">{{ format(summary.submitted) }} <span class="text-sm font-semibold text-neutral-400">/ {{ format(summary.polling_units) }}</span></p></div>
            <div class="rounded-xl bg-neutral-50 p-4"><p class="text-xs font-semibold text-neutral-500">Verified results</p><p class="mt-1 text-2xl font-black tabular-nums">{{ format(summary.verified) }}</p><p class="text-xs text-neutral-500">{{ summary.pending }} pending · {{ summary.disputed }} disputed</p></div>
            <div class="rounded-xl bg-neutral-50 p-4"><p class="text-xs font-semibold text-neutral-500">Valid votes counted</p><p class="mt-1 text-2xl font-black tabular-nums">{{ format(summary.valid_votes) }}</p></div>
            <div class="rounded-xl bg-neutral-50 p-4"><p class="text-xs font-semibold text-neutral-500">Result coverage</p><p class="mt-1 text-2xl font-black tabular-nums">{{ summary.coverage }}%</p><div class="mt-2 h-2 overflow-hidden rounded-full bg-neutral-200"><div class="h-full rounded-full bg-red-600" :style="{ width: `${summary.coverage}%` }" /></div></div>
          </div>
          <p class="text-xs text-neutral-500">Accredited voters: {{ format(summary.accredited_voters) }} · Rejected votes: {{ format(summary.rejected_votes) }} · Results included in totals: {{ summary.counted }}</p>

          <div v-if="winner" class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white text-amber-700"><Trophy class="h-5 w-5" /></div>
            <div class="min-w-0"><p class="text-xs font-bold uppercase tracking-wider text-amber-800">{{ winner.status_label }}</p><p class="text-lg font-black text-neutral-900">{{ winner.label }}</p><p class="text-sm text-neutral-600">{{ format(winner.votes) }} votes{{ winner.is_final ? ' · Final result' : ' · Based on results received so far' }}</p></div>
          </div>
          <div v-else class="rounded-xl bg-neutral-50 p-4 text-sm text-neutral-600">No party votes have been recorded for this election and office yet.</div>

          <section>
            <div class="mb-3 flex items-center justify-between"><h3 class="font-black text-neutral-900">Party performance</h3><span class="text-xs text-neutral-500">Share of counted valid votes</span></div>
            <div v-if="partyTotals.length" class="space-y-3">
              <div v-for="item in partyTotals" :key="item.party" class="grid grid-cols-[55px_1fr_auto] items-center gap-3 text-sm">
                <span class="font-black text-neutral-800">{{ item.party }}</span>
                <div class="h-3 overflow-hidden rounded-full bg-neutral-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${item.share}%`, minWidth: item.votes > 0 ? '2px' : '0' }" /></div>
                <span class="w-28 text-right font-bold tabular-nums text-neutral-800">{{ format(item.votes) }} <span class="font-normal text-neutral-500">({{ item.share }}%)</span></span>
              </div>
            </div>
          </section>

          <section v-if="lgaBreakdown.length">
            <h3 class="mb-3 font-black text-neutral-900">LGA performance</h3>
            <div class="overflow-x-auto"><table class="w-full min-w-[520px] text-left text-sm"><thead><tr class="border-b border-neutral-200 text-xs uppercase text-neutral-500"><th class="py-2 pr-3">LGA</th><th class="py-2 pr-3">Submitted / PUs</th><th class="py-2 pr-3">Progress</th><th class="py-2 pr-3">Verified counted</th><th class="py-2 pr-3">Valid votes</th><th class="py-2">Leading party</th></tr></thead><tbody><tr v-for="item in lgaBreakdown" :key="item.lga" class="border-b border-neutral-100"><td class="py-2.5 pr-3 font-semibold">{{ item.lga }}</td><td class="py-2.5 pr-3 tabular-nums">{{ item.results }} / {{ item.polling_units }}</td><td class="py-2.5 pr-3">{{ item.coverage }}%</td><td class="py-2.5 pr-3 tabular-nums">{{ item.counted_results }}</td><td class="py-2.5 pr-3 tabular-nums">{{ format(item.valid_votes) }}</td><td class="py-2.5 font-bold">{{ item.leading_party ?? '—' }} <span class="font-normal text-neutral-500">{{ item.leading_votes ? `(${format(item.leading_votes)})` : '' }}</span></td></tr></tbody></table></div>
          </section>

          <section>
            <h3 class="mb-3 font-black text-neutral-900">Polling-unit submissions</h3>
            <div v-if="rows.length" class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm"><thead><tr class="border-b border-neutral-200 text-xs uppercase text-neutral-500"><th class="py-2 pr-3">Polling unit</th><th class="py-2 pr-3">Ward / LGA</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Valid votes</th><th class="py-2">Accredited</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id" class="border-b border-neutral-100"><td class="py-2.5 pr-3"><p class="font-semibold">{{ row.pu ?? '—' }}</p><p class="text-xs text-neutral-500">{{ row.code ?? '' }}</p></td><td class="py-2.5 pr-3">{{ row.ward ?? '—' }}<p class="text-xs text-neutral-500">{{ row.lga ?? '' }}</p></td><td class="py-2.5 pr-3"><span class="rounded-full px-2 py-1 text-xs font-bold" :class="row.status === 'verified' ? 'bg-green-50 text-green-700' : row.status === 'disputed' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-800'">{{ row.status ?? 'Unknown' }}</span></td><td class="py-2.5 pr-3 tabular-nums">{{ format(row.valid_votes) }}</td><td class="py-2.5 tabular-nums">{{ format(row.accredited_voters) }}</td></tr></tbody></table></div>
            <p v-else class="rounded-lg bg-neutral-50 p-4 text-sm text-neutral-500">No polling-unit results have been submitted for this selection.</p>
          </section>
          <p class="border-t border-neutral-100 pt-3 text-xs text-neutral-500">Analysis is based on {{ includePending ? 'verified and pending' : 'verified' }} submissions only. Disputed results are excluded. A leading party is not declared the winner until every polling unit has a verified result.</p>
        </div>
      </template>

      <section v-if="elections.length" class="no-print rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h2 class="mb-3 font-black text-neutral-900">Election administration</h2>
        <div class="divide-y divide-neutral-100">
          <div v-for="item in elections" :key="item.id" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
            <div><p class="font-semibold text-neutral-900">{{ item.name }}</p><p class="text-xs text-neutral-500">{{ item.date ?? 'No date' }} · {{ item.is_active ? 'Accepting submissions' : 'Closed' }}</p></div>
            <button type="button" class="min-h-9 rounded-lg border border-neutral-300 px-3 text-xs font-bold hover:bg-neutral-50" @click="toggleElection(item)">{{ item.is_active ? 'Close submissions' : 'Activate election' }}</button>
          </div>
        </div>
      </section>
    </div>
  </AppLayout>
</template>

<style>
@media print {
  body, #app, #app .h-dvh, #app [scroll-region], #app main { height: auto !important; min-height: 0 !important; overflow: visible !important; background: #fff !important; }
  body * { visibility: hidden !important; }
  #analysis-report, #analysis-report * { visibility: visible !important; }
  .no-print { display: none !important; }
  #analysis-report { position: absolute !important; inset: 0 auto auto 0 !important; width: 100% !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; overflow: visible !important; color: #111827 !important; }
  #analysis-report * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
  #analysis-report section { break-inside: avoid; }
  #analysis-report table { width: 100% !important; border-collapse: collapse !important; font-size: 9pt !important; }
  #analysis-report thead { display: table-header-group; }
  #analysis-report tr { break-inside: avoid; }
  #analysis-report h2, #analysis-report h3 { break-after: avoid; }
  @page { size: A4 portrait; margin: 13mm 12mm; }
}
</style>
