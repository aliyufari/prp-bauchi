<script setup lang="ts">
/**
 * Campaign activities in the user's area. Mobilizers tag the supporters each activity brings in,
 * so every activity shows its yield and the dashboards can tell which kinds of activity work.
 */
import FormActions from '@/components/ui/form/FormActions.vue'
import LocationSelect from '@/components/location/LocationSelect.vue'
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/form/Input.vue'
import Select from '@/components/ui/form/Select.vue'
import Textarea from '@/components/ui/form/Textarea.vue'
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { useLocationModel } from '@/composables/useLocationModel'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { CalendarDays, MapPin, Pencil, Plus, Trash2, Users } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

interface ActivityRow {
  id: string; title: string; type: string; type_label: string; status: string; starts_at: string; ends_at: string | null
  venue: string | null; place: string | null; expected_attendance: number | null; actual_attendance: number | null
  notes: string | null; organizer: string | null; pledges: number
  state_id: string | null; zone_id: string | null; lga_id: string | null; ward_id: string | null; pu_id: string | null
}
type Option = { value: string; label: string }

const props = defineProps<{
  activities: { data: ActivityRow[]; meta: { current_page: number; last_page: number; from: number | null; to: number | null; per_page: number; total: number } }
  options: { types: Option[]; statuses: Option[] }
  filters: Record<string, string>
  canManage: boolean
}>()

const toast = useToast()
const search = ref(props.filters.search ?? '')
const filters = ref<Record<string, string>>({ period: props.filters.period ?? '', status: props.filters.status ?? '', type: props.filters.type ?? '' })
const filterDefs = computed<FilterDef[]>(() => [
  { key: 'period', label: 'When', options: [{ value: 'upcoming', label: 'Upcoming' }] },
  { key: 'status', label: 'Status', options: props.options.statuses },
  { key: 'type', label: 'Type', options: props.options.types },
])
const page = ref(props.activities.meta.current_page)
const perPage = ref(props.activities.meta.per_page)

function query() {
  router.get(route('activities.index'), {
    search: search.value || undefined, status: filters.value.status || undefined, type: filters.value.type || undefined,
    period: filters.value.period || undefined, page: page.value, per_page: perPage.value,
  }, { preserveState: true, preserveScroll: true, replace: true })
}
let debounce: ReturnType<typeof setTimeout>
watch(search, () => { clearTimeout(debounce); page.value = 1; debounce = setTimeout(query, 350) })
watch(filters, () => { page.value = 1; query() }, { deep: true })
watch([page, perPage], query)

/* Form */
const editing = ref<ActivityRow | null>(null)
const open = ref(false)
const blank = () => ({
  title: '', type: 'town_hall' as string | null, status: 'planned' as string | null,
  starts_at: '', ends_at: '' as string | null, venue: '' as string | null,
  expected_attendance: null as number | string | null, actual_attendance: null as number | string | null, notes: '' as string | null,
  state_id: null as string | number | null, zone_id: null as string | number | null, lga_id: null as string | number | null,
  ward_id: null as string | number | null, pu_id: null as string | number | null,
})
const form = useForm(blank())
const location = useLocationModel(() => form)

function create() { editing.value = null; form.clearErrors(); form.defaults(blank()); form.reset(); open.value = true }
function edit(a: ActivityRow) {
  editing.value = a
  form.clearErrors()
  const v = {
    title: a.title, type: a.type, status: a.status, starts_at: a.starts_at, ends_at: a.ends_at ?? '', venue: a.venue,
    expected_attendance: a.expected_attendance, actual_attendance: a.actual_attendance, notes: a.notes,
    state_id: a.state_id, zone_id: a.zone_id, lga_id: a.lga_id, ward_id: a.ward_id, pu_id: a.pu_id,
  }
  form.defaults(v); form.reset(); Object.assign(form, v); open.value = true
}
function submit() {
  const opts = { preserveScroll: true, onSuccess: () => { open.value = false; toast.success('Activity saved.') } }
  const data = (d: Record<string, any>) => ({ ...d, ends_at: d.ends_at || null })
  if (editing.value) form.transform(data).patch(route('activities.update', editing.value.id), opts)
  else form.transform(data).post(route('activities.store'), opts)
}
const removing = ref<ActivityRow | null>(null)
function remove() {
  const a = removing.value
  removing.value = null
  if (a) router.delete(route('activities.destroy', a.id), { preserveScroll: true, onSuccess: () => toast.success('Activity deleted.') })
}

const STATUS: Record<string, string> = { planned: 'bg-amber-50 text-amber-800', done: 'bg-emerald-50 text-emerald-800', cancelled: 'bg-gray-100 text-gray-500' }
const statusLabel = computed(() => Object.fromEntries(props.options.statuses.map((s) => [s.value, s.label])))
const when = (v: string) => new Date(v).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })
</script>

<template>
  <Head title="Campaign activities" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-6">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Campaign activities</h2>
        <Button v-if="canManage" @click="create"><Plus class="h-4 w-4" />New activity</Button>
      </div>

      <DataTableToolbar v-model="search" placeholder="Search title or venue…" show-refresh @refresh="query">
        <template #filters><DataTableFilters v-model="filters" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <ul class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        <li v-for="a in activities.data" :key="a.id" class="flex flex-col rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
          <div class="flex items-start justify-between gap-2">
            <span :class="['rounded-full px-2 py-0.5 text-[11px] font-semibold', STATUS[a.status] ?? STATUS.planned]">{{ statusLabel[a.status] ?? a.status }}</span>
            <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">{{ a.type_label }}</span>
          </div>
          <h3 class="mt-2 text-sm font-bold text-gray-900">{{ a.title }}</h3>
          <p class="mt-1 flex items-center gap-1 text-xs text-gray-500"><CalendarDays class="h-3.5 w-3.5" />{{ when(a.starts_at) }}</p>
          <p v-if="a.venue || a.place" class="mt-0.5 flex items-center gap-1 text-xs text-gray-500"><MapPin class="h-3.5 w-3.5" />{{ [a.venue, a.place].filter(Boolean).join(' · ') }}</p>
          <div class="mt-3 grid grid-cols-2 gap-2 border-t border-gray-50 pt-3 text-center">
            <div><p class="text-lg font-black tabular-nums">{{ (a.actual_attendance ?? a.expected_attendance ?? 0).toLocaleString() }}</p><p class="flex items-center justify-center gap-1 text-[11px] text-gray-500"><Users class="h-3 w-3" />{{ a.actual_attendance !== null ? 'attended' : 'expected' }}</p></div>
            <div><p class="text-lg font-black tabular-nums text-red-700">{{ a.pledges.toLocaleString() }}</p><p class="text-[11px] text-gray-500">pledges</p></div>
          </div>
          <div v-if="canManage" class="mt-3 flex justify-end gap-1.5">
            <Button variant="neutral" size="sm" @click="edit(a)"><Pencil class="h-3.5 w-3.5" />Edit</Button>
            <Button variant="ghost" size="sm" @click="removing = a"><Trash2 class="h-3.5 w-3.5" />Delete</Button>
          </div>
        </li>
        <li v-if="!activities.data.length" class="col-span-full rounded-2xl border border-dashed border-gray-200 p-10 text-center text-sm text-gray-400">No activities yet.</li>
      </ul>

      <DataTablePagination :current-page="activities.meta.current_page" :last-page="activities.meta.last_page" :from="activities.meta.from" :to="activities.meta.to"
        :per-page="activities.meta.per_page" :total="activities.meta.total" @update:current-page="page = $event" @update:per-page="perPage = $event" />
    </div>

    <SlideOver :open="open" :title="editing ? 'Edit activity' : 'New activity'" size="lg" @close="open = false">
      <form class="space-y-5" @submit.prevent="submit">
        <Input v-model="form.title" label="Title" :error="form.errors.title" placeholder="e.g. Ward 4 town hall with women leaders" />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Select v-model="form.type" label="Type" :options="options.types" :error="form.errors.type" />
          <Select v-model="form.status" label="Status" :options="options.statuses" :error="form.errors.status" />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input v-model="form.starts_at" label="Starts" type="datetime-local" :error="form.errors.starts_at" />
          <Input v-model="form.ends_at" label="Ends (optional)" type="datetime-local" :error="form.errors.ends_at" />
        </div>
        <Input v-model="form.venue" label="Venue" :error="form.errors.venue" placeholder="e.g. Central Mosque square" />
        <fieldset class="space-y-2">
          <legend class="text-xs font-bold uppercase tracking-wide text-gray-400">Where</legend>
          <LocationSelect v-model="location" :errors="form.errors" />
        </fieldset>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input v-model="form.expected_attendance" label="Expected attendance" type="number" min="0" :error="form.errors.expected_attendance" />
          <Input v-model="form.actual_attendance" label="Actual attendance" type="number" min="0" :error="form.errors.actual_attendance" hint="Fill in after the event" />
        </div>
        <Textarea v-model="form.notes" label="Notes" :rows="3" :error="form.errors.notes" />
        <FormActions :processing="form.processing" :submit-label="editing ? 'Save changes' : 'Create activity'" @cancel="open = false" />
      </form>
    </SlideOver>
    <ConfirmDialog :open="removing !== null" title="Delete activity" :description="`Delete “${removing?.title ?? ''}”? Supporters tagged to it stay on file.`" confirm-text="Delete" variant="danger"
      @confirm="remove" @cancel="removing = null" @close="removing = null" />
  </AppLayout>
</template>
