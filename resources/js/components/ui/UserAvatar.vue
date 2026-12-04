<script setup lang="ts">
/**
 * The signed-in user's picture everywhere (top bar, portal header). Falls back to a person
 * placeholder when there is no picture or it cannot be loaded.
 */
import { UserRound } from 'lucide-vue-next'
import { ref, watch } from 'vue'

const props = withDefaults(defineProps<{ src?: string | null; alt?: string; rounded?: 'lg' | 'full' }>(), { src: null, alt: '', rounded: 'lg' })

const failed = ref(false)
watch(() => props.src, () => { failed.value = false })
</script>

<template>
  <span :class="['inline-flex h-full w-full shrink-0 items-center justify-center overflow-hidden bg-neutral-200', rounded === 'full' ? 'rounded-full' : 'rounded-lg']">
    <img v-if="src && !failed" :src="src" :alt="alt" class="h-full w-full object-cover" @error="failed = true" />
    <UserRound v-else class="h-3/5 w-3/5 text-neutral-500" aria-hidden="true" />
  </span>
</template>
