<script setup lang="ts">
import PuHeader from '@/components/pu/PuHeader.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/form/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Phone, Save, ShieldHalf, UserRound } from 'lucide-vue-next';

const props = defineProps<{
    pu: { id: string; name: string; code: string; ward: string | null; lga: string | null };
    official: {
        po_name: string;
        po_phone: string;
        apo1_name: string;
        apo1_phone: string;
        apo2_name: string;
        apo2_phone: string;
        security_name: string;
        security_phone: string;
    } | null;
    updatedAt: string | null;
    office: string;
}>();

const form = useForm({
    po_name: props.official?.po_name ?? '',
    po_phone: props.official?.po_phone ?? '',
    apo1_name: props.official?.apo1_name ?? '',
    apo1_phone: props.official?.apo1_phone ?? '',
    apo2_name: props.official?.apo2_name ?? '',
    apo2_phone: props.official?.apo2_phone ?? '',
    security_name: props.official?.security_name ?? '',
    security_phone: props.official?.security_phone ?? '',
});

const submit = () => form.put(route('portal.pus.officials.save', { pu: props.pu.id, office: props.office }), { preserveScroll: true });
</script>

<template>
    <Head title="Polling unit officials" />

    <PuHeader :pu="pu" :office="office" title="Officials" subtitle="Record each official’s name and phone number." />

    <form class="space-y-5 rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm" @submit.prevent="submit">
        <div class="space-y-5">
            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-black text-neutral-900">PO Information</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Input v-model="form.po_name" placeholder="Full name" :icon="UserRound" :error="form.errors.po_name" aria-label="PO full name" required autocomplete="off" />
                    <Input v-model="form.po_phone" placeholder="Phone number" :icon="Phone" :error="form.errors.po_phone" aria-label="PO phone number" required type="tel" autocomplete="tel" />
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-black text-neutral-900">APO1 Information</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Input v-model="form.apo1_name" placeholder="Full name" :icon="UserRound" :error="form.errors.apo1_name" aria-label="APO1 full name" required autocomplete="off" />
                    <Input v-model="form.apo1_phone" placeholder="Phone number" :icon="Phone" :error="form.errors.apo1_phone" aria-label="APO1 phone number" required type="tel" autocomplete="tel" />
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-black text-neutral-900">APO2 Information</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Input v-model="form.apo2_name" placeholder="Full name" :icon="UserRound" :error="form.errors.apo2_name" aria-label="APO2 full name" required autocomplete="off" />
                    <Input v-model="form.apo2_phone" placeholder="Phone number" :icon="Phone" :error="form.errors.apo2_phone" aria-label="APO2 phone number" required type="tel" autocomplete="tel" />
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-black text-neutral-900">Security Information</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Input v-model="form.security_name" placeholder="Full name" :icon="ShieldHalf" :error="form.errors.security_name" aria-label="Security full name" required autocomplete="off" />
                    <Input v-model="form.security_phone" placeholder="Phone number" :icon="Phone" :error="form.errors.security_phone" aria-label="Security phone number" required type="tel" autocomplete="tel" />
                </div>
            </fieldset>
        </div>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button variant="neutral" :href="route('portal.pus.show', { pu: pu.id, office })" class="sm:w-auto" block>Cancel</Button>
            <Button type="submit" :loading="form.processing" block class="sm:w-auto">
                <Save class="h-4 w-4" /> {{ official ? 'Save changes' : 'Save names' }}
            </Button>
        </div>
    </form>
</template>
