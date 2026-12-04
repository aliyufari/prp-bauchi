<script setup lang="ts">
/** Pledge target per polling unit: a share of its registered voters unless a coordinator sets one. */
import DataTableFilters, { type FilterDef } from '@/components/tables/DataTableFilters.vue'
import DataTablePagination from '@/components/tables/DataTablePagination.vue'
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue'
import Button from '@/components/ui/Button.vue'
import { useToast } from '@/composables/useToast'
import AppLayout from '@/layouts/AppLayout.vue'
import { Head, router } from '@inertiajs/vue3'
import { ArrowLeft, RotateCcw } from 'lucide-vue-next'
import { reactive, ref, watch } from 'vue'

interface Unit { id: string; code: string; name: string; ward: string | null; lga: string | null; registered: number; customTarget: number | null; target: number; pledged: number }
const props = defineProps<{
  units: { data: Unit[]; meta: { current_page: number; last_page: number; from: number | null; to: number | null; per_page: number; total: number } }
  sharePct: number
  wards: { id: string; name: string }[]
  filters: Record<string, string>
  canEdit: boolean
}>()

const toast = useToast()
const filters = ref<Record<string, string>>({ ward: props.filters.ward ?? '' })
const filterDefs: FilterDef[] = [{ key: 'ward', label: 'Ward', options: [] }]
const search = ref(props.filters.search ?? '')
const page = ref(props.units.meta.current_page)
const perPage = ref(props.units.meta.per_page)
const draft = reactive<Record<string, string>>({})

function query() {
  router.get(route('mobilization.targets'), { ward: filters.value.ward || undefined, search: search.value || undefined, page: page.value, per_page: perPage.value }, { preserveState: true, preserveScroll: true, replace: true })
}
let debounce: ReturnType<typeof setTimeout>
watch(search, () => { clearTimeout(debounce); page.value = 1; debounce = setTimeout(query, 350) })
watch(filters, () => { page.value = 1; query() }, { deep: true })
watch([page, perPage], query)

function save(u: Unit, value: number | null) {
  router.patch(route('mobilization.targets.update', u.id), { target: value }, {
    preserveScroll: true, onSuccess: () => { delete draft[u.id]; toast.success(value === null ? 'Back to the default target.' : 'Target saved.') },
  })
}
function commit(u: Unit) {
  const raw = draft[u.id]
  if (raw === undefined || raw === String(u.customTarget ?? '')) return
  const n = raw.trim() === '' ? null : Math.max(0, Math.round(Number(raw)))
  if (n !== null && !Number.isFinite(n)) return
  save(u, n)
}
const pct = (a: number, b: number) => (b > 0 ? Math.min(100, Math.round((a / b) * 100)) : 0)
</script>

<template>
  <Head title="Pledge targets" />
  <AppLayout>
    <div class="space-y-4 sm:space-y-6">
      <div class="flex items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-black text-gray-900 sm:text-xl">Pledge targets</h2>
          <p class="mt-1 text-xs text-gray-500">Default: {{ sharePct }}% of registered voters</p>
        </div>
        <Button variant="neutral" :href="route('mobilization.index')"><ArrowLeft class="h-4 w-4" />Desk</Button>
      </div>

      <DataTableToolbar v-model="search" placeholder="Search unit name or code…">
        <template #filters><DataTableFilters v-model="filters" :filters="filterDefs" /></template>
      </DataTableToolbar>

      <div class="overflow-x-auto rounded-2xl border border-gray-100 bg-white shadow-sm">
        <table class="w-full min-w-[48rem] text-left text-sm">
          <thead class="bg-gray-50 text-[11px] font-semibold uppercase tracking-wide text-gray-500">
            <tr><th class="px-4 py-2.5">Polling unit</th><th class="px-4 py-2.5">Registered</th><th class="px-4 py-2.5">Target</th><th class="px-4 py-2.5">Pledged</th><th class="px-4 py-2.5">Progress</th></tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="u in units.data" :key="u.id">
              <td class="px-4 py-2.5"><p class="font-medium text-gray-900">{{ u.code }} · {{ u.name }}</p><p class="text-xs text-gray-400">{{ u.ward }}<span v-if="u.lga"> · {{ u.lga }}</span></p></td>
              <td class="px-4 py-2.5 tabular-nums">{{ u.registered.toLocaleString() }}</td>
              <td class="px-4 py-2.5">
                <div v-if="canEdit" class="flex items-center gap-1.5">
                  <input :value="draft[u.id] ?? (u.customTarget ?? '')" :placeholder="String(u.target)" type="number" min="0" inputmode="numeric" :aria-label="`Target for ${u.name}`"
                    class="h-9 w-24 rounded-lg border border-gray-200 px-2 text-sm tabular-nums outline-none focus:border-red-600 focus:ring-2 focus:ring-red-600/20"
                    @input="draft[u.id] = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="commit(u)" @blur="commit(u)" />
                  <Button v-if="u.customTarget !== null" variant="ghost" size="sm" title="Use the default" aria-label="Use the default target" @click="save(u, null)"><RotateCcw class="h-4 w-4" /></Button>
                  <span v-else class="text-[11px] text-gray-400">default</span>
                </div>
                <span v-else class="tabular-nums">{{ u.target.toLocaleString() }}</span>
              </td>
              <td class="px-4 py-2.5 tabular-nums font-semibold">{{ u.pledged.toLocaleString() }}</td>
              <td class="px-4 py-2.5">
                <div class="flex items-center gap-2"><div class="h-1.5 w-24 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-red-600" :style="{ width: `${pct(u.pledged, u.target)}%` }" /></div><span class="text-xs text-gray-500">{{ pct(u.pledged, u.target) }}%</span></div>
              </td>
            </tr>
            <tr v-if="!units.data.length"><td colspan="5" class="px-4 py-10 text-center text-gray-400">No polling units match.</td></tr>
          </tbody>
        </table>
      </div>

      <DataTablePagination :current-page="units.meta.current_page" :last-page="units.meta.last_page" :from="units.meta.from" :to="units.meta.to"
        :per-page="units.meta.per_page" :total="units.meta.total" @update:current-page="page = $event" @update:per-page="perPage = $event" />
    </div>
  </AppLayout>
</template>
