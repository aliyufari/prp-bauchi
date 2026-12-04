<script setup lang="ts">
import { downloadFile, downloading } from '@/lib/download'
/**
 * Coordinator / supervisory agent / returning officer dashboard: the situation room of their own
 * area only (state, zone, LGA, ward or polling unit), with shortcuts to the tools they manage it with.
 */
import SituationRoom from '@/components/situation/SituationRoom.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useScopeLabel } from '@/composables/useScopeLabel'
import type { Situation } from '@/types/situation'
import Button from '@/components/ui/Button.vue'
import { Activity, ClipboardCheck, Download, MapPin, UserPlus } from 'lucide-vue-next'

const props = defineProps<{
  scope: { level: string | null; name: string | null }
  situation: Situation
  resultStatus: { total: number; verified: number; pending: number; disputed: number }
  can: { mobilizers: boolean; createMobilizer: boolean; mobilization: boolean; verify: boolean; activities: boolean; manageActivities: boolean; results: boolean }
}>()

const { auth } = usePermissions()
const { roleLabel } = useScopeLabel()
</script>

<template>
  <div class="space-y-6 sm:space-y-8">
    <section class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
      <div>
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">Welcome back, {{ auth.user?.first_name }}</h2>
        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs font-medium text-gray-500 sm:text-sm">
          <MapPin class="h-3.5 w-3.5" />{{ roleLabel }}<span v-if="scope.name"> · {{ scope.name }}</span>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <Button v-if="can.createMobilizer" :href="route('mobilizers.index', { create: 1 })"><UserPlus class="h-4 w-4" />Add mobilizer</Button>
        <Button v-if="can.mobilization" variant="neutral" :href="route('mobilization.index', { status: can.verify ? 'pledged' : undefined })">
          <ClipboardCheck class="h-4 w-4" />Verify<span v-if="situation.kpis.pendingVerification" class="rounded-full bg-red-700 px-1.5 text-[11px] text-white">{{ situation.kpis.pendingVerification }}</span>
        </Button>
        <Button v-if="can.activities" variant="neutral" :href="route('activities.index')"><Activity class="h-4 w-4" />Activities</Button>
        <Button variant="neutral" :loading="downloading" @click="downloadFile(route('dashboard.export'))"><Download class="h-4 w-4" />Report</Button>
      </div>
    </section>

    <section v-if="can.results && resultStatus.total" class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border border-gray-100 bg-white px-5 py-3 text-sm shadow-sm">
      <span class="font-bold text-gray-900">Results uploaded: {{ resultStatus.total.toLocaleString() }}</span>
      <span class="flex items-center gap-1.5 text-gray-600"><span class="h-2 w-2 rounded-full bg-neutral-900" />{{ resultStatus.verified.toLocaleString() }} verified</span>
      <span class="flex items-center gap-1.5 text-gray-600"><span class="h-2 w-2 rounded-full bg-neutral-400" />{{ resultStatus.pending.toLocaleString() }} pending</span>
      <span class="flex items-center gap-1.5 text-gray-600"><span class="h-2 w-2 rounded-full bg-red-600" />{{ resultStatus.disputed.toLocaleString() }} disputed</span>
    </section>

    <SituationRoom
      :situation="situation"
      :links="{ mobilizers: can.mobilizers ? route('mobilizers.index') : null, activities: can.activities ? route('activities.index') : null }"
    />
  </div>
</template>
