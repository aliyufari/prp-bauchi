<script setup lang="ts">
/**
 * Mobilizer's own page (mobile first): quota progress, a quick form to record a supporter,
 * and the list of what he has recorded. Records lock once a coordinator has checked them.
 */
import SearchInput from '@/components/shared/SearchInput.vue'
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/form/Input.vue'
import RadioGroup from '@/components/ui/form/RadioGroup.vue'
import Select from '@/components/ui/form/Select.vue'
import { useToast } from '@/composables/useToast'
import { Head, router, useForm } from '@inertiajs/vue3'
import { Megaphone, Pencil, Plus, Trash2, UserRound, UsersRound, X } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

type Option = { value: string; label: string }
interface Summary { target: number; pledged: number; remaining: number; progress: number | null; verified: number; pending: number; rejected: number; thisWeek: number; today: number; area: string | null; hasArea: boolean }
interface RecordRow {
  id: string; kind: 'individual' | 'group'; full_name: string | null; phone: string | null; gender: string | null; age_group: string | null
  has_pvc: boolean | null; headcount: number; pu_id: string; pu: string | null; activity_id: string | null; activity: string | null
  note: string | null; status: string; editable: boolean; created_at: string
}

const props = defineProps<{
  summary: Summary
  records: { data: RecordRow[]; meta: { current_page: number; last_page: number; total: number } }
  options: { pus: Option[]; activities: Option[]; kinds: Option[]; ageGroups: Option[] }
  filters: Record<string, string>
}>()

const toast = useToast()
const status = ref<string | null>(props.filters.status ?? null)
const search = ref(props.filters.search ?? '')
function query(page = 1) {
  router.get(route('portal.mobilization'), { status: status.value || undefined, search: search.value || undefined, page }, { preserveState: true, preserveScroll: true, replace: true })
}
let debounce: ReturnType<typeof setTimeout>
watch(search, () => { clearTimeout(debounce); debounce = setTimeout(() => query(), 350) })
watch(status, () => query())

/* Record form */
const open = ref(false)
const editing = ref<RecordRow | null>(null)
const pvcValue = (v: boolean | null) => (v === true ? 'yes' : v === false ? 'no' : 'unknown')
const PVC_OPTIONS = [{ value: 'yes', label: 'Yes' }, { value: 'no', label: 'No' }, { value: 'unknown', label: 'Not asked' }]
const GENDERS = [{ value: 'male', label: 'Male' }, { value: 'female', label: 'Female' }]
const STATUSES = [{ value: 'pledged', label: 'Waiting' }, { value: 'verified', label: 'Verified' }, { value: 'rejected', label: 'Rejected' }, { value: 'voted', label: 'Voted' }]
const blank = () => ({
  kind: 'individual', full_name: '', phone: '', gender: null as string | null, age_group: null as string | null,
  has_pvc: 'unknown' as string, headcount: 2 as number | string, pu_id: props.options.pus.length === 1 ? props.options.pus[0].value : '',
  activity_id: null as string | null, note: '',
})
const form = useForm(blank())
function add() { editing.value = null; form.clearErrors(); form.defaults(blank()); form.reset(); open.value = true }
function edit(r: RecordRow) {
  editing.value = r
  form.clearErrors()
  const v = {
    kind: r.kind, full_name: r.full_name ?? '', phone: r.phone ?? '', gender: r.gender, age_group: r.age_group, has_pvc: pvcValue(r.has_pvc),
    headcount: r.headcount, pu_id: r.pu_id, activity_id: r.activity_id, note: r.note ?? '',
  }
  form.defaults(v); form.reset(); Object.assign(form, v); open.value = true
}
function submit(another = false) {
  const clean = (d: Record<string, any>) => ({
    ...d, gender: d.gender || null, age_group: d.age_group || null, activity_id: d.activity_id || null, phone: d.phone || null,
    has_pvc: d.has_pvc === 'yes' ? true : d.has_pvc === 'no' ? false : null,
  })
  const done = () => {
    toast.success(editing.value ? 'Record updated.' : 'Supporter recorded.')
    if (another && !editing.value) {
      const keep = { pu_id: form.pu_id, activity_id: form.activity_id, kind: form.kind }
      form.reset(); Object.assign(form, keep)
    } else open.value = false
  }
  if (editing.value) form.transform(clean).patch(route('portal.mobilization.update', editing.value.id), { preserveScroll: true, onSuccess: done })
  else form.transform(clean).post(route('portal.mobilization.store'), { preserveScroll: true, onSuccess: done })
}
function remove(r: RecordRow) {
  if (!window.confirm(`Remove ${r.full_name ?? 'this record'}?`)) return
  router.delete(route('portal.mobilization.destroy', r.id), { preserveScroll: true, onSuccess: () => toast.success('Record removed.') })
}

const ring = computed(() => {
  const p = props.summary.progress ?? 0
  return `conic-gradient(#dc2626 ${p * 3.6}deg, #f3f4f6 0deg)`
})
const STATUS: Record<string, string> = { pledged: 'bg-amber-50 text-amber-800', verified: 'bg-emerald-50 text-emerald-800', rejected: 'bg-red-50 text-red-700', voted: 'bg-neutral-900 text-white' }
</script>

<template>
  <Head title="Mobilization" />

  <!-- Quota -->
  <section class="overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-sm">
    <div class="flex h-1.5"><span class="flex-1 bg-red-600" /><span class="flex-1 bg-white" /><span class="flex-1 bg-neutral-900" /></div>
    <div class="flex items-center gap-5 p-5">
      <div class="relative grid h-24 w-24 shrink-0 place-items-center rounded-full" :style="{ background: ring }">
        <div class="grid h-[4.75rem] w-[4.75rem] place-items-center rounded-full bg-white text-center">
          <div><p class="text-xl font-black tabular-nums">{{ summary.progress ?? '—' }}<span v-if="summary.progress !== null" class="text-sm">%</span></p><p class="text-[10px] text-neutral-400">of quota</p></div>
        </div>
      </div>
      <div class="min-w-0">
        <p class="text-xs font-bold uppercase tracking-wider text-red-700">My quota</p>
        <p class="text-2xl font-black tabular-nums text-neutral-900">{{ summary.pledged.toLocaleString() }} <span class="text-base font-semibold text-neutral-400">/ {{ summary.target ? summary.target.toLocaleString() : '—' }}</span></p>
        <p class="text-sm font-semibold" :class="summary.remaining ? 'text-neutral-600' : 'text-emerald-700'">
          {{ summary.target === 0 ? 'No quota yet' : summary.remaining ? `${summary.remaining.toLocaleString()} more to go` : 'Quota reached. Alhamdulillah!' }}
        </p>
        <p v-if="summary.area" class="mt-0.5 truncate text-xs text-neutral-400">{{ summary.area }}</p>
      </div>
    </div>
    <dl class="grid grid-cols-4 border-t border-neutral-100 text-center">
      <div class="p-3"><dt class="text-[10px] uppercase text-neutral-400">Today</dt><dd class="font-black tabular-nums">{{ summary.today }}</dd></div>
      <div class="p-3"><dt class="text-[10px] uppercase text-neutral-400">Week</dt><dd class="font-black tabular-nums">{{ summary.thisWeek }}</dd></div>
      <div class="p-3"><dt class="text-[10px] uppercase text-neutral-400">Verified</dt><dd class="font-black tabular-nums text-emerald-700">{{ summary.verified }}</dd></div>
      <div class="p-3"><dt class="text-[10px] uppercase text-neutral-400">Waiting</dt><dd class="font-black tabular-nums text-amber-700">{{ summary.pending }}</dd></div>
    </dl>
  </section>

  <p v-if="!summary.hasArea" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">No ward or polling unit assigned yet.</p>
  <Button v-else size="lg" block @click="add"><Plus class="h-5 w-5" />Record a supporter</Button>

  <!-- My records -->
  <section class="space-y-3">
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-black text-neutral-900">My supporters <span class="text-sm font-semibold text-neutral-400">({{ records.meta.total.toLocaleString() }})</span></h2>
      <Select v-model="status" :options="STATUSES" placeholder="All" class="w-36" />
    </div>
    <SearchInput v-model="search" placeholder="Search name or phone" aria-label="Search my supporters" />
    <ul class="space-y-2">
      <li v-for="r in records.data" :key="r.id" class="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <div class="flex items-start justify-between gap-3">
          <div class="flex min-w-0 items-start gap-3">
            <component :is="r.kind === 'group' ? UsersRound : UserRound" class="mt-0.5 h-5 w-5 shrink-0 text-neutral-400" />
            <div class="min-w-0">
              <p class="truncate font-semibold text-neutral-900">{{ r.full_name || 'Group' }}<span v-if="r.kind === 'group'" class="ml-1 text-sm text-neutral-500">× {{ r.headcount }}</span></p>
              <p class="truncate text-xs text-neutral-500">{{ r.phone ?? 'No phone' }} · {{ r.pu }}</p>
              <p v-if="r.activity" class="truncate text-xs text-neutral-400"><Megaphone class="inline h-3 w-3" /> {{ r.activity }}</p>
            </div>
          </div>
          <span :class="['shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize', STATUS[r.status]]">{{ r.status === 'pledged' ? 'waiting' : r.status }}</span>
        </div>
        <div v-if="r.editable" class="mt-2 flex justify-end gap-2">
          <Button variant="neutral" size="sm" @click="edit(r)"><Pencil class="h-3.5 w-3.5" />Edit</Button>
          <Button variant="ghost" size="sm" @click="remove(r)"><Trash2 class="h-3.5 w-3.5" />Remove</Button>
        </div>
      </li>
      <li v-if="!records.data.length" class="rounded-2xl border border-dashed border-neutral-300 p-8 text-center text-sm text-neutral-400">Nobody recorded yet.</li>
    </ul>
    <div v-if="records.meta.last_page > 1" class="flex items-center justify-between">
      <Button variant="neutral" size="sm" :disabled="records.meta.current_page <= 1" @click="query(records.meta.current_page - 1)">Previous</Button>
      <span class="text-xs text-neutral-500">{{ records.meta.current_page }} / {{ records.meta.last_page }}</span>
      <Button variant="neutral" size="sm" :disabled="records.meta.current_page >= records.meta.last_page" @click="query(records.meta.current_page + 1)">Next</Button>
    </div>
  </section>

  <!-- Form sheet -->
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="rec-title" @click.self="open = false">
      <form class="max-h-[92vh] w-full max-w-lg space-y-4 overflow-y-auto rounded-t-3xl bg-white p-5 sm:rounded-3xl" @submit.prevent="submit(false)">
        <div class="flex items-center justify-between">
          <h2 id="rec-title" class="text-lg font-black text-neutral-900">{{ editing ? 'Edit record' : 'Record a supporter' }}</h2>
          <Button variant="ghost" size="sm" aria-label="Close" @click="open = false"><X class="h-5 w-5" /></Button>
        </div>

        <RadioGroup v-model="form.kind" :options="options.kinds" direction="horizontal" label="Kind" />
        <Input v-model="form.full_name" :label="form.kind === 'group' ? 'Group name (optional)' : 'Full name'" autocomplete="off" :error="form.errors.full_name" />
        <Input v-if="form.kind === 'group'" v-model="form.headcount" label="How many people" type="number" min="2" max="500" inputmode="numeric" :error="form.errors.headcount" />
        <Input v-model="form.phone" :label="form.kind === 'group' ? 'Leader\'s phone' : 'Phone'" type="tel" inputmode="tel" placeholder="0803 123 4567" :error="form.errors.phone" />
        <Select v-model="form.pu_id" label="Polling unit" :options="options.pus" placeholder="Choose…" :error="form.errors.pu_id" />
        <RadioGroup v-model="form.has_pvc" :options="PVC_OPTIONS" direction="horizontal" label="Has a PVC?" />
        <div class="grid grid-cols-2 gap-3">
          <Select v-model="form.gender" label="Gender" :options="GENDERS" placeholder="—" />
          <Select v-model="form.age_group" label="Age" :options="options.ageGroups" placeholder="—" />
        </div>
        <Select v-if="options.activities.length" v-model="form.activity_id" label="Activity (optional)" :options="options.activities" placeholder="None" :error="form.errors.activity_id" />
        <Input v-model="form.note" label="Note (optional)" />

        <p class="text-xs text-neutral-500">Only record people who agreed to be contacted.</p>

        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <Button v-if="!editing" variant="outline" size="lg" :disabled="form.processing" @click="submit(true)">Save and add another</Button>
          <Button type="submit" size="lg" :loading="form.processing">Save</Button>
        </div>
      </form>
    </div>
  </Teleport>
</template>
