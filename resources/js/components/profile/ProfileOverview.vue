<script setup lang="ts">
/** The signed-in user's details: picture, role, contact, location and recent access. Shared by the portal and the dashboard. */
import UserAvatar from '@/components/ui/UserAvatar.vue'
import { useScopeLabel } from '@/composables/useScopeLabel'
import { MapPin, ShieldCheck } from 'lucide-vue-next'

export interface ProfileMe {
  name: string; application_id: string | null; location: Record<string, string>
  email: string | null; phone: string | null; gender: string | null
  occupation: string | null; education: string | null; avatar_url: string | null
  last_login_at: string | null; last_login_ip: string | null; last_login_browser: string | null; last_login_device: string | null
}

defineProps<{ me: ProfileMe }>()

const { roleLabel } = useScopeLabel()
const LABEL: Record<string, string> = { state: 'State', zone: 'Zone', lga: 'LGA', ward: 'Ward', pu: 'Polling unit' }
const cap = (v: string | null) => (v ? v.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : null)
const dt = 'text-[11px] font-semibold uppercase tracking-wide text-neutral-400'
const dd = 'font-medium text-neutral-900'
</script>

<template>
  <div class="space-y-4">
    <section class="overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-sm">
      <div class="h-20 bg-gradient-to-r from-red-600 to-red-800" />
      <div class="px-5 pb-5">
        <div class="-mt-10 flex items-start gap-4">
          <span class="h-20 w-20 shrink-0 rounded-full border-4 border-white shadow"><UserAvatar :src="me.avatar_url" :alt="me.name" rounded="full" /></span>
          <div class="min-w-0 pt-12">
            <h1 class="truncate text-lg font-black text-neutral-900">{{ me.name }}</h1>
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">{{ roleLabel }}</p>
          </div>
        </div>

        <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
          <div v-if="me.application_id"><dt :class="dt">Member ID</dt><dd :class="dd">{{ me.application_id }}</dd></div>
          <div v-if="me.email"><dt :class="dt">Email</dt><dd :class="[dd, 'break-all']">{{ me.email }}</dd></div>
          <div v-if="me.phone"><dt :class="dt">Phone</dt><dd :class="dd">{{ me.phone }}</dd></div>
          <div v-if="me.gender"><dt :class="dt">Gender</dt><dd :class="dd">{{ cap(me.gender) }}</dd></div>
          <div v-if="me.occupation"><dt :class="dt">Occupation</dt><dd :class="dd">{{ cap(me.occupation) }}</dd></div>
          <div v-if="me.education"><dt :class="dt">Education</dt><dd :class="dd">{{ cap(me.education) }}</dd></div>
        </dl>
      </div>
    </section>

    <section class="rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm">
      <h2 class="flex items-center gap-2 text-sm font-black text-neutral-900"><MapPin class="h-4 w-4 text-red-600" />My area</h2>
      <dl v-if="Object.keys(me.location).length" class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <div v-for="(name, level) in me.location" :key="level"><dt :class="dt">{{ LABEL[level] ?? level }}</dt><dd :class="dd">{{ name }}</dd></div>
      </dl>
      <p v-else class="mt-2 text-sm text-neutral-500">No area assigned yet.</p>
    </section>

    <section class="rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm">
      <h2 class="flex items-center gap-2 text-sm font-black text-neutral-900"><ShieldCheck class="h-4 w-4 text-red-600" />Last sign-in</h2>
      <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div><dt :class="dt">When</dt><dd :class="dd">{{ me.last_login_at ? new Date(me.last_login_at).toLocaleString() : '—' }}</dd></div>
        <div><dt :class="dt">IP address</dt><dd :class="dd">{{ me.last_login_ip || '—' }}</dd></div>
        <div><dt :class="dt">Browser</dt><dd :class="dd">{{ me.last_login_browser || '—' }}</dd></div>
        <div><dt :class="dt">Device</dt><dd :class="dd">{{ me.last_login_device || '—' }}</dd></div>
      </dl>
    </section>
  </div>
</template>
