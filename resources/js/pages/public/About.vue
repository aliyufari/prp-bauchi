<script setup lang="ts">
import PageHero from '@/components/public/PageHero.vue'
import { Head } from '@inertiajs/vue3'
import { Building2, Landmark, MapPin, Scale, Sprout, Users, Vote } from 'lucide-vue-next'
import { computed } from 'vue'

const props = defineProps<{ coverage: { lgas: number; wards: number; pus: number; voters: number } }>()

const values = [
  { icon: Scale, title: 'Justice', desc: 'Fair treatment for every community and every citizen, and leaders who answer to the people they serve.' },
  { icon: Users, title: 'Unity', desc: 'One Bauchi: members, volunteers and leaders working together across every ward and local government.' },
  { icon: Sprout, title: 'Progress', desc: 'Practical, people-centred development that reaches the grassroots, not only the state capital.' },
]

const structure = computed(() => [
  { icon: Landmark, label: 'State', value: 'Bauchi', note: 'State executive and campaign council' },
  { icon: Building2, label: 'Senatorial districts', value: '3', note: 'Bauchi Central, North and South' },
  { icon: MapPin, label: 'Local governments', value: (props.coverage.lgas || 20).toLocaleString(), note: 'LGA coordinators' },
  { icon: Users, label: 'Wards', value: props.coverage.wards ? props.coverage.wards.toLocaleString() : '—', note: 'Ward coordinators and agents' },
  { icon: Vote, label: 'Polling units', value: props.coverage.pus ? props.coverage.pus.toLocaleString() : '—', note: 'Polling-unit agents on election day' },
])
</script>

<template>
  <Head title="About PRP – Bauchi State" />

  <PageHero eyebrow="About the Party" title="A people-centred movement for responsible leadership." />

  <section class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto grid max-w-7xl gap-10 md:grid-cols-2">
      <div class="space-y-4 text-base leading-relaxed text-neutral-600">
        <p>
          The <strong class="font-semibold text-neutral-900">People's Redemption Party</strong> was founded in 1978 under Mallam Aminu Kano and
          carries his tradition of standing with ordinary people, the talakawa.
        </p>
        <p>
          The party is committed to democratic participation, accountable public service and stronger communities. In Bauchi State it is
          organised from the state executive down to every ward and polling unit.
        </p>
        <p>This portal supports that work: coordination, member engagement and transparent grassroots operations.</p>
      </div>
      <div class="rounded-2xl bg-neutral-950 p-8 text-white">
        <p class="text-xs font-bold tracking-[0.2em] text-red-400 uppercase">Our motto</p>
        <p class="mt-3 text-3xl leading-tight font-black">Justice, Unity <span class="text-red-500">&amp; Progress.</span></p>
        <dl class="mt-8 grid grid-cols-2 gap-6 border-t border-neutral-800 pt-6">
          <div><dt class="text-[11px] font-bold tracking-wider text-neutral-400 uppercase">Registered voters</dt><dd class="mt-1 text-2xl font-black">{{ coverage.voters ? coverage.voters.toLocaleString() : '—' }}</dd></div>
          <div><dt class="text-[11px] font-bold tracking-wider text-neutral-400 uppercase">Polling units</dt><dd class="mt-1 text-2xl font-black">{{ coverage.pus ? coverage.pus.toLocaleString() : '—' }}</dd></div>
        </dl>
      </div>
    </div>
  </section>

  <section class="border-t border-neutral-200/80 bg-neutral-50 px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto max-w-7xl">
      <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">What we stand for</p>
      <div class="mt-6 grid gap-6 md:grid-cols-3">
        <article v-for="v in values" :key="v.title" class="rounded-2xl border border-neutral-200 bg-white p-7 shadow-2xs">
          <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-red-600 text-white"><component :is="v.icon" class="h-5 w-5" /></div>
          <h2 class="mt-5 text-lg font-bold text-neutral-950">{{ v.title }}</h2>
          <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ v.desc }}</p>
        </article>
      </div>
    </div>
  </section>

  <section class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto max-w-7xl">
      <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">How we are organised</p>
      <h2 class="mt-2 text-2xl font-black tracking-tight text-neutral-950 sm:text-3xl">From the state to every polling unit</h2>
      <ol class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <li v-for="(s, i) in structure" :key="s.label" class="relative rounded-2xl border border-neutral-200 p-5">
          <span class="absolute top-4 right-4 text-xs font-black text-neutral-300">0{{ i + 1 }}</span>
          <component :is="s.icon" class="h-5 w-5 text-red-600" />
          <p class="mt-4 text-2xl font-black text-neutral-950">{{ s.value }}</p>
          <p class="text-sm font-bold text-neutral-800">{{ s.label }}</p>
          <p class="mt-1 text-xs text-neutral-500">{{ s.note }}</p>
        </li>
      </ol>
    </div>
  </section>
</template>
