<script setup lang="ts">
import { computed } from 'vue'
import {
  Users, UserCheck, Briefcase, Handshake, Calendar, BarChart3, TrendingUp, TrendingDown,
  MapPin, FileBarChart, UserX, UserPlus, ShieldCheck, Building2, Vote, ClipboardList,
  CheckCircle2, Clock, AlertTriangle, AlertCircle, Users2, Megaphone, Target, Activity, BadgeCheck, CreditCard,
} from 'lucide-vue-next'

const iconMap: Record<string, any> = {
  Users, UserCheck, Briefcase, Handshake, Calendar, BarChart3,
  MapPin, FileBarChart, UserX, UserPlus, ShieldCheck, Building2, Vote, ClipboardList,
  CheckCircle2, Clock, AlertTriangle, AlertCircle, Users2, Megaphone, Target, Activity, BadgeCheck, CreditCard,
}

const props = defineProps<{
  value: number | string | null
  label: string
  icon: string
  growth?: number | string | null
  subtitle?: string
  iconBg?: string
  iconColor?: string
  /** Optional 0–100 progress bar (e.g. pledged against target). */
  progress?: number | null
  /** Shown after the value, e.g. "%". */
  suffix?: string
}>()
const progressWidth = computed(() => `${Math.min(100, Math.max(0, Number(props.progress) || 0))}%`)

const iconComponent = computed(() => iconMap[props.icon] ?? Users)
const cardTone = computed(() => ({
  'bg-red-100': 'bg-rose-50 border-rose-100',
  'bg-neutral-50': 'bg-sky-50 border-sky-100',
  'bg-neutral-100': 'bg-blue-50 border-blue-100',
  'bg-gray-100': 'bg-violet-50 border-violet-100',
  'bg-amber-100': 'bg-amber-50 border-amber-100',
}[props.iconBg ?? ''] ?? 'bg-indigo-50 border-indigo-100'))
/* Whatever the API sends (null, "1,250", undefined) renders as a number instead of crashing the page. */
const formattedValue = computed(() => {
  const n = typeof props.value === 'string' ? Number(props.value.replace(/,/g, '')) : Number(props.value)
  return Number.isFinite(n) ? n.toLocaleString() : '0'
})
const growthValue = computed(() => {
  if (props.growth === undefined || props.growth === null || props.growth === '') return null
  const n = Number(props.growth)
  return Number.isFinite(n) ? Math.round(n * 10) / 10 : null
})
</script>

<template>
  <div
    :class="['relative rounded-xl overflow-hidden border', cardTone, 'hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200 cursor-default shadow-sm w-full min-w-0 flex flex-col gap-1 px-3 pt-2.5 pb-2 min-h-[90px]']"
  >
    <!-- ROW 1: Growth badge right -->
    <div class="flex justify-end">
      <span
        v-if="growthValue !== null"
        :class="[
          'inline-flex items-center gap-0.5 text-[9px] font-bold px-1.5 py-0.5 rounded-full',
          growthValue >= 0 ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-600'
        ]"
      >
        <TrendingUp v-if="growthValue >= 0" class="w-2.5 h-2.5" />
        <TrendingDown v-else class="w-2.5 h-2.5" />
        {{ growthValue >= 0 ? '+' : '' }}{{ growthValue }}%
      </span>
    </div>

    <!-- ROW 2: Label -->
    <p class="text-[10px] font-bold uppercase tracking-wider text-gray-500 leading-tight truncate">
      {{ label }}
    </p>

    <!-- ROW 3: Value + Icon -->
    <div class="flex items-end justify-between mt-auto">
      <div class="min-w-0">
        <p class="text-2xl font-black text-gray-900 leading-none truncate">
          {{ formattedValue }}<span v-if="suffix" class="text-base text-gray-500">{{ suffix }}</span>
        </p>
        <p v-if="subtitle" class="text-[9px] text-gray-400 mt-0.5 truncate font-medium">
          {{ subtitle }}
        </p>
      </div>

      <component
        :is="iconComponent"
        :class="['w-6 h-6 flex-shrink-0 opacity-25 mb-0.5', iconColor]"
      />
    </div>

    <!-- ROW 4: optional progress -->
    <div v-if="progress !== undefined && progress !== null" class="mt-1 h-1 overflow-hidden rounded-full bg-white/80">
      <div class="h-full rounded-full bg-current transition-all" :class="iconColor" :style="{ width: progressWidth }" />
    </div>
  </div>
</template>