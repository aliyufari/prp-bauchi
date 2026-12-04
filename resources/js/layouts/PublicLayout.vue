<script setup lang="ts">
import logoUrl from '@/assets/logo.jpg'
import { Link, usePage } from '@inertiajs/vue3'
import { ArrowRight, Menu, ShieldCheck, X } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

/** Header, menu and footer shared by every page of the public website. */
const page = usePage()
const signedIn = computed(() => Boolean((page.props as any).auth?.user))
const open = ref(false)
watch(() => page.url, () => (open.value = false))

const links = [
  { label: 'Home', href: '/' },
  { label: 'Aspirants', href: '/aspirants' },
  { label: 'About PRP', href: '/about' },
  { label: 'Our Priorities', href: '/priorities' },
  { label: 'Contact', href: '/contact' },
]
const isActive = (href: string) => {
  const path = page.url.split('?')[0]
  return href === '/' ? path === '/' : path === href || path.startsWith(`${href}/`)
}
const year = new Date().getFullYear()
</script>

<template>
  <div class="flex min-h-screen flex-col bg-white text-neutral-900 antialiased selection:bg-red-600 selection:text-white">
    <div class="flex h-1 w-full" aria-hidden="true">
      <span class="flex-1 bg-red-600" /><span class="flex-1 bg-neutral-200" /><span class="flex-1 bg-neutral-950" />
    </div>

    <header class="sticky top-0 z-30 border-b border-neutral-200/80 bg-white/95 backdrop-blur-md">
      <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-3 px-4 py-2 sm:px-6 lg:px-8">
        <Link href="/" class="group flex min-w-0 items-center gap-2.5 focus:outline-none">
          <div class="relative h-10 w-10 shrink-0 overflow-hidden rounded-full border border-neutral-200 bg-white p-0.5 shadow-xs transition group-hover:border-red-600">
            <img v-if="logoUrl" :src="logoUrl" alt="People's Redemption Party logo" class="h-full w-full rounded-full object-cover" />
            <ShieldCheck v-else class="m-2 h-5 w-5 text-red-600" />
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <span class="text-base font-black tracking-wider text-neutral-950">PRP</span>
              <span class="h-3.5 w-px shrink-0 bg-neutral-300" aria-hidden="true" />
              <span class="truncate text-[11px] font-bold tracking-[0.12em] text-red-600 uppercase sm:text-xs sm:tracking-[0.18em]">Bauchi State</span>
            </div>
            <p class="hidden text-[11px] font-medium text-neutral-500 sm:block">People's Redemption Party · Digital Command</p>
          </div>
        </Link>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
          <Link
            v-for="l in links" :key="l.href" :href="l.href"
            class="rounded-lg px-3 py-2 text-sm font-semibold transition"
            :class="isActive(l.href) ? 'bg-red-50 text-red-700' : 'text-neutral-700 hover:text-red-600'"
            :aria-current="isActive(l.href) ? 'page' : undefined"
          >{{ l.label }}</Link>
        </nav>

        <div class="hidden items-center gap-2 sm:flex">
          <Link v-if="signedIn" :href="route('dashboard')" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-neutral-950 px-4 py-2 text-sm font-bold text-white shadow-xs transition hover:bg-red-600">
            Access Dashboard <ArrowRight class="h-4 w-4" />
          </Link>
          <template v-else>
            <Link :href="route('login')" class="rounded-lg px-3 py-2 text-sm font-bold text-neutral-700 transition hover:bg-neutral-100">Sign In</Link>
            <Link :href="route('register')" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white shadow-xs transition hover:bg-red-700">
              Request Access <ArrowRight class="h-4 w-4" />
            </Link>
          </template>
        </div>

        <button
          type="button"
          class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-neutral-200 text-neutral-800 transition hover:bg-neutral-100 lg:hidden"
          :aria-expanded="open" aria-controls="mobile-navigation" :aria-label="open ? 'Close menu' : 'Open menu'"
          @click="open = !open"
        >
          <X v-if="open" class="h-5 w-5" /><Menu v-else class="h-5 w-5" />
        </button>
      </div>

      <div v-if="open" id="mobile-navigation" class="border-t border-neutral-200 bg-white px-4 py-3 shadow-lg lg:hidden">
        <nav class="mx-auto flex max-w-7xl flex-col gap-1" aria-label="Mobile navigation">
          <Link
            v-for="l in links" :key="l.href" :href="l.href"
            class="rounded-lg px-3 py-3 text-sm font-semibold"
            :class="isActive(l.href) ? 'bg-red-50 text-red-700' : 'text-neutral-800 hover:bg-red-50 hover:text-red-700'"
          >{{ l.label }}</Link>
          <div class="mt-2 grid grid-cols-2 gap-2 border-t border-neutral-100 pt-3 sm:hidden">
            <Link v-if="signedIn" :href="route('dashboard')" class="col-span-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-neutral-950 px-4 py-2 text-sm font-bold text-white">
              Access Dashboard <ArrowRight class="h-4 w-4" />
            </Link>
            <template v-else>
              <Link :href="route('login')" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-neutral-200 px-3 py-2 text-sm font-bold text-neutral-800">Sign In</Link>
              <Link :href="route('register')" class="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg bg-red-600 px-3 py-2 text-sm font-bold text-white">Request Access <ArrowRight class="h-4 w-4" /></Link>
            </template>
          </div>
        </nav>
      </div>
    </header>

    <main class="flex-1"><slot /></main>

    <footer class="border-t border-neutral-800 bg-neutral-950 text-neutral-400">
      <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-8 sm:px-6 md:flex-row lg:px-8">
        <div class="flex items-center gap-2.5 text-xs">
          <span class="inline-block h-2 w-2 rounded-full bg-red-600" />
          <p class="font-medium tracking-wide">© {{ year }} People's Redemption Party (PRP) Bauchi State · <span class="font-semibold text-neutral-200">Smart Core ICT Service</span></p>
        </div>
        <nav class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs font-semibold" aria-label="Footer navigation">
          <Link v-for="l in links.slice(1)" :key="l.href" :href="l.href" class="transition-colors hover:text-white">{{ l.label }}</Link>
          <Link :href="route('login')" class="transition-colors hover:text-white">Portal Sign In</Link>
        </nav>
      </div>
    </footer>
  </div>
</template>
