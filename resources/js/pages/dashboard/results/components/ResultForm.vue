<script setup lang="ts">
import FormActions from '@/components/ui/form/FormActions.vue';
import LocationCascade from '@/components/location/LocationCascade.vue';
import Alert from '@/components/ui/Alert.vue';
import Input from '@/components/ui/form/Input.vue';
import SearchSelect from '@/components/ui/form/SearchSelect.vue';
import Textarea from '@/components/ui/form/Textarea.vue';
import { useLocationModel } from '@/composables/useLocationModel';
import type { LocationApiOption, LocationLevel } from '@/types/location';
import type { ElectionOption, LocationOption, OfficeOption, PartyOption } from '@/types/result';
import { computed, watch } from 'vue';

interface FormShape {
    state_id: string | null;
    zone_id: string | null;
    lga_id: string | null;
    ward_id: string | null;
    pu_id: string | null;
    election_id: string | null;
    office: string | null;
    registered_voters: number;
    accredited_voters: number;
    rejected_votes: number;
    party_votes: Record<string, number>;
    result_sheet_url: string | null;
    remarks: string | null;
    errors: Record<string, string>;
    processing: boolean;
}

interface Props {
    form: FormShape;
    submitLabel?: string;
    elections?: ElectionOption[];
    offices?: OfficeOption[];
    officeGroups?: Record<string, string[]>;
    parties?: PartyOption[];
    states?: LocationOption[];
}
const props = withDefaults(defineProps<Props>(), {
    submitLabel: 'Save',
    elections: () => [],
    offices: () => [],
    officeGroups: () => ({}),
    parties: () => [],
    states: () => [],
});

const emit = defineEmits<{ submit: []; cancel: [] }>();

const location = useLocationModel(() => props.form);

function handleLocationSelected(payload: { level: LocationLevel; option: LocationApiOption | null }) {
    if (payload.level === 'pu' && payload.option?.registered_voters != null) {
        props.form.registered_voters = Number(payload.option.registered_voters);
    }
}

const totalValidVotes = computed(() => Object.values(props.form.party_votes || {}).reduce((sum, v) => sum + (Number(v) || 0), 0));
const cast = computed(() => totalValidVotes.value + (Number(props.form.rejected_votes) || 0));
/** Live checks, the same ones the analysis runs, so mistakes are caught while typing. */
const warnings = computed(() => {
    const out: string[] = [];
    const accredited = Number(props.form.accredited_voters) || 0;
    const registered = Number(props.form.registered_voters) || 0;
    if (cast.value > accredited) out.push(`Votes cast (${cast.value.toLocaleString()}) are more than accredited voters (${accredited.toLocaleString()}).`);
    if (registered > 0 && accredited > registered) out.push(`Accredited voters (${accredited.toLocaleString()}) are more than the register (${registered.toLocaleString()}).`);
    return out;
});
const availableOffices = computed(() => {
    const election = props.elections.find((item) => item.value === props.form.election_id);
    const allowed = election?.type ? props.officeGroups[election.type] ?? [] : props.offices.map((item) => item.value);
    return props.offices.filter((item) => allowed.includes(item.value));
});

watch(() => props.form.election_id, () => {
    if (!availableOffices.value.some((item) => item.value === props.form.office)) {
        props.form.office = availableOffices.value[0]?.value ?? null;
    }
});
</script>

<template>
    <form @submit.prevent="emit('submit')" class="space-y-6">
        <Alert v-if="Object.keys(form.errors).length" variant="error" title="Please check the form">
            Some fields need your attention. Review the highlighted fields below before submitting again.
        </Alert>
        <fieldset class="space-y-4">
            <legend class="text-xs font-bold tracking-wide text-gray-400 uppercase">Polling unit location</legend>
            <LocationCascade v-model="location" up-to="pu" :errors="form.errors" @selected="handleLocationSelected" />
        </fieldset>

        <fieldset class="space-y-4">
            <legend class="text-xs font-bold tracking-wide text-gray-400 uppercase">Election details</legend>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <SearchSelect
                        v-model="form.election_id"
                        :options="elections"
                        label="Election"
                        placeholder="Select election"
                        search-placeholder="Search election…"
                        :error="form.errors.election_id"
                    />
                </div>
                <div>
                    <SearchSelect
                        v-model="form.office"
                        :options="availableOffices"
                        label="Office"
                        placeholder="Select office"
                        search-placeholder="Search office…"
                        :error="form.errors.office"
                    />
                </div>

            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <Input
                        v-model.number="form.registered_voters"
                        label="Registered voters"
                        type="number"
                        placeholder="Enter a number"
                        min="0"
                        :error="form.errors.registered_voters"
                    />
                </div>
                <div>
                    <Input
                        v-model.number="form.accredited_voters"
                        label="Accredited voters"
                        type="number"
                        placeholder="Enter a number"
                        min="0"
                        :error="form.errors.accredited_voters"
                    />
                </div>
                <div>
                    <Input
                        v-model.number="form.rejected_votes"
                        label="Rejected votes"
                        type="number"
                        placeholder="Enter a number"
                        min="0"
                        :error="form.errors.rejected_votes"
                    />
                </div>
            </div>
        </fieldset>

        <fieldset class="space-y-4">
            <legend class="text-xs font-bold tracking-wide text-gray-400 uppercase">
                Votes by party
                <span class="ml-2 font-normal text-gray-400 normal-case">Total valid: {{ totalValidVotes.toLocaleString() }}</span>
            </legend>

            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                <div v-for="party in parties" :key="party.value">
                    <Input v-model.number="form.party_votes[party.value]" :label="party.label" type="number" placeholder="Enter votes" min="0" />
                </div>
            </div>
            <p v-if="form.errors.party_votes" class="text-xs text-red-600">{{ form.errors.party_votes }}</p>
            <Alert v-for="w in warnings" :key="w" variant="warning">{{ w }}</Alert>
        </fieldset>

        <fieldset class="space-y-4">
            <legend class="text-xs font-bold tracking-wide text-gray-400 uppercase">Supporting information</legend>

            <div>
                <Input
                    v-model="form.result_sheet_url"
                    label="Result sheet URL"
                    type="text"
                    placeholder="Link to scanned result sheet (optional)"
                    :error="form.errors.result_sheet_url"
                />
            </div>

            <div>
                <Textarea v-model="form.remarks" label="Remarks" :rows="2" placeholder="Enter remarks" :error="form.errors.remarks" />
            </div>
        </fieldset>

        <FormActions :processing="form.processing" :submit-label="submitLabel" @cancel="emit('cancel')" />
    </form>
</template>
