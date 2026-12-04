<script setup lang="ts">
import PageHero from '@/components/public/PageHero.vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import { ArrowRight, Clock, Mail, MapPin, MessageCircle, Phone } from 'lucide-vue-next'
import { computed } from 'vue'

/** Details come from config/site.php (SITE_ADDRESS, SITE_PHONE, ... in .env); empty ones are hidden. */
const props = defineProps<{ contact: { address?: string; phone?: string; email?: string; whatsapp?: string; hours?: string } }>()
const signedIn = computed(() => Boolean((usePage().props as any).auth?.user))

const items = computed(() => [
  props.contact.address && { icon: MapPin, label: 'Party secretariat', value: props.contact.address, href: null },
  props.contact.phone && { icon: Phone, label: 'Phone', value: props.contact.phone, href: `tel:${props.contact.phone.replace(/\s+/g, '')}` },
  props.contact.whatsapp && { icon: MessageCircle, label: 'WhatsApp', value: props.contact.whatsapp, href: `https://wa.me/${props.contact.whatsapp.replace(/\D+/g, '')}` },
  props.contact.email && { icon: Mail, label: 'Email', value: props.contact.email, href: `mailto:${props.contact.email}` },
  props.contact.hours && { icon: Clock, label: 'Office hours', value: props.contact.hours, href: null },
].filter(Boolean) as { icon: any; label: string; value: string; href: string | null }[])
</script>

<template>
  <Head title="Contact – PRP Bauchi State" />

  <PageHero eyebrow="Contact" title="Get in touch with PRP Bauchi" lead="Reach the party secretariat, or join the movement through the portal." />

  <section class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto grid max-w-7xl gap-8 lg:grid-cols-[1.2fr_1fr]">
      <div>
        <div v-if="items.length" class="grid gap-4 sm:grid-cols-2">
          <component
            :is="i.href ? 'a' : 'div'" v-for="i in items" :key="i.label" :href="i.href ?? undefined"
            :target="i.href?.startsWith('http') ? '_blank' : undefined" rel="noopener"
            class="flex gap-4 rounded-2xl border border-neutral-200 p-5 transition" :class="i.href && 'hover:border-red-300 hover:bg-red-50/40'"
          >
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-600"><component :is="i.icon" class="h-5 w-5" /></div>
            <div class="min-w-0">
              <p class="text-xs font-bold tracking-wider text-neutral-500 uppercase">{{ i.label }}</p>
              <p class="mt-1 font-semibold break-words whitespace-pre-line text-neutral-900">{{ i.value }}</p>
            </div>
          </component>
        </div>
        <div v-else class="rounded-2xl border border-dashed border-neutral-300 p-8 text-neutral-600">
          The party secretariat's contact details will be published here soon. Members and field teams can reach their coordinators through the portal.
        </div>
      </div>

      <aside class="rounded-2xl bg-neutral-950 p-8 text-white">
        <p class="text-xs font-bold tracking-[0.2em] text-red-400 uppercase">{{ signedIn ? 'Welcome back' : 'Join the movement' }}</p>
        <h2 class="mt-3 text-2xl font-black">{{ signedIn ? 'Continue to your dashboard' : 'Become part of the PRP team' }}</h2>
        <p class="mt-3 text-sm leading-relaxed text-neutral-300">
          {{ signedIn ? 'Your coordinators, tasks and reports are waiting.' : 'Request access to register as a member or volunteer. Coordinators and party agents sign in with the account given to them.' }}
        </p>
        <div class="mt-6 flex flex-wrap gap-3">
          <Link v-if="signedIn" :href="route('dashboard')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-red-600 px-5 py-3 text-sm font-bold text-white hover:bg-red-700">Go to Dashboard <ArrowRight class="h-4 w-4" /></Link>
          <template v-else>
            <Link :href="route('register')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-red-600 px-5 py-3 text-sm font-bold text-white hover:bg-red-700">Request Access <ArrowRight class="h-4 w-4" /></Link>
            <Link :href="route('login')" class="inline-flex min-h-11 items-center rounded-xl border border-neutral-700 px-5 py-3 text-sm font-bold text-white hover:bg-neutral-800">Sign In</Link>
          </template>
        </div>
      </aside>
    </div>
  </section>
</template>
