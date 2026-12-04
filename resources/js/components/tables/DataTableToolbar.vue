<script setup lang="ts">
import Button from '@/components/ui/Button.vue'
import { computed } from 'vue'
import { Download, Upload, RefreshCw } from 'lucide-vue-next'
import SearchInput from '@/components/shared/SearchInput.vue'

interface Props {
  modelValue: string
  placeholder?: string
  showExport?: boolean
  showImport?: boolean
  showRefresh?: boolean
}
const props = withDefaults(defineProps<Props>(), {
  placeholder: 'Search...',
  showExport: false,
  showImport: false,
  showRefresh: false,
})

const emit = defineEmits<{
  'update:modelValue': [value: string]
  refresh: []
  export: [format: 'csv' | 'xlsx']
  import: []
}>()


const searchValue = computed({ get: () => props.modelValue, set: (value: string) => emit('update:modelValue', value) })
</script>

<template>
  <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="w-full sm:max-w-xs">
      <SearchInput v-model="searchValue" :placeholder="placeholder" aria-label="Search records" />
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <slot name="filters" />
      <Button v-if="showRefresh" variant="neutral" aria-label="Refresh" title="Refresh" @click="emit('refresh')">
        <RefreshCw class="h-4 w-4" />
      </Button>
      <Button v-if="showImport" variant="neutral" @click="emit('import')"><Upload class="h-4 w-4" />Import</Button>
      <Button v-if="showExport" variant="neutral" @click="emit('export', 'xlsx')"><Download class="h-4 w-4" />Export</Button>
      <slot name="actions" />
    </div>
  </div>
</template>
