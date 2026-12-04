<script setup lang="ts">
import ReviewDrawer, { type ReviewResult } from '@/components/results/ReviewDrawer.vue'
import DataTable from '@/components/tables/DataTable.vue'
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import Button from '@/components/ui/Button.vue'
import Select from '@/components/ui/form/Select.vue'
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { useDataTable } from '@/composables/table/useDataTable'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import { partyColor } from '@/lib/parties'
import type { LocationOption, OfficeOption, PartyOption, Result, ResultStatistics } from '@/types/result'
import type { DataTableResponse } from '@/types/table'
import { Head, router, useForm } from '@inertiajs/vue3'
import { AlertTriangle, BarChart3, CheckCircle2, ImageOff, Plus } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { columns } from './columns'
import ResultForm from './components/ResultForm.vue'

interface FormOptions {
  offices: OfficeOption[]
  parties: PartyOption[]
  elections: { value: string; label: string; type?: string; type_label?: string }[]
  officeGroups: Record<string, string[]>
  states: LocationOption[]
}

const props = withDefaults(defineProps<{
  results: DataTableResponse<Result>
  statistics: ResultStatistics
  elections: { value: string; label: string }[]
  election: string | null
  filterOptions: { offices: OfficeOption[]; lgas: { value: string; label: string }[] }
  formOptions: FormOptions
  filters: Record<string, string>
  review: ReviewResult | null
  ourParty: string
  canUpload: boolean
  canAnalyse: boolean
}>(), { filters: () => ({}) })

const toast = useToast()
const ours = computed(() => props.ourParty)

/* -------------------------------------------------------------- listing */
const table = useDataTable()
table.search.value = props.filters?.search ?? ''
table.filters.value = { office: props.filters?.office ?? '', lga: props.filters?.lga ?? '' }
const status = ref(props.filters?.status ?? '')
const election = ref(props.election)

const filterDefs = computed<FilterDef[]>(() => [
  ...(props.filterOptions.offices.length > 1 ? [{ key: 'office', label: 'Office', options: props.filterOptions.offices }] : []),
  ...(props.filterOptions.lgas.length ? [{ key: 'lga', label: 'LGA', options: props.filterOptions.lgas }] : []),
])
const tabs = computed(() => [
  { value: '', label: 'All', n: props.statistics.total },
  { value: 'pending', label: 'To review', n: props.statistics.pending },
  { value: 'flagged', label: 'Problems', n: props.statistics.flagged },
  { value: 'verified', label: 'Verified', n: props.statistics.verified },
  { value: 'disputed', label: 'Disputed', n: props.statistics.disputed },
])

function query(extra: Record<string, unknown> = {}) {
  router.get(route('results.index'), {
    election: election.value || undefined,
    search: table.search.value || undefined,
    status: status.value || undefined,
    ...Object.fromEntries(Object.entries(table.filters.value).filter(([, v]) => v)),
    sort_by: table.sortBy.value || undefined,
    sort_direction: table.sortBy.value ? table.sortDirection.value : undefined,
    page: table.page.value > 1 ? table.page.value : undefined,
    per_page: table.perPage.value !== 15 ? table.perPage.value : undefined,
    ...extra,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

let debounce: ReturnType<typeof setTimeout>
watch(table.search, () => { clearTimeout(debounce); table.page.value = 1; debounce = setTimeout(query, 350) })
watch(table.filters, () => { table.page.value = 1; query() }, { deep: true })
watch([status, election], () => { table.page.value = 1; query() })
watch([table.sortBy, table.sortDirection, table.page, table.perPage], () => query())

/* --------------------------------------------------------------- review */
const reviewing = computed(() => props.review)
const openReview = (row: Result) => router.get(route('results.index'), { ...route().params, review: row.id }, { preserveState: true, preserveScroll: true, only: ['review'], replace: true })
function closeReview() {
  const { review: _drop, ...rest } = route().params as Record<string, string>
  router.get(route('results.index'), rest, { preserveState: true, preserveScroll: true, replace: true })
}

const CHECK: Record<string, { label: string; serious: boolean }> = {
  over_voting: { label: 'Over-voting', serious: true },
  over_accreditation: { label: 'Over-accreditation', serious: true },
  high_turnout: { label: 'High turnout', serious: false },
  no_votes: { label: 'No votes', serious: false },
}

/* ------------------------------------------------------------ enter/edit */
const modalOpen = ref(false)
const editing = ref<Result | null>(null)

function emptyForm() {
  return {
    state_id: null as string | null, zone_id: null as string | null, lga_id: null as string | null, ward_id: null as string | null, pu_id: null as string | null,
    election_id: (props.formOptions.elections[0]?.value ?? null) as string | null, office: '' as string | null,
    registered_voters: 0, accredited_voters: 0, rejected_votes: 0,
    party_votes: Object.fromEntries(props.formOptions.parties.map((p) => [p.value, 0])) as Record<string, number>,
    result_sheet_url: '' as string | null, remarks: '' as string | null,
  }
}
const form = useForm(emptyForm())

function openUpload() {
  editing.value = null
  form.clearErrors()
  form.defaults(emptyForm())
  form.reset()
  modalOpen.value = true
}
function openEdit(row: Result) {
  editing.value = row
  form.clearErrors()
  const values = {
    ...emptyForm(), pu_id: row.pu_id, election_id: row.election_id, office: row.office,
    registered_voters: row.registered_voters, accredited_voters: row.accredited_voters, rejected_votes: row.rejected_votes,
    party_votes: Object.fromEntries(props.formOptions.parties.map((p) => [p.value, row.party_votes[p.value] ?? 0])),
    result_sheet_url: row.result_sheet_url, remarks: row.remarks,
  }
  form.defaults(values)
  form.reset()
  modalOpen.value = true
}
const closeModal = () => { modalOpen.value = false; editing.value = null; form.clearErrors() }
function submit() {
  const options = { preserveScroll: true, onSuccess: () => { closeModal(); toast.success('Result saved.') } }
  if (editing.value) form.patch(route('results.update', editing.value.id), options)
  else form.post(route('results.store'), options)
}

/* --------------------------------------------------------------- delete */
const deleting = ref<Result | null>(null)
function confirmDelete() {
  const row = deleting.value
  deleting.value = null
  if (row) router.delete(route('results.destroy', row.id), { preserveScroll: true, onSuccess: () => { toast.success('Result deleted.'); closeReview() } })
}
</script>

<template>
  <Head title="Results" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-5">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Results</h2>
        <div class="flex gap-2">
          <Button v-if="canAnalyse" variant="neutral" :href="route('election-analysis.index', election ? { election_id: election } : {})"><BarChart3 class="h-4 w-4" />Analysis</Button>
          <Button v-if="canUpload" @click="openUpload"><Plus class="h-4 w-4" />Enter result</Button>
        </div>
      </div>

      <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-3 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div class="w-full lg:max-w-md">
          <Select v-model="election" :options="elections" placeholder="Election" />
        </div>
        <div class="flex gap-1 overflow-x-auto">
          <button
            v-for="t in tabs" :key="t.value" type="button"
            class="flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition"
            :class="status === t.value ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'"
            @click="status = t.value"
          >
            {{ t.label }}
            <span class="rounded-full px-1.5 text-[11px] font-bold tabular-nums" :class="status === t.value ? 'bg-white/20' : t.value === 'flagged' && t.n ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-500'">{{ t.n.toLocaleString() }}</span>
          </button>
        </div>
      </div>

      <DataTableToolbar v-model="table.search.value" placeholder="Search polling unit name or code…" show-refresh @refresh="query">
        <template v-if="filterDefs.length" #filters><DataTableFilters v-model="table.filters.value" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
        <div class="min-w-[880px] sm:min-w-0">
          <DataTable
            :columns="columns" :rows="results.data" :selectable="false" clickable
            :sort-by="table.sortBy.value" :sort-direction="table.sortDirection.value" @sort="table.toggleSort"
            empty-title="No results here" empty-description="Results sent by party agents show up here for review."
            @row-click="openReview"
          >
            <template #pu="{ row }">
              <button type="button" class="text-left" @click.stop="openReview(row)">
                <p class="text-sm font-semibold text-gray-900 hover:text-red-700">{{ row.pu ?? '—' }}</p>
                <p class="text-xs text-gray-400">{{ row.pu_code }}</p>
              </button>
            </template>
            <template #location="{ row }">
              <p class="text-sm text-gray-700">{{ row.ward ?? '—' }}</p>
              <p class="text-xs text-gray-400">{{ row.lga ?? '' }}</p>
            </template>
            <template #turnout="{ row }">
              <p class="text-sm tabular-nums text-gray-700">{{ row.turnout }}%</p>
              <p class="text-xs tabular-nums text-gray-400">{{ row.accredited_voters.toLocaleString() }} / {{ row.registered_voters.toLocaleString() }}</p>
            </template>
            <template #votes="{ row }"><span class="text-sm font-semibold tabular-nums text-gray-900">{{ row.total_valid_votes.toLocaleString() }}</span></template>
            <template #leading="{ row }">
              <span v-if="row.leading_party" class="inline-flex items-center gap-1.5 text-sm font-bold" :class="row.leading_party === ours ? 'text-red-800' : 'text-gray-900'">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ background: partyColor(row.leading_party, ours) }" />{{ row.leading_party }}
                <span class="font-normal text-gray-400">{{ row.leading_votes.toLocaleString() }}</span>
              </span>
              <span v-else class="text-gray-400">—</span>
            </template>
            <template #checks="{ row }">
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="c in row.checks.filter((c: string) => CHECK[c])" :key="c"
                  class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold"
                  :class="CHECK[c].serious ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700'"
                ><AlertTriangle class="h-3 w-3" />{{ CHECK[c].label }}</span>
                <span v-if="row.checks.includes('no_evidence')" class="inline-flex items-center text-gray-400" title="No result-sheet photo"><ImageOff class="h-3.5 w-3.5" /></span>
                <CheckCircle2 v-if="!row.checks.length" class="h-4 w-4 text-emerald-500" />
              </div>
            </template>
            <template #status="{ row }">
              <span
                class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold whitespace-nowrap"
                :class="{ 'bg-emerald-50 text-emerald-700': row.status === 'verified', 'bg-amber-50 text-amber-700': row.status === 'pending', 'bg-red-50 text-red-700': row.status === 'disputed' }"
              >{{ row.status === 'pending' ? 'To review' : row.status_label }}</span>
            </template>
            <template #actions="{ row }">
              <Button size="sm" :variant="row.status === 'pending' && row.can_verify ? 'primary' : 'neutral'" @click.stop="openReview(row)">{{ row.status === 'pending' && row.can_verify ? 'Review' : 'Open' }}</Button>
            </template>
          </DataTable>
        </div>
      </div>

      <DataTablePagination
        :current-page="results.meta.current_page" :last-page="results.meta.last_page" :from="results.meta.from" :to="results.meta.to"
        :per-page="results.meta.per_page" :total="results.meta.total"
        @update:current-page="table.page.value = $event" @update:per-page="table.perPage.value = $event"
      />
    </div>

    <ReviewDrawer :result="reviewing" @close="closeReview" @edit="openEdit" @delete="(r) => (deleting = r)" />

    <SlideOver :open="modalOpen" :title="editing ? 'Edit result' : 'Enter result'" description="One result per polling unit, election and office." size="lg" @close="closeModal">
      <ResultForm
        :form="form" :submit-label="editing ? 'Save changes' : 'Save result'"
        :offices="formOptions.offices" :elections="formOptions.elections" :office-groups="formOptions.officeGroups"
        :parties="formOptions.parties" :states="formOptions.states"
        @submit="submit" @cancel="closeModal"
      />
    </SlideOver>
    <ConfirmDialog
      :open="deleting !== null" title="Delete result" :description="`Delete the result for ${deleting?.pu ?? ''}? This cannot be undone.`"
      confirm-text="Delete" @confirm="confirmDelete" @cancel="deleting = null" @close="deleting = null"
    />
  </AppLayout>
</template>
