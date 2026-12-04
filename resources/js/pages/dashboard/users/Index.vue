<script setup lang="ts">
/** User management: super admins create the admins who help them, each tied to the area he works. */
import StatCard from '@/components/dashboard/StatCard.vue'
import FormActions from '@/components/ui/form/FormActions.vue'
import LocationSelect from '@/components/location/LocationSelect.vue'
import ActionDropdown, { type RowAction } from '@/components/tables/ActionDropdown.vue'
import DataTable, { type Column } from '@/components/tables/DataTable.vue'
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import StatusBadge from '@/components/tables/StatusBadge.vue'
import UserAvatarCell from '@/components/tables/UserAvatarCell.vue'
import Alert from '@/components/ui/Alert.vue'
import Button from '@/components/ui/Button.vue'
import AvatarUpload from '@/components/ui/form/AvatarUpload.vue'
import Input from '@/components/ui/form/Input.vue'
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { useDataTable } from '@/composables/table/useDataTable'
import { useLocationModel } from '@/composables/useLocationModel'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import type { DataTableResponse } from '@/types/table'
import { Head, router, useForm } from '@inertiajs/vue3'
import { UserPlus } from 'lucide-vue-next'
import { ref, watch } from 'vue'

interface AdminRow {
  id: string; first_name: string; last_name: string; email: string; phone: string | null; avatar_url: string | null
  status: 'active' | 'inactive'; area_level: string | null; area: string
  state_id: string | null; zone_id: string | null; lga_id: string | null; ward_id: string | null
  last_login_at: string | null; can_manage: boolean
}

const props = withDefaults(defineProps<{
  users: DataTableResponse<AdminRow>
  statistics: { admins: number; active: number; suspended: number }
  filters: Record<string, string>
}>(), { filters: () => ({}) })

const toast = useToast()
const table = useDataTable()
table.search.value = props.filters?.search ?? ''
table.filters.value = { status: props.filters?.status ?? '' }

const columns: Column[] = [
  { key: 'user', label: 'Admin', slot: 'user', minWidth: '14rem' },
  { key: 'area', label: 'Works in', slot: 'area' },
  { key: 'login', label: 'Last sign-in', slot: 'login', hideOnTablet: true },
  { key: 'status', label: 'Status', slot: 'status' },
  { key: 'actions', label: '', slot: 'actions', class: 'text-right' },
]
const filterDefs: FilterDef[] = [
  { key: 'status', label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Suspended' }] },
]
const LEVEL: Record<string, string> = { state: 'State', zone: 'Zone', lga: 'LGA', ward: 'Ward' }

function query() {
  router.get(route('users.index'), { search: table.search.value || undefined, ...table.filters.value, page: table.page.value, per_page: table.perPage.value }, { preserveState: true, preserveScroll: true, replace: true })
}
let debounce: ReturnType<typeof setTimeout>
watch(table.search, () => { clearTimeout(debounce); table.page.value = 1; debounce = setTimeout(query, 350) })
watch(table.filters, () => { table.page.value = 1; query() }, { deep: true })
watch([table.page, table.perPage], query)

/* Create / edit */
const open = ref(false)
const editing = ref<AdminRow | null>(null)
const blank = () => ({
  first_name: '', last_name: '', email: '', phone: '' as string | null, password: '', avatar: null as File | null,
  state_id: null as string | number | null, zone_id: null as string | number | null, lga_id: null as string | number | null,
  ward_id: null as string | number | null, pu_id: null as string | number | null,
})
const form = useForm(blank())
const location = useLocationModel(() => form)

function create() { editing.value = null; form.clearErrors(); form.defaults(blank()); form.reset(); open.value = true }
function edit(u: AdminRow) {
  editing.value = u
  form.clearErrors()
  const v = { first_name: u.first_name, last_name: u.last_name, email: u.email, phone: u.phone, password: '', avatar: null,
    state_id: u.state_id, zone_id: u.zone_id, lga_id: u.lga_id, ward_id: u.ward_id, pu_id: null }
  form.defaults(v); form.reset(); Object.assign(form, v); open.value = true
}
function submit() {
  const opts = { forceFormData: true, preserveScroll: true, onSuccess: () => { open.value = false; toast.success('Saved.') } }
  if (editing.value) form.transform((d) => ({ ...d, _method: 'patch' })).post(route('users.update', editing.value.id), opts)
  else form.post(route('users.store'), opts)
}

/* Row actions */
const dialog = ref<{ title: string; message: string; confirm: string; run: () => void } | null>(null)
function actions(u: AdminRow): RowAction[] {
  if (!u.can_manage) return []
  return [
    { key: 'edit', label: 'Edit', icon: 'edit' },
    { key: 'status', label: u.status === 'active' ? 'Suspend' : 'Reactivate', icon: 'suspend', danger: u.status === 'active' },
    { key: 'delete', label: 'Delete', icon: 'delete', danger: true },
  ]
}
function onRow(key: string, u: AdminRow) {
  const name = `${u.first_name} ${u.last_name}`
  if (key === 'edit') return edit(u)
  if (key === 'status') {
    const next = u.status !== 'active'
    dialog.value = { title: next ? 'Reactivate admin' : 'Suspend admin', message: `${next ? 'Reactivate' : 'Suspend'} ${name}?`, confirm: next ? 'Reactivate' : 'Suspend',
      run: () => router.patch(route('users.status', u.id), { is_active: next }, { preserveScroll: true, onSuccess: () => toast.success('Done.') }) }
    return
  }
  if (key === 'delete') {
    dialog.value = { title: 'Delete admin', message: `Delete ${name}?`, confirm: 'Delete',
      run: () => router.delete(route('users.destroy', u.id), { preserveScroll: true, onSuccess: () => toast.success('Admin deleted.') }) }
  }
}
function confirm() { const d = dialog.value; dialog.value = null; d?.run() }
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : 'Never')
</script>

<template>
  <Head title="User management" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-6">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">User management</h2>
        <Button @click="create"><UserPlus class="h-4 w-4" />Add admin</Button>
      </div>

      <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
        <StatCard :value="statistics.admins" label="Admins" icon="UserCog" icon-bg="bg-red-100" icon-color="text-red-700" />
        <StatCard :value="statistics.active" label="Active" icon="UserCheck" icon-bg="bg-neutral-50" icon-color="text-red-900" />
        <StatCard :value="statistics.suspended" label="Suspended" icon="UserX" icon-bg="bg-amber-100" icon-color="text-amber-700" />
      </div>

      <DataTableToolbar v-model="table.search.value" placeholder="Search name or email…" show-refresh @refresh="query">
        <template #filters><DataTableFilters v-model="table.filters.value" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
        <DataTable :columns="columns" :rows="users.data" :selectable="false" empty-title="No admins yet">
          <template #user="{ row }">
            <UserAvatarCell :first-name="row.first_name" :last-name="row.last_name" :avatar-url="row.avatar_url" :subtitle="row.email" />
          </template>
          <template #area="{ row }">
            <p class="text-sm font-semibold text-gray-900">{{ row.area }}</p>
            <p class="text-xs text-gray-400">{{ LEVEL[row.area_level ?? ''] ?? 'No area' }}</p>
          </template>
          <template #login="{ row }"><span class="text-sm text-gray-600">{{ when(row.last_login_at) }}</span></template>
          <template #status="{ row }"><StatusBadge :status="row.status" /></template>
          <template #actions="{ row }">
            <div class="flex justify-end"><ActionDropdown v-if="row.can_manage" :actions="actions(row)" @action="(key: string) => onRow(key, row)" /></div>
          </template>
        </DataTable>
      </div>

      <DataTablePagination :current-page="users.meta.current_page" :last-page="users.meta.last_page" :from="users.meta.from" :to="users.meta.to"
        :per-page="users.meta.per_page" :total="users.meta.total"
        @update:current-page="table.page.value = $event" @update:per-page="table.perPage.value = $event" />
    </div>

    <SlideOver :open="open" :title="editing ? 'Edit admin' : 'Add admin'" size="lg" @close="open = false">
      <form class="space-y-5" @submit.prevent="submit">
        <Alert v-if="Object.keys(form.errors).length" variant="error" title="Please check the form" />
        <fieldset class="space-y-4">
          <legend>Personal information</legend>
          <AvatarUpload v-model="form.avatar" :current-url="editing?.avatar_url" :error="form.errors.avatar" />
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input v-model="form.first_name" label="First name" :error="form.errors.first_name" />
            <Input v-model="form.last_name" label="Last name" :error="form.errors.last_name" />
          </div>
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input v-model="form.email" label="Email" type="email" :error="form.errors.email" />
            <Input v-model="form.phone" label="Phone" type="tel" :error="form.errors.phone" />
          </div>
          <Input v-model="form.password" label="Password" type="password" autocomplete="new-password" :error="form.errors.password" :hint="editing ? 'Leave blank to keep it' : undefined" />
        </fieldset>
        <fieldset class="space-y-4">
          <legend>Works in</legend>
          <LocationSelect v-model="location" :levels="['state', 'zone', 'lga', 'ward']" :errors="form.errors" />
        </fieldset>
        <FormActions :processing="form.processing" :submit-label="editing ? 'Save changes' : 'Create admin'" @cancel="open = false" />
      </form>
    </SlideOver>

    <ConfirmDialog :open="dialog !== null" :title="dialog?.title ?? ''" :description="dialog?.message ?? ''" :confirm-text="dialog?.confirm ?? 'Confirm'"
      @confirm="confirm" @cancel="dialog = null" @close="dialog = null" />
  </AppLayout>
</template>
