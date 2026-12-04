<script setup lang="ts">
import ProfileOverview, { type ProfileMe } from '@/components/profile/ProfileOverview.vue'
import Button from '@/components/ui/Button.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { Head } from '@inertiajs/vue3'
import { KeyRound, Pencil } from 'lucide-vue-next'

defineProps<{ me: ProfileMe; canEdit: boolean }>()
</script>

<template>
  <Head title="My profile" />
  <AppLayout>
    <div class="mx-auto max-w-3xl space-y-4">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg font-black text-gray-900 sm:text-xl">My profile</h2>
        <div class="flex gap-2">
          <Button v-if="canEdit" variant="neutral" :href="route('profile.edit')"><Pencil class="h-4 w-4" />Edit</Button>
          <Button variant="neutral" :href="route('password.edit')"><KeyRound class="h-4 w-4" />Password</Button>
        </div>
      </div>
      <ProfileOverview :me="me" />
      <p v-if="!canEdit" class="text-center text-xs text-gray-400">Your details are managed by an administrator.</p>
    </div>
  </AppLayout>
</template>
