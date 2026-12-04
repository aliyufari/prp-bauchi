<script setup lang="ts">
import Button from '@/components/ui/Button.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import ProfileOverview from '@/components/profile/ProfileOverview.vue'
import { KeyRound, LogOut, Pencil, Users2 } from 'lucide-vue-next'
import { computed } from 'vue'

defineProps<{
  me: {
    name: string; application_id: string | null; location: Record<string, string>
    email: string | null; phone: string | null; gender: string | null
    occupation: string | null; education: string | null; avatar_url: string | null
    last_login_at: string | null; last_login_ip: string | null; last_login_browser: string | null; last_login_device: string | null
  }
  team: { id: string; name: string } | null
}>()

const page = usePage()
const readOnlyIdentity = computed(() => (page.props as any).auth?.roles?.some((r: string) => ['party_agent', 'super_party_agent', 'coordinator', 'supervisory_agent', 'returning_officer', 'stakeholder', 'campaign_team_member'].includes(r)) ?? false)
</script>

<template>
  <Head title="My profile" />

  <ProfileOverview :me="me" />

  <section v-if="team" class="rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm">
    <h2 class="flex items-center gap-2 text-sm font-black text-neutral-900"><Users2 class="h-4 w-4 text-red-600" />My team</h2>
    <p class="mt-2 text-sm font-medium text-neutral-800">{{ team.name }}</p>
  </section>

  <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
    <Button v-if="!readOnlyIdentity" variant="neutral" size="lg" block :href="route('profile.edit')">
      <Pencil class="h-4 w-4 text-red-600" />Edit my details
    </Button>
    <Button variant="neutral" size="lg" block :href="route('password.edit')">
      <KeyRound class="h-4 w-4 text-red-600" />Change password
    </Button>
    <Button variant="outline" size="lg" block @click="router.post(route('logout'))">
      <LogOut class="h-4 w-4" />Log out
    </Button>
  </div>
</template>
