<script setup lang="ts">
import Button from '@/components/ui/Button.vue'
import { Head, router } from '@inertiajs/vue3'
import { Pencil } from 'lucide-vue-next'
import SlideOver from '@/components/ui/SlideOver.vue'
import MemberDetails from './components/MemberDetails.vue'
import type { Member } from '@/types/member'

interface Props {
  member: Member | null 
}
const props = defineProps<Props>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

function close() {
  emit('close')
}

function edit() {
  if (props.member) {
    router.visit(route('members.edit', props.member.id))
  }
}
</script>

<template>
  <Head title="Member Details" v-if="member" />
  <SlideOver title="Member Details" size="md" side="right" @close="close">
    
    <MemberDetails v-if="member" :member="member" />

    <template #footer>
      <div class="flex items-center justify-end gap-3">
        <Button variant="neutral" @click="close">
          Close
        </Button>
        <Button :disabled="!member" @click="edit">
          <Pencil class="h-3.5 w-3.5" />
          Edit member
        </Button>
      </div>
    </template>
  </SlideOver>
</template>