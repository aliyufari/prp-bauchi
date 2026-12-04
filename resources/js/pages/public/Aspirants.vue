<script setup lang="ts">
import governorImage from '@/assets/images/governor-aspirant.jpeg'
import PageHero from '@/components/public/PageHero.vue'
import { Head } from '@inertiajs/vue3'
import { MapPin } from 'lucide-vue-next'
import { computed } from 'vue'

interface Aspirant {
  id: string; name: string; title: string | null; office: string | null; office_label: string
  constituency: string | null; vision: string | null; mission: string | null; photo: string | null
}
const props = defineProps<{ aspirants: Aspirant[] }>()

const TICKET = ['governor', 'deputy_governor']
const GROUPS: { key: string; label: string; offices: string[] }[] = [
  { key: 'senate', label: 'Senate', offices: ['senate'] },
  { key: 'reps', label: 'House of Representatives', offices: ['house_of_reps'] },
  { key: 'assembly', label: 'State House of Assembly', offices: ['house_of_assembly'] },
  { key: 'lg', label: 'Local Government', offices: ['chairman', 'vice_chairman', 'councillor'] },
  { key: 'other', label: 'Other offices', offices: ['president', 'vice_president', 'other'] },
]

const ticket = computed(() => props.aspirants.filter((a) => TICKET.includes(a.office ?? '')))
const groups = computed(() => GROUPS.map((g) => ({ ...g, people: props.aspirants.filter((a) => g.offices.includes(a.office ?? '')) })).filter((g) => g.people.length))
// The bundled portrait belongs to the governorship aspirant: use it only for the first governor without a photo.
const firstGovernor = computed(() => props.aspirants.find((a) => a.office === 'governor')?.id)
const photoOf = (a: Aspirant) => a.photo ?? (a.id === firstGovernor.value ? governorImage : null)
const initials = (name: string) => name.split(' ').filter(Boolean).slice(0, 2).map((n) => n[0]).join('').toUpperCase()
const display = (a: Aspirant) => (a.title && !a.name.includes(a.title) ? `${a.title} ${a.name}` : a.name)
</script>

<template>
  <Head title="Our Aspirants – PRP Bauchi State" />

  <PageHero eyebrow="Our Aspirants" title="The PRP team for Bauchi State" lead="The people carrying the party's flag at the polls, from the governorship ticket to the National and State Assemblies." />

  <!-- Governorship ticket -->
  <section v-if="ticket.length" class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto max-w-7xl">
      <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">Governorship ticket</p>
      <div class="mt-6 grid gap-6 md:grid-cols-2">
        <article v-for="a in ticket" :key="a.id" class="overflow-hidden rounded-2xl border border-neutral-200 bg-neutral-900 shadow-xl">
          <div class="relative aspect-[4/3] w-full overflow-hidden bg-neutral-800">
            <img v-if="photoOf(a)" :src="photoOf(a)!" :alt="a.name" class="h-full w-full object-cover object-top" />
            <div v-else class="flex h-full w-full items-center justify-center text-6xl font-black text-neutral-600">{{ initials(a.name) }}</div>
            <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-neutral-950 via-neutral-950/80 to-transparent p-6 pt-20">
              <div class="flex items-center gap-2">
                <span class="h-0.5 w-6 bg-red-500" />
                <span class="text-[11px] font-bold tracking-[0.2em] text-red-400 uppercase">{{ a.office_label }}</span>
              </div>
              <h2 class="mt-1.5 text-2xl font-black tracking-tight text-white">{{ display(a) }}</h2>
            </div>
          </div>
          <p v-if="a.vision" class="bg-neutral-950 px-6 py-5 text-sm leading-relaxed text-neutral-300">{{ a.vision }}</p>
        </article>
      </div>
    </div>
  </section>

  <!-- Everyone else, by office -->
  <section v-for="(g, i) in groups" :key="g.key" class="px-4 py-14 sm:px-6 lg:px-8" :class="i % 2 === 0 ? 'border-t border-neutral-200/80 bg-neutral-50' : 'bg-white'">
    <div class="mx-auto max-w-7xl">
      <div class="flex items-end justify-between gap-4">
        <h2 class="text-2xl font-black tracking-tight text-neutral-950">{{ g.label }}</h2>
        <span class="text-sm font-semibold text-neutral-500">{{ g.people.length }} {{ g.people.length === 1 ? 'aspirant' : 'aspirants' }}</span>
      </div>
      <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        <article v-for="a in g.people" :key="a.id" class="flex gap-4 rounded-2xl border border-neutral-200 bg-white p-5 shadow-2xs transition hover:-translate-y-0.5 hover:shadow-md">
          <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-neutral-100">
            <img v-if="photoOf(a)" :src="photoOf(a)!" :alt="a.name" class="h-full w-full object-cover object-top" loading="lazy" />
            <div v-else class="flex h-full w-full items-center justify-center text-xl font-black text-neutral-400">{{ initials(a.name) }}</div>
          </div>
          <div class="min-w-0">
            <p class="text-[11px] font-bold tracking-[0.16em] text-red-600 uppercase">{{ a.office_label }}</p>
            <h3 class="mt-1 font-black text-neutral-950">{{ display(a) }}</h3>
            <p v-if="a.constituency" class="mt-1 flex items-center gap-1 text-xs font-medium text-neutral-500"><MapPin class="h-3.5 w-3.5 shrink-0" />{{ a.constituency }}</p>
            <p v-if="a.vision" class="mt-2 line-clamp-3 text-sm text-neutral-600">{{ a.vision }}</p>
          </div>
        </article>
      </div>
    </div>
  </section>

  <section v-if="!aspirants.length" class="px-4 py-20 text-center sm:px-6 lg:px-8">
    <p class="text-lg font-bold text-neutral-900">Aspirants will be announced soon.</p>
  </section>
</template>
