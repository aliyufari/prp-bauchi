<script setup lang="ts">
import { downloadFile } from '@/lib/download'
/**
 * Mobilization desk: every supporter recorded in the user's area, to verify by call-back or visit,
 * reject (duplicate / fake) or, on election day, mark as voted.
 */
import StatCard from '@/components/dashboard/StatCard.vue'
import ActionDropdown, { type RowAction } from '@/components/tables/ActionDropdown.vue'
import BulkActions from '@/components/tables/BulkActions.vue'
import Button from '@/components/ui/Button.vue'
import DataTable, { type Column } from '@/components/tables/DataTable.vue'
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import { useDataTable } from '@/composables/table/useDataTable'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import type { DataTableResponse } from '@/types/table'
import { Head, router } from '@inertiajs/vue3'
import { Target } from 'lucide-vue-next'
import { computed, watch } from 'vue'

interface RecordRow {
  id: string; kind: 'individual' | 'group'; name: string | null; phone: string | null; headcount: number
  gender: string | null; age_group: string | null; has_pvc: boolean | null; status: string; note: string | null
  pu: string | null; ward: string | null; lga: string | null; activity: string | null; mobilizer: string | null
  verifier: string | null; verified_at: string | null; created_at: string; can_review: boolean
}
type Option = { value: string; label: string }

const props = withDefaults(defineProps<{
  records: DataTableResponse<RecordRow>
  summary: { pledged: number; verified: number; voted: number; pending: number; rejected: number; withPvc: number; records: number; registered: number; target: number; pus: number } | null
  filterOptions: { statuses: Option[]; wards: { id: string; name: string }[]; mobilizers: Option[]; activities: Option[] }
  filters: Record<string, string>
  can: { verify: boolean; export: boolean }
}>(), { filters: () => ({}) })

const toast = useToast()
const table = useDataTable()
table.search.value = props.filters?.search ?? ''
table.filters.value = {
  status: props.filters?.status ?? '', ward: props.filters?.ward ?? '',
  mobilizer: props.filters?.mobilizer ?? '', activity: props.filters?.activity ?? '',
}

const columns: Column[] = [
  { key: 'supporter', label: 'Supporter', slot: 'supporter', minWidth: '12rem' },
  { key: 'where', label: 'Polling unit', slot: 'where', minWidth: '12rem' },
  { key: 'by', label: 'Mobilizer / activity', slot: 'by', hideOnTablet: true },
  { key: 'status', label: 'Status', slot: 'status' },
  { key: 'actions', label: '', slot: 'actions', class: 'text-right', ariaLabel: 'Review' },
]
const filterDefs = computed<FilterDef[]>(() => [
  { key: 'status', label: 'Status', options: props.filterOptions.statuses },
  { key: 'ward', label: 'Wards', options: props.filterOptions.wards.map((w) => ({ value: w.id, label: w.name })) },
  { key: 'mobilizer', label: 'Mobilizer', options: props.filterOptions.mobilizers },
  { key: 'activity', label: 'Activity', options: props.filterOptions.activities },
])

function params() {
  return { search: table.search.value || undefined, ...table.filters.value }
}
function query() {
  router.get(route('mobilization.index'), { ...params(), page: table.page.value, per_page: table.perPage.value }, { preserveState: true, preserveScroll: true, replace: true })
}
let debounce: ReturnType<typeof setTimeout>
watch(table.search, () => { clearTimeout(debounce); table.page.value = 1; debounce = setTimeout(query, 350) })
watch(table.filters, () => { table.page.value = 1; query() }, { deep: true })
watch([table.page, table.perPage], query)

function review(row: RecordRow, status: string) {
  router.patch(route('mobilization.review', row.id), { status }, { preserveScroll: true, onSuccess: () => toast.success('Record updated.') })
}
function rowActions(row: RecordRow): RowAction[] {
  if (!row.can_review) return []
  return [
    ...(row.status !== 'verified' && row.status !== 'voted' ? [{ key: 'verified', label: 'Verify', icon: 'check' } as RowAction] : []),
    ...(row.status === 'verified' ? [{ key: 'voted', label: 'Mark voted', icon: 'vote' } as RowAction] : []),
    ...(row.status !== 'pledged' ? [{ key: 'pledged', label: 'Back to waiting', icon: 'undo' } as RowAction] : []),
    ...(row.status !== 'rejected' ? [{ key: 'rejected', label: 'Reject', icon: 'reject', danger: true } as RowAction] : []),
  ]
}
const bulkActions = [
  { key: 'verified', label: 'Verify' },
  { key: 'voted', label: 'Mark voted' },
  { key: 'rejected', label: 'Reject', danger: true },
]
function bulk(status: string) {
  router.post(route('mobilization.bulk-review'), { ids: table.selected.value, status }, {
    preserveScroll: true, onSuccess: () => { table.clearSelection(); toast.success('Records updated.') },
  })
}
function exportFile() {
  downloadFile(route('mobilization.export', params()))
}

const STATUS: Record<string, string> = {
  pledged: 'bg-amber-50 text-amber-800 ring-amber-200', verified: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  rejected: 'bg-red-50 text-red-700 ring-red-200', voted: 'bg-neutral-900 text-white ring-neutral-900',
}
const pct = (a: number, b: number) => (b > 0 ? Math.round((a / b) * 1000) / 10 : 0)
const when = (iso: string) => new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
</script>

<template>
  <Head title="Mobilization desk" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-6">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Mobilization desk</h2>
        <Button variant="neutral" :href="route('mobilization.targets')"><Target class="h-4 w-4" />Targets</Button>
      </div>

      <div v-if="summary" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-5">
        <StatCard label="Pledged" :value="summary.pledged" icon="Handshake" :progress="pct(summary.pledged, summary.target)" :subtitle="`${pct(summary.pledged, summary.target)}% of target`" icon-bg="bg-red-100" icon-color="text-red-700" />
        <StatCard label="Verified" :value="summary.verified" icon="BadgeCheck" :progress="pct(summary.verified, summary.pledged)" :subtitle="`${pct(summary.verified, summary.pledged)}% of pledged`" icon-bg="bg-neutral-50" icon-color="text-red-900" />
        <StatCard label="Waiting" :value="summary.pending" icon="Clock" icon-bg="bg-amber-100" icon-color="text-amber-700" />
        <StatCard label="With PVC" :value="summary.withPvc" icon="CreditCard" :subtitle="`${pct(summary.withPvc, summary.pledged)}% of pledged`" icon-bg="bg-gray-100" icon-color="text-gray-700" />
        <StatCard label="Rejected" :value="summary.rejected" icon="UserX" icon-bg="bg-neutral-100" icon-color="text-gray-700" />
      </div>

      <DataTableToolbar v-model="table.search.value" placeholder="Search by name or phone…" :show-export="can.export" show-refresh @refresh="query" @export="exportFile">
        <template #filters><DataTableFilters v-model="table.filters.value" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <BulkActions v-if="can.verify" :selected="table.selected.value" :actions="bulkActions" @clear="table.clearSelection" @action="bulk" />

      <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
        <DataTable :columns="columns" :rows="records.data" :selected="table.selected.value" :selectable="can.verify"
          empty-title="No supporters yet"
          @toggle-selection="table.toggleSelection" @toggle-all="table.togglePage(records.data.filter((r) => r.can_review).map((r) => r.id))">
          <template #supporter="{ row }">
            <p class="text-sm font-semibold text-gray-900">{{ row.name ?? '—' }}<span v-if="row.kind === 'group'" class="ml-1.5 rounded bg-gray-100 px-1.5 text-[11px] font-bold text-gray-600">group of {{ row.headcount }}</span></p>
            <p class="text-xs text-gray-500">{{ row.phone ?? 'No phone' }}<span v-if="row.has_pvc !== null"> · PVC {{ row.has_pvc ? 'yes' : 'no' }}</span><span v-if="row.age_group"> · {{ row.age_group }}</span></p>
          </template>
          <template #where="{ row }">
            <p class="text-sm text-gray-700">{{ row.pu ?? '—' }}</p>
            <p class="text-xs text-gray-400">{{ row.ward }}<span v-if="row.lga"> · {{ row.lga }}</span></p>
          </template>
          <template #by="{ row }">
            <p class="text-sm text-gray-700">{{ row.mobilizer ?? '—' }}</p>
            <p class="text-xs text-gray-400">{{ row.activity ?? 'No activity' }} · {{ when(row.created_at) }}</p>
          </template>
          <template #status="{ row }">
            <span :class="['inline-flex rounded-full px-2 py-0.5 text-xs font-semibold capitalize ring-1', STATUS[row.status] ?? STATUS.pledged]">{{ row.status }}</span>
            <p v-if="row.verifier" class="mt-0.5 text-[11px] text-gray-400">by {{ row.verifier }}</p>
          </template>
          <template #actions="{ row }">
            <div class="flex justify-end"><ActionDropdown v-if="row.can_review" :actions="rowActions(row)" @action="(key: string) => review(row, key)" /></div>
          </template>
        </DataTable>
      </div>

      <DataTablePagination :current-page="records.meta.current_page" :last-page="records.meta.last_page" :from="records.meta.from" :to="records.meta.to"
        :per-page="records.meta.per_page" :total="records.meta.total"
        @update:current-page="table.page.value = $event" @update:per-page="table.perPage.value = $event" />
    </div>
  </AppLayout>
</template>
