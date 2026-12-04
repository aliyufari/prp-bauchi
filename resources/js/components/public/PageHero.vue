<script setup lang="ts">
import banner from '@/assets/elections.jpg'

/** The heading band at the top of each inner page of the public website. */
defineProps<{ eyebrow: string; title: string; lead?: string }>()
</script>

<template>
  <section class="relative isolate overflow-hidden border-b border-neutral-200/80 bg-neutral-50">
    <div class="pointer-events-none absolute inset-0 -z-10 bg-cover bg-center opacity-[0.035] grayscale" :style="{ backgroundImage: `url(${banner})` }" aria-hidden="true" />
    <div class="pointer-events-none absolute -top-40 right-0 -z-10 h-[28rem] w-[28rem] rounded-full bg-red-600/[0.06] blur-3xl" aria-hidden="true" />
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
      <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">{{ eyebrow }}</p>
      <h1 class="mt-3 max-w-3xl text-3xl leading-tight font-black tracking-tight text-neutral-950 sm:text-4xl lg:text-5xl">{{ title }}</h1>
      <p v-if="lead" class="mt-4 max-w-2xl text-base leading-relaxed text-neutral-600 sm:text-lg">{{ lead }}</p>
      <slot />
    </div>
  </section>
</template>
