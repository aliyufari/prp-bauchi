<script setup lang="ts">
import EvidenceViewer from '@/components/results/EvidenceViewer.vue'
import Button from '@/components/ui/Button.vue'
import Textarea from '@/components/ui/form/Textarea.vue'
import SlideOver from '@/components/ui/SlideOver.vue'
import { fmt, partyColor } from '@/lib/parties'
import type { Result } from '@/types/result'
import { router } from '@inertiajs/vue3'
import { AlertTriangle, CheckCircle2, Pencil, Trash2 } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

export interface ReviewResult extends Result {
  evidence: { sheets: { name: string; url: string }[]; video: { name: string | null; url: string } | null }
  parties: { party: string; votes: number; share: number }[]
  our_party: string
  updated_at: string | null
}

/** One polling-unit result next to its evidence, with the checks and the verify / dispute buttons. */
const props = defineProps<{ result: ReviewResult | null }>()
const emit = defineEmits<{ close: []; edit: [row: Result]; delete: [row: Result] }>()

const r = computed(() => props.result)
const disputing = ref(false)
const note = ref('')
const saving = ref(false)
watch(() => props.result?.id, () => { disputing.value = false; note.value = '' })

const cast = computed(() => (r.value ? r.value.total_valid_votes + r.value.rejected_votes : 0))
const checks = computed(() => {
  const x = r.value
  if (!x) return []
  const has = (c: string) => x.checks.includes(c)
  return [
    { ok: !has('over_voting'), text: `Votes cast (${fmt(cast.value)}) are not more than accredited voters (${fmt(x.accredited_voters)})`, bad: 'Over-voting: more votes cast than accredited voters', serious: true },
    { ok: !has('over_accreditation'), text: `Accredited (${fmt(x.accredited_voters)}) within the register (${fmt(x.registered_voters)})`, bad: 'More accredited voters than the register', serious: true },
    { ok: !has('high_turnout'), text: `Turnout ${x.turnout}% is below 80%`, bad: `Very high turnout: ${x.turnout}%`, serious: false },
    { ok: !has('no_evidence'), text: 'Result-sheet photo attached', bad: 'No result-sheet photo', serious: false },
  ]
})
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '')
const STATUS: Record<string, string> = { verified: 'bg-emerald-600 text-white', pending: 'bg-amber-500 text-white', disputed: 'bg-red-600 text-white' }

function setStatus(status: 'verified' | 'disputed' | 'pending') {
  if (!r.value) return
  saving.value = true
  router.patch(route('results.verify', r.value.id), { status, note: note.value || null }, {
    preserveScroll: true,
    onFinish: () => { saving.value = false; disputing.value = false; note.value = '' },
  })
}
</script>

<template>
  <SlideOver :open="!!r" :title="r?.pu ?? 'Result'" :description="r ? `${r.pu_code} · ${r.ward} ward · ${r.lga} LGA` : ''" size="xl" @close="emit('close')">
    <div v-if="r" class="space-y-5">
      <div class="flex flex-wrap items-center gap-2">
        <span class="rounded-full px-2.5 py-1 text-xs font-black tracking-wide uppercase" :class="STATUS[r.status]">{{ r.status }}</span>
        <span class="text-sm text-gray-500">{{ r.election_name }} · {{ r.office_label }}</span>
      </div>

      <div class="grid gap-5 lg:grid-cols-[1.15fr_1fr]">
        <!-- Evidence -->
        <section>
          <h3 class="mb-2 text-xs font-bold tracking-wider text-gray-500 uppercase">Result sheet (EC8A)</h3>
          <EvidenceViewer :sheets="r.evidence.sheets" :video="r.evidence.video" />
        </section>

        <!-- Figures -->
        <section class="space-y-4">
          <div class="grid grid-cols-3 gap-2">
            <div v-for="k in [
              { l: 'Registered', v: fmt(r.registered_voters) },
              { l: 'Accredited', v: fmt(r.accredited_voters) },
              { l: 'Turnout', v: `${r.turnout}%` },
              { l: 'Valid', v: fmt(r.total_valid_votes) },
              { l: 'Rejected', v: fmt(r.rejected_votes) },
              { l: 'Total cast', v: fmt(cast) },
            ]" :key="k.l" class="rounded-lg bg-gray-50 px-3 py-2">
              <p class="text-[10px] font-bold tracking-wide text-gray-500 uppercase">{{ k.l }}</p>
              <p class="text-base font-black tabular-nums text-gray-900">{{ k.v }}</p>
            </div>
          </div>

          <ul class="space-y-1.5">
            <li v-for="c in checks" :key="c.text" class="flex items-start gap-2 text-sm">
              <CheckCircle2 v-if="c.ok" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
              <AlertTriangle v-else class="mt-0.5 h-4 w-4 shrink-0" :class="c.serious ? 'text-red-600' : 'text-amber-500'" />
              <span :class="c.ok ? 'text-gray-600' : c.serious ? 'font-semibold text-red-700' : 'font-semibold text-amber-700'">{{ c.ok ? c.text : c.bad }}</span>
            </li>
          </ul>

          <div>
            <h3 class="mb-2 text-xs font-bold tracking-wider text-gray-500 uppercase">Party votes</h3>
            <div class="space-y-1.5">
              <div v-for="p in r.parties" :key="p.party" class="grid grid-cols-[52px_1fr_auto] items-center gap-2 text-sm">
                <span class="font-bold" :class="p.party === r.our_party ? 'text-red-800' : 'text-gray-900'">{{ p.party }}</span>
                <div class="h-2.5 rounded-full bg-gray-100"><div class="h-full rounded-full" :style="{ width: `${p.share}%`, background: partyColor(p.party, r.our_party) }" /></div>
                <span class="w-28 text-right tabular-nums"><b>{{ fmt(p.votes) }}</b> <span class="text-gray-400">{{ p.share }}%</span></span>
              </div>
              <p v-if="!r.parties.length" class="text-sm text-gray-500">No party votes entered.</p>
            </div>
          </div>

          <div class="space-y-1 border-t border-gray-100 pt-3 text-xs text-gray-500">
            <p>Entered by <b class="text-gray-700">{{ r.uploaded_by_name ?? 'unknown' }}</b> · {{ when(r.created_at) }}</p>
            <p v-if="r.verified_by_name && r.status !== 'pending'">{{ r.status === 'verified' ? 'Verified' : 'Disputed' }} by <b class="text-gray-700">{{ r.verified_by_name }}</b> · {{ when(r.verified_at) }}</p>
            <p v-if="r.remarks" class="mt-2 rounded-lg bg-gray-50 p-2.5 whitespace-pre-line text-gray-700">{{ r.remarks }}</p>
          </div>
        </section>
      </div>

      <div v-if="disputing" class="rounded-xl border border-red-200 bg-red-50/60 p-4">
        <Textarea v-model="note" label="Why is this result disputed? (optional)" :rows="2" placeholder="e.g. Figures differ from the sheet photo" />
        <div class="mt-3 flex justify-end gap-2">
          <Button variant="neutral" @click="disputing = false">Cancel</Button>
          <Button variant="danger" :loading="saving" @click="setStatus('disputed')">Mark disputed</Button>
        </div>
      </div>
    </div>

    <template v-if="r" #footer>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-1">
          <Button v-if="r.can_edit" variant="ghost" @click="emit('edit', r)"><Pencil class="h-4 w-4" />Edit</Button>
          <Button v-if="r.can_edit" variant="ghost" class="text-red-600" @click="emit('delete', r)"><Trash2 class="h-4 w-4" />Delete</Button>
        </div>
        <div v-if="r.can_verify" class="flex gap-2">
          <Button v-if="r.status !== 'pending'" variant="neutral" :loading="saving" @click="setStatus('pending')">Back to review</Button>
          <Button v-if="r.status !== 'disputed' && !disputing" variant="outline" @click="disputing = true">Dispute</Button>
          <Button v-if="r.status !== 'verified'" :loading="saving" @click="setStatus('verified')"><CheckCircle2 class="h-4 w-4" />Verify</Button>
        </div>
      </div>
    </template>
  </SlideOver>
</template>
