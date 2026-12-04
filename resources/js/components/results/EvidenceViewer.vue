<script setup lang="ts">
import { ChevronLeft, ChevronRight, ExternalLink, ImageOff, Maximize2, Video, X } from 'lucide-vue-next'
import { onBeforeUnmount, ref, watch } from 'vue'

/**
 * Result-sheet photos and the counting video, shown so they can actually be read:
 * the whole sheet is visible (never cropped), thumbnails switch pages, and a click opens it
 * full screen at its real size for zooming in on figures.
 */
const props = defineProps<{ sheets: { name: string; url: string }[]; video?: { name?: string | null; url: string } | null }>()

const index = ref(0)
const full = ref(false)
const zoom = ref(false)
const failed = ref<Record<number, boolean>>({})
watch(() => props.sheets, () => { index.value = 0; failed.value = {} })

const step = (d: number) => { index.value = (index.value + d + props.sheets.length) % props.sheets.length; zoom.value = false }
function onKey(e: KeyboardEvent) {
  if (!full.value) return
  if (e.key === 'Escape') full.value = false
  if (e.key === 'ArrowRight') step(1)
  if (e.key === 'ArrowLeft') step(-1)
}
window.addEventListener('keydown', onKey)
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="space-y-3">
    <div v-if="sheets.length" class="overflow-hidden rounded-xl border border-gray-200 bg-gray-900">
      <div class="relative flex h-[380px] items-center justify-center">
        <img
          v-if="!failed[index]" :key="sheets[index].url" :src="sheets[index].url" :alt="sheets[index].name"
          class="max-h-full max-w-full cursor-zoom-in object-contain" @click="full = true" @error="failed[index] = true"
        />
        <p v-else class="flex flex-col items-center gap-2 text-sm text-gray-400"><ImageOff class="h-6 w-6" />This photo could not be loaded.</p>
        <button v-if="sheets.length > 1" type="button" class="nav left-2" aria-label="Previous photo" @click="step(-1)"><ChevronLeft class="h-5 w-5" /></button>
        <button v-if="sheets.length > 1" type="button" class="nav right-2" aria-label="Next photo" @click="step(1)"><ChevronRight class="h-5 w-5" /></button>
        <div class="absolute top-2 right-2 flex gap-1.5">
          <button type="button" class="tool" title="Full screen" @click="full = true"><Maximize2 class="h-4 w-4" /></button>
          <a :href="sheets[index].url" target="_blank" rel="noopener" class="tool" title="Open in a new tab"><ExternalLink class="h-4 w-4" /></a>
        </div>
        <span class="absolute bottom-2 left-2 rounded-md bg-black/60 px-2 py-0.5 text-[11px] font-semibold text-white">Sheet {{ index + 1 }} of {{ sheets.length }}</span>
      </div>
      <div v-if="sheets.length > 1" class="flex gap-2 overflow-x-auto bg-gray-800 p-2">
        <button
          v-for="(s, i) in sheets" :key="s.url" type="button"
          class="h-14 w-11 shrink-0 overflow-hidden rounded-md border-2 bg-gray-900 transition"
          :class="i === index ? 'border-white' : 'border-transparent opacity-60 hover:opacity-100'"
          @click="index = i; zoom = false"
        ><img :src="s.url" :alt="s.name" loading="lazy" class="h-full w-full object-cover" /></button>
      </div>
    </div>
    <p v-else class="flex items-center gap-2 rounded-xl border border-dashed border-gray-300 p-4 text-sm text-gray-500"><ImageOff class="h-4 w-4" />No result-sheet photo uploaded.</p>

    <div v-if="video" class="overflow-hidden rounded-xl border border-gray-200 bg-black">
      <video :src="video.url" controls playsinline preload="metadata" class="aspect-video w-full" />
      <p class="flex items-center gap-2 bg-gray-900 px-3 py-2 text-xs font-medium text-gray-300"><Video class="h-3.5 w-3.5" />{{ video.name || 'Counting video' }}</p>
    </div>

    <Teleport to="body">
      <div v-if="full && sheets.length" class="fixed inset-0 z-[80] flex flex-col bg-black/95" @click.self="full = false">
        <div class="flex items-center justify-between px-4 py-3 text-sm text-white">
          <span class="font-semibold">{{ sheets[index].name }} · {{ index + 1 }}/{{ sheets.length }}</span>
          <div class="flex items-center gap-2">
            <button type="button" class="rounded-lg bg-white/10 px-3 py-1.5 font-semibold hover:bg-white/20" @click="zoom = !zoom">{{ zoom ? 'Fit to screen' : 'Actual size' }}</button>
            <button type="button" class="rounded-lg bg-white/10 p-1.5 hover:bg-white/20" aria-label="Close" @click="full = false"><X class="h-5 w-5" /></button>
          </div>
        </div>
        <div class="relative min-h-0 flex-1 overflow-auto" :class="zoom ? '' : 'flex items-center justify-center'">
          <img :src="sheets[index].url" :alt="sheets[index].name" :class="zoom ? 'max-w-none cursor-zoom-out' : 'max-h-full max-w-full cursor-zoom-in object-contain'" @click="zoom = !zoom" />
        </div>
        <template v-if="sheets.length > 1">
          <button type="button" class="nav left-4" aria-label="Previous photo" @click="step(-1)"><ChevronLeft class="h-6 w-6" /></button>
          <button type="button" class="nav right-4" aria-label="Next photo" @click="step(1)"><ChevronRight class="h-6 w-6" /></button>
        </template>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.nav { position: absolute; top: 50%; transform: translateY(-50%); display: flex; height: 2.25rem; width: 2.25rem; align-items: center; justify-content: center; border-radius: 9999px; background: rgb(0 0 0 / 0.55); color: #fff; }
.nav:hover { background: rgb(0 0 0 / 0.8); }
.tool { display: flex; height: 2rem; width: 2rem; align-items: center; justify-content: center; border-radius: 0.5rem; background: rgb(0 0 0 / 0.55); color: #fff; }
.tool:hover { background: rgb(0 0 0 / 0.8); }
</style>
