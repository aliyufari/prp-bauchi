<script setup lang="ts">
import { downloadFile } from '@/lib/download'
import StatCard from '@/components/dashboard/StatCard.vue'
import ActionDropdown from '@/components/tables/ActionDropdown.vue'
import BulkActions from '@/components/tables/BulkActions.vue'
import DataTable, { type Column } from '@/components/tables/DataTable.vue'
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import StatusBadge from '@/components/tables/StatusBadge.vue'
import UserAvatarCell from '@/components/tables/UserAvatarCell.vue'
import Button from '@/components/ui/Button.vue'
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { useDataTable } from '@/composables/table/useDataTable'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import { rowActions } from '@/lib/rowActions'
import type { DataTableResponse } from '@/types/table'
import { Head, router, useForm } from '@inertiajs/vue3'
import { UserPlus } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import MobilizerForm from './components/MobilizerForm.vue'

interface Mobilizer {
  id: string; first_name: string; middle_name: string | null; last_name: string; email: string; avatar_url: string | null
  status: 'active' | 'inactive'; phone: string | null; gender: string | null; occupation: string | null
  target: number; notes: string | null; supervisor: string | null
  pledged: number; verified: number; records: number; progress: number | null; last_record_at: string | null
  state_id: string | null; zone_id: string | null; lga_id: string | null; ward_id: string | null; pu_id: string | null
  lga: string | null; ward: string | null; pu: string | null
  can: { view: boolean; update: boolean; delete: boolean }
}

const props = withDefaults(defineProps<{
  mobilizers: DataTableResponse<Mobilizer>
  statistics: { total: number; active: number; quota: number; pledged: number }
  filterOptions: { wards: { id: string; name: string }[]; statuses: { value: string; label: string }[] }
  filters: Record<string, string>
}>(), { filters: () => ({}) })

const { can } = usePermissions()
const toast = useToast()
const table = useDataTable()
table.search.value = props.filters?.search ?? ''
table.filters.value = { ward: props.filters?.ward ?? '', status: props.filters?.status ?? '' }

const columns: Column[] = [
  { key: 'mobilizer', label: 'Mobilizer', sortable: true, sortKey: 'first_name', slot: 'mobilizer' },
  { key: 'area', label: 'Area', slot: 'area' },
  { key: 'progress', label: 'Pledged / quota', sortable: true, sortKey: 'pledged_headcount', slot: 'progress', minWidth: '12rem' },
  { key: 'last', label: 'Last record', sortable: true, sortKey: 'last_record_at', slot: 'last', hideOnTablet: true },
  { key: 'status', label: 'Status', sortable: true, sortKey: 'is_active', slot: 'status' },
  { key: 'actions', label: '', slot: 'actions', class: 'text-right' },
]
const filterDefs = computed<FilterDef[]>(() => [
  { key: 'ward', label: 'Wards', options: props.filterOptions.wards.map((w) => ({ value: w.id, label: w.name })) },
  { key: 'status', label: 'Status', options: props.filterOptions.statuses },
])

function params() {
  return { search: table.search.value || undefined, ...table.filters.value, sort_by: table.sortBy.value, sort_direction: table.sortDirection.value }
}
function query() {
  router.get(route('mobilizers.index'), { ...params(), page: table.page.value, per_page: table.perPage.value }, { preserveState: true, preserveScroll: true, replace: true })
}
function exportFile() {
  downloadFile(route('mobilizers.export', params()))
}
let debounce: ReturnType<typeof setTimeout>
watch(table.search, () => { clearTimeout(debounce); table.page.value = 1; debounce = setTimeout(query, 350) })
watch(table.filters, () => { table.page.value = 1; query() }, { deep: true })
watch([table.sortBy, table.sortDirection, table.page, table.perPage], query)

/* Create / edit */
const mode = ref<'create' | 'edit' | null>(null)
const editing = ref<Mobilizer | null>(null)
const blank = () => ({
  first_name: '', avatar: null as File | null, middle_name: '' as string | null, last_name: '', email: '', password: '',
  phone: '' as string | null, gender: null as string | null, occupation: '' as string | null,
  target: 0 as number | string | null, notes: '' as string | null,
  state_id: null as string | number | null, zone_id: null as string | number | null, lga_id: null as string | number | null,
  ward_id: null as string | number | null, pu_id: null as string | number | null,
})
const form = useForm(blank())

function openCreate() { editing.value = null; form.clearErrors(); form.defaults(blank()); form.reset(); mode.value = 'create' }
function openEdit(row: Mobilizer) {
  editing.value = row
  form.clearErrors()
  const v = {
    first_name: row.first_name, avatar: null, middle_name: row.middle_name, last_name: row.last_name, email: row.email, password: '',
    phone: row.phone, gender: row.gender, occupation: row.occupation, target: row.target, notes: row.notes,
    state_id: row.state_id, zone_id: row.zone_id, lga_id: row.lga_id, ward_id: row.ward_id, pu_id: row.pu_id,
  }
  form.defaults(v); form.reset(); Object.assign(form, v); mode.value = 'edit'
}
function close() { mode.value = null; editing.value = null; form.clearErrors() }
function submit() {
  const opts = { forceFormData: true, preserveScroll: true, onSuccess: () => { close(); toast.success('Changes saved.'); router.reload() } }
  if (mode.value === 'create') form.post(route('mobilizers.store'), opts)
  else if (editing.value) form.transform((d) => ({ ...d, _method: 'patch' })).post(route('mobilizers.update', editing.value.id), opts)
}
// The dashboard's "Add mobilizer" button lands here with ?create=1.
onMounted(() => { if (new URLSearchParams(window.location.search).get('create') && can('mobilizers.create')) openCreate() })

/* Row and bulk actions */
const dialog = ref<{ title: string; message: string; confirm: string; variant: 'danger' | 'primary'; run: () => void } | null>(null)
function onRow(key: string, row: Mobilizer) {
  const name = `${row.first_name} ${row.last_name}`
  if (key === 'view') return router.visit(route('mobilizers.show', row.id))
  if (key === 'edit') return openEdit(row)
  if (key === 'records') return router.visit(route('mobilization.index', { mobilizer: row.id }))
  if (key === 'suspend') {
    const next = row.status !== 'active'
    dialog.value = {
      title: `${next ? 'Reactivate' : 'Suspend'} account`, message: `${next ? 'Reactivate' : 'Suspend'} ${name}? A suspended mobilizer is signed out at once.`,
      confirm: next ? 'Reactivate' : 'Suspend', variant: next ? 'primary' : 'danger',
      run: () => router.patch(route('managed-users.status', { module: 'mobilizers', user: row.id }), { is_active: next }, { preserveScroll: true, onSuccess: () => toast.success(next ? 'Account reactivated.' : 'Account suspended.') }),
    }
    return
  }
  if (key === 'delete') {
    dialog.value = {
      title: 'Delete mobilizer', message: `Delete ${name}? The supporters he recorded stay on file.`, confirm: 'Delete', variant: 'danger',
      run: () => router.delete(route('mobilizers.destroy', row.id), { preserveScroll: true, onSuccess: () => toast.success('Mobilizer deleted.') }),
    }
  }
}
function onBulk(key: string) {
  if (key !== 'delete') return
  dialog.value = {
    title: 'Delete mobilizers', message: `Delete ${table.selected.value.length} mobilizers?`, confirm: 'Delete', variant: 'danger',
    run: () => router.post(route('mobilizers.bulk-destroy'), { ids: table.selected.value }, { preserveScroll: true, onSuccess: () => { table.clearSelection(); toast.success('Deleted.') } }),
  }
}
function confirm() { const d = dialog.value; dialog.value = null; d?.run() }
const since = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : 'Never')
</script>

<template>
  <Head title="Mobilizers" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Mobilizers</h2>
        <Button v-if="can('mobilizers.create')" class="w-full sm:w-auto" @click="openCreate"><UserPlus class="h-4 w-4" />Add mobilizer</Button>
      </div>

      <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <StatCard :value="statistics.total" label="Mobilizers" icon="Users" icon-bg="bg-red-100" icon-color="text-red-700" />
        <StatCard :value="statistics.active" label="Active accounts" icon="UserCheck" icon-bg="bg-neutral-50" icon-color="text-red-900" />
        <StatCard :value="statistics.quota" label="Total quota" icon="ClipboardList" icon-bg="bg-gray-100" icon-color="text-gray-700" />
        <StatCard :value="statistics.pledged" label="Supporters brought in" icon="Handshake" icon-bg="bg-amber-100" icon-color="text-amber-700" />
      </div>

      <DataTableToolbar v-model="table.search.value" placeholder="Search by name, email or phone…" :show-export="can('mobilizers.export')" show-refresh
        @refresh="query" @export="exportFile">
        <template #filters><DataTableFilters v-model="table.filters.value" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <BulkActions :selected="table.selected.value" @clear="table.clearSelection" @action="onBulk" />

      <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
        <DataTable :columns="columns" :rows="mobilizers.data" :selected="table.selected.value" :sort-by="table.sortBy.value" :sort-direction="table.sortDirection.value"
          empty-title="No mobilizers yet"
          @toggle-selection="table.toggleSelection" @toggle-all="table.togglePage(mobilizers.data.map((m) => m.id))" @sort="table.toggleSort">
          <template #mobilizer="{ row }">
            <UserAvatarCell :first-name="row.first_name" :middle-name="row.middle_name" :last-name="row.last_name" :avatar-url="row.avatar_url" :subtitle="row.phone ?? row.email" />
          </template>
          <template #area="{ row }">
            <div class="text-sm text-gray-700">{{ row.pu ?? row.ward ?? '—' }}</div>
            <div class="text-xs text-gray-400">{{ row.pu ? row.ward : '' }}{{ row.lga ? ` · ${row.lga}` : '' }}</div>
          </template>
          <template #progress="{ row }">
            <div class="flex items-center justify-between text-sm"><b class="tabular-nums">{{ row.pledged.toLocaleString() }}</b><span class="text-xs text-gray-400">{{ row.target ? `of ${row.target.toLocaleString()}` : 'no quota' }}</span></div>
            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${row.progress ?? 0}%` }" /></div>
            <div class="mt-0.5 text-[11px] text-gray-400">{{ row.verified.toLocaleString() }} verified</div>
          </template>
          <template #last="{ row }"><span class="text-sm text-gray-600">{{ since(row.last_record_at) }}</span></template>
          <template #status="{ row }"><StatusBadge :status="row.status" /></template>
          <template #actions="{ row }">
            <div class="flex justify-end">
              <ActionDropdown :actions="rowActions(row.can, [
                ...(can('mobilization.view') ? [{ key: 'records', label: 'See his supporters', icon: 'eye' }] : []),
                ...(row.can?.update ? [{ key: 'suspend', label: row.status === 'active' ? 'Suspend account' : 'Reactivate account', icon: 'suspend', danger: row.status === 'active' }] : []),
              ] as any)" @action="(key: string) => onRow(key, row)" />
            </div>
          </template>
        </DataTable>
      </div>

      <DataTablePagination :current-page="mobilizers.meta.current_page" :last-page="mobilizers.meta.last_page" :from="mobilizers.meta.from" :to="mobilizers.meta.to"
        :per-page="mobilizers.meta.per_page" :total="mobilizers.meta.total"
        @update:current-page="table.page.value = $event" @update:per-page="table.perPage.value = $event" />
    </div>

    <SlideOver :open="mode !== null" :title="mode === 'create' ? 'Add mobilizer' : 'Edit mobilizer'" :description="mode === 'create' ? '' : ''" size="lg" @close="close">
      <MobilizerForm v-if="mode" :form="form" :avatar-url="editing?.avatar_url" :password-optional="mode === 'edit'" :submit-label="mode === 'create' ? 'Create mobilizer' : 'Save changes'" @submit="submit" @cancel="close" />
    </SlideOver>
    <ConfirmDialog :open="dialog !== null" :title="dialog?.title ?? ''" :description="dialog?.message ?? ''" :confirm-text="dialog?.confirm ?? 'Confirm'" :variant="dialog?.variant ?? 'danger'"
      @confirm="confirm" @cancel="dialog = null" @close="dialog = null" />
  </AppLayout>
</template>
