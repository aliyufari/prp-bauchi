<script setup lang="ts">
/**
 * The situation room of one area: where we stand, what needs attention, how effort turns into
 * pledges and pledges into votes, area by area. Used by the admin, coordinator and aspirant dashboards.
 */
import type { Situation } from '@/types/situation'
import { computed } from 'vue'
import ActivitiesPanel from './ActivitiesPanel.vue'
import AttentionList from './AttentionList.vue'
import BreakdownTable from './BreakdownTable.vue'
import StatCard from '@/components/dashboard/StatCard.vue'
import MobilizerBoard from './MobilizerBoard.vue'
import PledgeFunnel from './PledgeFunnel.vue'
import PledgeTrend from './PledgeTrend.vue'
import ResultsPanel from './ResultsPanel.vue'
import SupporterMix from './SupporterMix.vue'

const props = withDefaults(defineProps<{
  situation: Situation
  /** Aspirant view: totals only, no staff lists or staffing columns. */
  compact?: boolean
  officeLabel?: string | null
  links?: { mobilizers?: string | null; activities?: string | null }
}>(), { compact: false, officeLabel: null, links: () => ({}) })

const k = computed(() => props.situation.kpis)
const plural = (n: number, one: string, many: string) => `${n.toLocaleString()} ${n === 1 ? one : many}`
const pctOf = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 1000) / 10 : 0)
const heading = 'text-[11px] font-bold uppercase tracking-wider text-gray-400'
</script>

<template>
  <div class="space-y-6 sm:space-y-8">
    <section class="space-y-3" aria-labelledby="sr-kpis">
      <h3 id="sr-kpis" :class="heading">Where we stand<span v-if="situation.area.name"> · {{ situation.area.name }}</span></h3>
      <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4">
        <StatCard label="Registered voters" :value="k.registered" icon="Users" :subtitle="`${k.pollingUnits.toLocaleString()} polling units`" icon-bg="bg-gray-100" icon-color="text-gray-700" />
        <StatCard label="Pledge target" :value="k.target" icon="Target" :subtitle="`${pctOf(k.target, k.registered)}% of voters`" icon-bg="bg-neutral-100" icon-color="text-red-700" />
        <StatCard label="Pledged" :value="k.pledged" icon="Handshake" :progress="k.pledgedPct" :subtitle="`${k.pledgedPct}% of target`" icon-bg="bg-red-100" icon-color="text-red-700" />
        <StatCard label="Verified" :value="k.verified" icon="BadgeCheck" :progress="k.verifiedPct" :subtitle="`${k.pendingVerification.toLocaleString()} waiting`" icon-bg="bg-neutral-50" icon-color="text-red-900" />
        <StatCard label="Mobilizers" :value="k.mobilizers.total" icon="Megaphone" :subtitle="`${k.mobilizers.active} active · ${k.mobilizers.inactive} quiet`" icon-bg="bg-amber-100" icon-color="text-amber-700" />
        <StatCard label="Agent coverage" :value="k.agentCoveragePct" suffix="%" icon="UserCheck" :progress="k.agentCoveragePct" :subtitle="`${k.puWithAgents.toLocaleString()} of ${k.pollingUnits.toLocaleString()} units`" icon-bg="bg-gray-100" icon-color="text-gray-700" />
        <StatCard label="Activities" :value="k.activitiesThisWeek" icon="Activity" :subtitle="`this week · ${k.activitiesPlanned} planned`" icon-bg="bg-amber-100" icon-color="text-amber-700" />
        <StatCard label="Members" :value="k.members" icon="Users2" :subtitle="plural(k.partyAgents, 'agent', 'agents')" icon-bg="bg-red-100" icon-color="text-red-700" />
      </div>
    </section>

    <section class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
      <AttentionList :items="situation.attention" />
      <PledgeFunnel :steps="situation.funnel" />
      <ResultsPanel :results="situation.results" :polling-units="k.pollingUnits" :office-label="officeLabel" />
    </section>

    <section :class="['grid grid-cols-1 gap-4 sm:gap-6', compact ? '' : 'xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]']">
      <PledgeTrend :trend="situation.trend" />
      <MobilizerBoard v-if="!compact" :rows="situation.mobilizerBoard" :manage-href="links.mobilizers" />
    </section>

    <BreakdownTable :level="situation.breakdown.level" :rows="situation.breakdown.rows" :area-name="situation.area.name" :compact="compact" />

    <section class="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-2">
      <ActivitiesPanel :activities="situation.activities" :effect="situation.activityEffect" :manage-href="links.activities" />
      <SupporterMix :mix="situation.mix" />
    </section>
  </div>
</template>
