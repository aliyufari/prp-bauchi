<script setup lang="ts">
import PageHero from '@/components/public/PageHero.vue'
import { Head } from '@inertiajs/vue3'
import { BarChart3, CheckCircle2, MapPin, Users } from 'lucide-vue-next'

const pillars = [
  {
    icon: Users, tag: '01 · Registry', title: 'Member Management',
    desc: 'Structured, deduplicated directory of registered party faithfuls across every ward and polling unit.',
    points: ['One record per member, no duplicates', 'Every member placed in their ward and polling unit', 'Mobilizers record and follow up supporters'],
  },
  {
    icon: MapPin, tag: '02 · Field Ops', title: 'Coverage of all 20 LGAs',
    desc: 'Coordinator reporting and agent deployment tracking across all 20 local government areas.',
    points: ['Coordinators see their own area only', 'Agents for every polling unit', 'Campaign activities planned and tracked by ward'],
  },
  {
    icon: BarChart3, tag: '03 · Audit Trail', title: 'Election Data Integrity',
    desc: 'Transparent result collation, timestamped submissions and multi-tier verification.',
    points: ['Result-sheet photo and counting video from each unit', 'Every result checked before it is counted', 'Collation from polling unit to ward, LGA and state'],
  },
]
</script>

<template>
  <Head title="Our Priorities – PRP Bauchi State" />

  <PageHero eyebrow="Our Priorities" title="Built for grassroots accountability" lead="Every ward coordinator, polling-unit agent and state stakeholder works from one shared, trusted source of information." />

  <section class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-6 lg:grid-cols-3">
      <article v-for="p in pillars" :key="p.title" class="group flex flex-col rounded-2xl border border-neutral-200 bg-white p-7 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:border-neutral-300 hover:shadow-md">
        <div class="flex items-center justify-between">
          <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-neutral-950 text-white transition-colors group-hover:bg-red-600"><component :is="p.icon" class="h-5 w-5" /></div>
          <span class="text-[11px] font-bold tracking-widest text-neutral-400 uppercase">{{ p.tag }}</span>
        </div>
        <h2 class="mt-6 text-lg font-bold text-neutral-950">{{ p.title }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ p.desc }}</p>
        <ul class="mt-5 space-y-2 border-t border-neutral-100 pt-5">
          <li v-for="pt in p.points" :key="pt" class="flex items-start gap-2 text-sm text-neutral-700"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-red-600" />{{ pt }}</li>
        </ul>
      </article>
    </div>
  </section>

  <section class="border-t border-neutral-200/80 bg-neutral-950 px-4 py-16 text-center sm:px-6 lg:px-8">
    <p class="mx-auto max-w-3xl text-xl leading-relaxed font-bold text-white sm:text-2xl">
      “Our commitment is to a Bauchi State built on justice, transparency, and grassroots progress — powered by the people, for the people.”
    </p>
    <p class="mt-5 text-xs font-bold tracking-[0.2em] text-red-400 uppercase">PRP Governorship Aspirant · Bauchi State</p>
  </section>
</template>
