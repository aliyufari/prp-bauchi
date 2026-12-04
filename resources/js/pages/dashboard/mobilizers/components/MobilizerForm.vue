<script setup lang="ts">
import FormActions from '@/components/ui/form/FormActions.vue'
import LocationSelect from '@/components/location/LocationSelect.vue'
import Alert from '@/components/ui/Alert.vue'
import AvatarUpload from '@/components/ui/form/AvatarUpload.vue'
import Input from '@/components/ui/form/Input.vue'
import Select from '@/components/ui/form/Select.vue'
import Textarea from '@/components/ui/form/Textarea.vue'
import { useLocationModel } from '@/composables/useLocationModel'

interface FormShape {
  first_name: string; avatar: File | null; middle_name: string | null; last_name: string
  email: string; password?: string; phone: string | null; gender: string | null; occupation: string | null
  target: number | string | null; notes: string | null
  state_id: string | number | null; zone_id: string | number | null; lga_id: string | number | null; ward_id: string | number | null; pu_id: string | number | null
  errors: Record<string, string>; processing: boolean
}

const props = withDefaults(defineProps<{ form: FormShape; submitLabel?: string; avatarUrl?: string | null; passwordOptional?: boolean }>(), {
  submitLabel: 'Save', passwordOptional: false,
})
const emit = defineEmits<{ submit: []; cancel: [] }>()
const location = useLocationModel(() => props.form)
const genderOptions = [{ value: 'male', label: 'Male' }, { value: 'female', label: 'Female' }]
</script>

<template>
  <form class="space-y-6" @submit.prevent="emit('submit')">
    <Alert v-if="Object.keys(form.errors).length" variant="error" title="Please check the form">Some fields need your attention.</Alert>

    <fieldset class="space-y-4">
      <legend class="text-xs font-bold uppercase tracking-wide text-gray-400">Personal information</legend>
      <AvatarUpload v-model="form.avatar" :current-url="avatarUrl" :error="form.errors.avatar" />
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Input v-model="form.first_name" label="First name" :error="form.errors.first_name" />
        <Input v-model="form.middle_name" label="Middle name" :error="form.errors.middle_name" />
        <Input v-model="form.last_name" label="Last name" :error="form.errors.last_name" />
      </div>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Input v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input v-model="form.phone" label="Phone" type="tel" :error="form.errors.phone" />
      </div>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Input v-model="form.password" label="Password" type="password" autocomplete="new-password" :error="form.errors.password" :hint="passwordOptional ? 'Leave blank to keep the current password' : undefined" />
        <Select v-model="form.gender" label="Gender" placeholder="Select gender" :options="genderOptions" :error="form.errors.gender" />
        <Input v-model="form.occupation" label="Occupation" :error="form.errors.occupation" />
      </div>
    </fieldset>

    <fieldset class="space-y-4">
      <legend class="text-xs font-bold uppercase tracking-wide text-gray-400">Mobilization</legend>
      <Input v-model="form.target" label="Quota (supporters to bring in)" type="number" min="0" :error="form.errors.target" />
      <Textarea v-model="form.notes" label="Notes" :rows="3" :error="form.errors.notes" placeholder="Communities, languages, groups this mobilizer can reach…" />
    </fieldset>

    <fieldset class="space-y-4">
      <legend class="text-xs font-bold uppercase tracking-wide text-gray-400">Area of work</legend>
      <LocationSelect v-model="location" :levels="['ward', 'pu']" :errors="form.errors" />
    </fieldset>

    <FormActions :processing="form.processing" :submit-label="submitLabel" @cancel="emit('cancel')" />
  </form>
</template>
