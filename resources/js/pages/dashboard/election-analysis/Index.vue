<script setup lang="ts">
import StatCard from '@/components/dashboard/StatCard.vue'
import ChecksPanel from '@/components/results/ChecksPanel.vue'
import CollationTable from '@/components/results/CollationTable.vue'
import ElectionsPanel from '@/components/results/ElectionsPanel.vue'
import LeaderPanel from '@/components/results/LeaderPanel.vue'
import PartyChart from '@/components/results/PartyChart.vue'
import ProgressChart from '@/components/results/ProgressChart.vue'
import ShareCard from '@/components/results/ShareCard.vue'
import Button from '@/components/ui/Button.vue'
import Select from '@/components/ui/form/Select.vue'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import { LEVEL_LABEL } from '@/lib/parties'
import type { AreaRef, TallyFlag, TallyReport, TallyRow } from '@/types/analysis'
import { Head, router } from '@inertiajs/vue3'
import { CalendarCog, ChevronDown, ChevronRight, Download, FileImage, FileSpreadsheet, FileText, Printer } from 'lucide-vue-next'
import { computed, nextTick, ref } from 'vue'

interface Election { id: string; name: string; type: string | null; type_label: string | null; date: string | null; is_active: boolean; results: number }

const props = defineProps<{
  elections: Election[]
  electionTypes: { value: string; label: string }[]
  offices: { value: string; label: string }[]
  selection: { election_id: string | null; office: string | null; basis: 'received' | 'verified'; area: AreaRef }
  zones: { id: string; name: string }[]
  report: TallyReport | null
}>()

const toast = useToast()
const r = computed(() => props.report)
const s = computed(() => props.report?.summary)

/* ------------------------------------------------------------ navigation */
type Params = { election_id?: string | null; office?: string | null; basis?: string; area_level?: string; area_id?: string }
function params(over: Params = {}) {
  const area = props.selection.area
  const p: Params = {
    election_id: props.selection.election_id, office: props.selection.office, basis: props.selection.basis,
    ...(area.level !== 'state' ? { area_level: area.level, area_id: area.id } : {}),
    ...over,
  }
  if (p.area_level === 'state') { delete p.area_level; delete p.area_id }
  if (p.basis === 'received') delete p.basis
  return p
}
function go(over: Params) {
  router.get(route('election-analysis.index'), params(over), { preserveScroll: true, preserveState: false })
}
const goArea = (a: { level: string; id: string }) => go({ area_level: a.level, area_id: a.id })

function openRow(row: TallyRow) {
  const group = r.value?.meta.group
  if (group === 'pu') {
    if (row.result_id) router.get(route('results.index'), { review: row.result_id })
    else toast.info(`${row.name} has not sent a result yet.`)
    return
  }
  if (group) goArea({ level: group, id: row.id })
}
const openFlag = (f: TallyFlag) => router.get(route('results.index'), { review: f.result_id })

const groupTitle = computed(() => ({ lga: 'By LGA', ward: 'By ward', pu: 'By polling unit' })[r.value?.meta.group ?? 'lga'])

/* --------------------------------------------------------------- exports */
const menu = ref(false)
const exporting = ref(false)
const shareCard = ref<InstanceType<typeof ShareCard> | null>(null)
const showCard = ref(false)
const fileBase = computed(() => `${r.value?.meta.election.name ?? 'results'} ${r.value?.meta.office_label ?? ''} ${r.value?.meta.area.name ?? ''}`.trim().replace(/[^\w]+/g, '-').toLowerCase())

const preparing = ref<string | null>(null)

/**
 * Excel and CSV are fetched in the background so the button can say "Preparing…" and a
 * failure shows a message instead of a page that never finishes loading.
 */
async function download(kind: 'excel' | 'csv' | 'print') {
  menu.value = false
  const url = route(kind === 'excel' ? 'election-analysis.export.excel' : kind === 'csv' ? 'election-analysis.export' : 'election-analysis.print', params())
  if (kind === 'print') {
    window.open(url, '_blank', 'noopener')
    return
  }
  preparing.value = kind === 'excel' ? 'Preparing Excel…' : 'Preparing CSV…'
  try {
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/octet-stream' } })
    if (!res.ok) throw new Error(res.status === 403 ? 'You are not allowed to download this.' : `The server answered ${res.status}.`)
    const name = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(res.headers.get('content-disposition') ?? '')?.[1] ?? `${fileBase.value}.${kind === 'excel' ? 'xlsx' : 'csv'}`
    const blob = await res.blob()
    const href = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = href
    a.download = decodeURIComponent(name)
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(href), 2000)
  } catch (e) {
    toast.error(`Download failed. ${(e as Error).message}`)
  } finally {
    preparing.value = null
  }
}

async function downloadImage() {
  menu.value = false
  exporting.value = true
  showCard.value = true
  try {
    await nextTick()
    await new Promise((res) => setTimeout(res, 150))
    const { toPng } = await import('html-to-image')
    const el = shareCard.value?.$el as HTMLElement
    const png = await toPng(el, { pixelRatio: 2, backgroundColor: '#ffffff', cacheBust: true })
    const a = document.createElement('a')
    a.href = png
    a.download = `${fileBase.value}.png`
    a.click()
  } catch {
    toast.error('The image could not be made. Try Print / PDF instead.')
  } finally {
    showCard.value = false
    exporting.value = false
  }
}

const electionsOpen = ref(!props.elections.length)
const MENU_ITEM = 'flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm font-semibold text-gray-700 transition hover:bg-gray-50'
</script>

<template>
  <Head title="Result analysis" />
  <AppLayout>
    <div class="space-y-5">
      <!-- Title + actions -->
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
          <h2 class="text-lg font-black text-gray-900 sm:text-xl">Result analysis</h2>
          <p v-if="r" class="truncate text-sm text-gray-500">{{ r.meta.election.name }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <Button variant="neutral" @click="electionsOpen = true"><CalendarCog class="h-4 w-4" />Elections</Button>
          <div v-if="r" class="relative" v-click-outside="() => (menu = false)">
            <Button :loading="exporting || !!preparing" @click="menu = !menu"><Download class="h-4 w-4" />{{ preparing ?? 'Download' }}<ChevronDown v-if="!preparing" class="h-4 w-4" /></Button>
            <div v-if="menu" class="absolute right-0 z-30 mt-2 w-56 overflow-hidden rounded-xl border border-gray-100 bg-white py-1 shadow-lg">
              <button type="button" :class="MENU_ITEM" @click="download('print')"><Printer class="h-4 w-4 text-gray-400" />Print / PDF report</button>
              <button type="button" :class="MENU_ITEM" @click="downloadImage"><FileImage class="h-4 w-4 text-gray-400" />Image (PNG)</button>
              <button type="button" :class="MENU_ITEM" @click="download('excel')"><FileSpreadsheet class="h-4 w-4 text-emerald-600" />Excel with charts</button>
              <button type="button" :class="MENU_ITEM" @click="download('csv')"><FileText class="h-4 w-4 text-gray-400" />CSV (raw data)</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Selection -->
      <section v-if="elections.length" class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
        <div class="grid items-end gap-3 md:grid-cols-[2fr_1.3fr_auto]">
          <Select
            label="Election"
            :model-value="selection.election_id"
            :options="elections.map((e) => ({ value: e.id, label: `${e.name}${e.is_active ? '' : ' (closed)'}` }))"
            @update:model-value="(v) => go({ election_id: String(v), office: null })"
          />
          <Select label="Office" :model-value="selection.office" :options="offices" @update:model-value="(v) => go({ office: String(v) })" />
          <div>
            <p class="mb-1.5 text-sm font-medium text-gray-600">Count</p>
            <div class="inline-flex h-10 rounded-lg border border-gray-200 bg-gray-50 p-1">
              <button
                v-for="b in [{ v: 'received', l: 'All received' }, { v: 'verified', l: 'Verified only' }]" :key="b.v" type="button"
                class="rounded-md px-3 text-sm font-semibold transition"
                :class="selection.basis === b.v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800'"
                @click="go({ basis: b.v })"
              >{{ b.l }}</button>
            </div>
          </div>
        </div>

        <!-- Where we are: state > LGA > ward -->
        <div v-if="r" class="mt-4 flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-3 text-sm">
          <template v-for="(a, i) in r.meta.trail" :key="a.id">
            <ChevronRight v-if="i" class="h-4 w-4 text-gray-300" />
            <button
              type="button" class="rounded-md px-2 py-1 font-bold transition"
              :class="i === r.meta.trail.length - 1 ? 'bg-red-50 text-red-800' : 'text-gray-600 hover:bg-gray-100'"
              @click="goArea(a)"
            ><span class="mr-1 font-medium text-gray-400">{{ LEVEL_LABEL[a.level] }}</span>{{ a.name }}</button>
          </template>
          <template v-if="r.meta.area.level === 'state' && zones.length">
            <span class="mx-2 hidden h-5 w-px bg-gray-200 sm:block" />
            <span class="text-xs text-gray-400">Senatorial district:</span>
            <button
              v-for="z in zones" :key="z.id" type="button"
              class="rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-600 hover:border-red-300 hover:text-red-700"
              @click="goArea({ level: 'zone', id: z.id })"
            >{{ z.name }}</button>
          </template>
        </div>
      </section>

      <template v-if="r && s">
        <!-- Status -->
        <div class="flex flex-col gap-2 rounded-2xl border p-4 sm:flex-row sm:items-center sm:gap-5" :class="s.complete ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50/70'">
          <span class="w-fit rounded-full px-3 py-1 text-xs font-black tracking-wider" :class="s.complete ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white'">{{ s.complete ? 'FINAL' : 'PROVISIONAL' }}</span>
          <div class="min-w-0 flex-1">
            <div class="flex items-baseline justify-between gap-3 text-sm">
              <p class="font-semibold text-gray-800">{{ s.counted.toLocaleString() }} of {{ s.pus_total.toLocaleString() }} polling units counted · {{ s.reported_pct }}%</p>
              <p class="hidden text-xs text-gray-500 sm:block">{{ s.verified.toLocaleString() }} verified · {{ s.pending.toLocaleString() }} pending · {{ s.disputed.toLocaleString() }} disputed</p>
            </div>
            <div class="mt-2 flex h-2 overflow-hidden rounded-full bg-white">
              <div class="bg-emerald-600" :style="{ width: `${(s.verified / Math.max(1, s.pus_total)) * 100}%` }" title="Verified" />
              <div class="bg-amber-400" :style="{ width: `${(s.pending / Math.max(1, s.pus_total)) * 100}%` }" title="Pending" />
              <div class="bg-red-500" :style="{ width: `${(s.disputed / Math.max(1, s.pus_total)) * 100}%` }" title="Disputed" />
            </div>
          </div>
        </div>

        <!-- Headline -->
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
          <StatCard :value="s.registered_total" label="Registered voters" icon="Users" icon-bg="bg-neutral-50" icon-color="text-sky-700" />
          <StatCard :value="s.accredited" label="Accredited" icon="UserCheck" icon-bg="bg-gray-100" icon-color="text-violet-700" :subtitle="`in ${s.counted.toLocaleString()} counted units`" />
          <StatCard :value="s.turnout" suffix="%" label="Turnout" icon="Activity" icon-bg="bg-neutral-100" icon-color="text-blue-700" :progress="s.turnout" />
          <StatCard :value="s.valid" label="Valid votes" icon="Vote" icon-bg="bg-red-100" icon-color="text-red-700" :subtitle="`${s.rejected.toLocaleString()} rejected (${s.rejected_pct}%)`" />
          <StatCard :value="s.flags" label="Serious checks" icon="AlertTriangle" icon-bg="bg-amber-100" icon-color="text-amber-700" :subtitle="`${s.warnings.toLocaleString()} smaller warnings`" />
        </div>

        <!-- Leader + parties -->
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
          <LeaderPanel :report="r" />
          <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
              <h3 class="text-sm font-bold text-gray-900">Votes by party</h3>
              <span class="text-xs text-gray-500">{{ r.meta.office_label }} · {{ r.meta.basis === 'verified' ? 'verified only' : 'all received' }}</span>
            </div>
            <div v-if="r.parties.length" class="mt-3" :style="{ height: `${Math.max(220, Math.min(10, r.parties.length) * 38)}px` }">
              <PartyChart :parties="r.parties" :ours="r.meta.our_party" />
            </div>
            <p v-else class="py-16 text-center text-sm text-gray-400">No votes counted yet.</p>
          </div>
        </div>

        <!-- Collation -->
        <section v-if="r.meta.group" class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-bold text-gray-900">{{ groupTitle }} <span class="font-normal text-gray-400">· {{ r.rows.length }}</span></h3>
            <p class="text-xs text-gray-500">{{ r.meta.group === 'pu' ? 'Click a polling unit to review its result' : 'Click a row to go one level down' }}</p>
          </div>
          <CollationTable :rows="r.rows" :group="r.meta.group" :ours="r.meta.our_party" :ranked="r.parties.map((p) => p.party)" @open="openRow" />
        </section>

        <!-- Progress + checks -->
        <div class="grid gap-4 lg:grid-cols-2">
          <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-bold text-gray-900">Results coming in</h3>
            <div class="mt-3 h-64"><ProgressChart :timeline="r.timeline" :total="s.pus_total" /></div>
          </div>
          <ChecksPanel :flags="r.flags" :counts="r.flag_counts" @open="openFlag" />
        </div>

        <p class="text-xs text-gray-500">
          {{ r.meta.basis_label }}. Registered voters come from the polling-unit register. Turnout = accredited ÷ registered in counted units.
          A party is shown as the winner only when every polling unit has a verified result.
        </p>
      </template>

      <div v-else-if="elections.length" class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
        Pick an election and an office to see the analysis.
      </div>
      <div v-else class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center">
        <p class="font-bold text-gray-900">No election yet</p>
        <p class="mt-1 text-sm text-gray-500">Create one so agents can send results.</p>
        <Button class="mt-4" @click="electionsOpen = true">Create election</Button>
      </div>
    </div>

    <ElectionsPanel :open="electionsOpen" :elections="elections" :types="electionTypes" @close="electionsOpen = false" />

    <!-- Off-screen card used for the PNG download -->
    <div v-if="showCard && r" class="pointer-events-none fixed top-0 -left-[3000px]" aria-hidden="true">
      <ShareCard ref="shareCard" :report="r" />
    </div>
  </AppLayout>
</template>
