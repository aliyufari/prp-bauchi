<script setup lang="ts">
import Button from '@/components/ui/Button.vue'
import Input from '@/components/ui/form/Input.vue'
import Select from '@/components/ui/form/Select.vue'
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { router, useForm } from '@inertiajs/vue3'
import { Trash2 } from 'lucide-vue-next'
import { ref } from 'vue'

interface Election { id: string; name: string; type_label: string | null; date: string | null; is_active: boolean; results: number }

/** Create, open/close and remove elections. Agents can only send results for an open election. */
defineProps<{ open: boolean; elections: Election[]; types: { value: string; label: string }[] }>()
const emit = defineEmits<{ close: [] }>()

const form = useForm({ name: '', type: 'state', date: '' })
const create = () => form.post(route('election-analysis.elections.store'), { preserveScroll: true, onSuccess: () => { form.reset(); emit('close') } })
const toggle = (e: Election) => router.patch(route('election-analysis.elections.toggle', e.id), { is_active: !e.is_active }, { preserveScroll: true })

const removing = ref<Election | null>(null)
function remove() {
  const e = removing.value
  removing.value = null
  if (e) router.delete(route('election-analysis.elections.destroy', e.id), { preserveScroll: true })
}
</script>

<template>
  <SlideOver :open="open" title="Elections" description="Agents can send results only while an election is open." size="md" @close="emit('close')">
    <div class="space-y-6">
      <form class="space-y-3 rounded-xl border border-gray-100 bg-gray-50/60 p-4" @submit.prevent="create">
        <p class="text-sm font-bold text-gray-900">New election</p>
        <Input v-model="form.name" label="Name" placeholder="e.g. 2027 Governorship Election" required :error="form.errors.name" />
        <div class="grid gap-3 sm:grid-cols-2">
          <Select v-model="form.type" label="Type" :options="types" :error="form.errors.type" />
          <Input v-model="form.date" label="Date" type="date" :error="form.errors.date" />
        </div>
        <Button type="submit" :loading="form.processing" block>Create election</Button>
      </form>

      <ul class="divide-y divide-gray-100">
        <li v-for="e in elections" :key="e.id" class="flex items-center gap-3 py-3">
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-bold text-gray-900">{{ e.name }}</p>
            <p class="truncate text-xs text-gray-500">{{ e.date ?? 'No date' }} · {{ e.results.toLocaleString() }} result(s)</p>
          </div>
          <button
            type="button" role="switch" :aria-checked="e.is_active"
            class="flex shrink-0 items-center gap-2 rounded-full border px-2.5 py-1 text-xs font-bold transition"
            :class="e.is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-gray-200 bg-white text-gray-500'"
            @click="toggle(e)"
          >
            <span class="h-2 w-2 rounded-full" :class="e.is_active ? 'bg-emerald-500' : 'bg-gray-300'" />{{ e.is_active ? 'Open' : 'Closed' }}
          </button>
          <button v-if="!e.results" type="button" class="rounded-lg p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" title="Delete" @click="removing = e">
            <Trash2 class="h-4 w-4" />
          </button>
        </li>
        <li v-if="!elections.length" class="py-6 text-center text-sm text-gray-500">No elections yet.</li>
      </ul>
    </div>
  </SlideOver>
  <ConfirmDialog
    :open="removing !== null" title="Delete election" :description="`Delete ${removing?.name ?? ''}? It has no results.`"
    confirm-text="Delete" @confirm="remove" @cancel="removing = null" @close="removing = null"
  />
</template>
