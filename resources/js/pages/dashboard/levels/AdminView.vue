<script setup lang="ts">
import { downloadFile, downloading } from '@/lib/download'
/**
 * Admin dashboard: the situation room for the whole state, or for the LGA / ward picked in the
 * filters, plus membership, agent deployment and the governorship candidate.
 */
import AgentDeployment from '@/components/dashboard/AgentDeployment.vue'
import GovernorshipAspirant from '@/components/dashboard/GovernorshipAspirant.vue'
import MembershipChart from '@/components/dashboard/MembershipChart.vue'
import SituationRoom from '@/components/situation/SituationRoom.vue'
import Button from '@/components/ui/Button.vue'
import SearchSelect from '@/components/ui/form/SearchSelect.vue'
import type { SelectOption } from '@/components/ui/form/types'
import { usePermissions } from '@/composables/usePermissions'
import type { Situation } from '@/types/situation'
import { router } from '@inertiajs/vue3'
import { Download, MapPin } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

const props = defineProps<{
  situation: Situation
  membershipByLga: { lga: string; count: number }[]
  agentDeployment: any
  aspirant: any
  lgas: { id: string; name: string }[]
  wards: { id: string; name: string; lga_id: string }[]
  selectedLga: string
  selectedWard: string
  /** Filters that make sense below the admin's own area (state admin: LGA + ward; LGA admin: ward). */
  filterLevels: ('lga' | 'ward')[]
  /** Area of an admin who does not cover the whole state. */
  scope: { level: string; name: string | null } | null
}>()

const { auth } = usePermissions()
const selectedLga = ref<string | null>(props.selectedLga || null)
const selectedWard = ref<string | null>(props.selectedWard || null)

const lgaOptions = computed<SelectOption[]>(() => props.lgas.map((l) => ({ value: l.id, label: l.name })))
const wardOptions = computed<SelectOption[]>(() => props.wards.filter((w) => !selectedLga.value || w.lga_id === selectedLga.value).map((w) => ({ value: w.id, label: w.name })))

watch(selectedLga, (lga) => {
  if (selectedWard.value && !props.wards.some((w) => w.id === selectedWard.value && (!lga || w.lga_id === lga))) selectedWard.value = null
}, { flush: 'sync' })
watch([selectedLga, selectedWard], ([lga, ward]) => {
  router.get(route('dashboard'), { lga: lga || undefined, ward: ward || undefined }, { preserveState: true, preserveScroll: true, replace: true })
})

const reportHref = computed(() => route('dashboard.export', { lga: selectedLga.value || undefined, ward: selectedWard.value || undefined }))
const cell = 'min-w-0 [&>*]:h-full'
</script>

<template>
  <div class="space-y-6 sm:space-y-8">
    <section class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
      <div>
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Welcome back, {{ auth.user?.first_name }}</h2>
        <p v-if="scope" class="mt-1 flex items-center gap-1.5 text-sm font-medium text-gray-500"><MapPin class="h-3.5 w-3.5" />{{ scope.name }}</p>
      </div>
      <div class="grid grid-cols-1 gap-2 sm:flex sm:items-center">
        <SearchSelect v-if="filterLevels.includes('lga')" v-model="selectedLga" :options="lgaOptions" placeholder="All LGAs" search-placeholder="Search LGAs…" class="w-full sm:w-52" />
        <SearchSelect v-if="filterLevels.includes('ward')" v-model="selectedWard" :options="wardOptions" placeholder="All wards" search-placeholder="Search wards…" class="w-full sm:w-52" />
        <Button :loading="downloading" @click="downloadFile(reportHref)"><Download class="h-4 w-4" />Report</Button>
      </div>
    </section>

    <SituationRoom :situation="situation" :links="{ mobilizers: route('mobilizers.index'), activities: route('activities.index') }" />

    <section class="grid grid-cols-1 items-stretch gap-4 sm:gap-6 xl:grid-cols-3">
      <div :class="cell"><MembershipChart :data="membershipByLga" /></div>
      <div :class="cell"><AgentDeployment :deployment="agentDeployment" /></div>
      <div :class="cell"><GovernorshipAspirant :aspirant="aspirant" /></div>
    </section>
  </div>
</template>
