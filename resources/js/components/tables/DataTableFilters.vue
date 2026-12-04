<script setup lang="ts">
import Button from '@/components/ui/Button.vue';
import SearchSelect from '@/components/ui/form/SearchSelect.vue';
import { onClickOutside } from '@vueuse/core';
import type { SelectOption } from '@/components/ui/form/types';
import axios from 'axios';
import { SlidersHorizontal, X } from 'lucide-vue-next';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';

export interface FilterOption {
    value: string;
    label: string;
}
export interface FilterDef {
    key: string;
    label: string;
    options: FilterOption[];
}

interface Props {
    filters: FilterDef[];
    modelValue: Record<string, string>;
}
const props = defineProps<Props>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, string>] }>();

const locationOrder = ['state', 'zone', 'lga', 'ward', 'pu'] as const;
type LocationFilter = (typeof locationOrder)[number];
const endpoints: Record<LocationFilter, string> = {
    state: 'location-options.states',
    zone: 'location-options.zones',
    lga: 'location-options.lgas',
    ward: 'location-options.wards',
    pu: 'location-options.pus',
};
const locationOptions = reactive<Record<LocationFilter, SelectOption[]>>({ state: [], zone: [], lga: [], ward: [], pu: [] });
const operatingStateId = ref('');
const locationLoading = reactive<Record<LocationFilter, boolean>>({ state: false, zone: false, lga: false, ward: false, pu: false });
const requestVersion = reactive<Record<LocationFilter, number>>({ state: 0, zone: 0, lga: 0, ward: 0, pu: 0 });
const requestError = ref('');
const locationFilters = computed(() => props.filters.filter((filter) => locationOrder.includes(filter.key as LocationFilter)))
// Respect the hierarchy of the location filters actually displayed. If a page
// shows only Ward and Polling Unit, Ward is the root and PU depends on Ward.
const activeLocationOrder = computed(() => locationFilters.value.map((filter) => filter.key as LocationFilter));
const activeCount = computed(() => props.filters.filter((filter) => Boolean(props.modelValue[filter.key])).length);

function isLocation(key: string): key is LocationFilter {
    return locationOrder.includes(key as LocationFilter);
}
function normalizeOptions(payload: unknown): SelectOption[] {
    const rows = Array.isArray(payload)
        ? payload
        : payload && typeof payload === 'object' && 'data' in payload && Array.isArray((payload as { data: unknown }).data)
          ? (payload as { data: unknown[] }).data
          : [];
    return (rows as Array<{ id: string | number; name: string; code?: string | null }>).map((row) => ({
        value: String(row.id),
        label: row.name,
        description: row.code ?? undefined,
    }));
}

async function loadLocation(key: LocationFilter, parentValue?: string) {
    const index = activeLocationOrder.value.indexOf(key);
    const parentKey = index > 0 ? activeLocationOrder.value[index - 1] : null;
    const parentId = parentKey === 'state' ? (parentValue ?? operatingStateId.value) : parentKey ? (parentValue ?? props.modelValue[parentKey] ?? '') : '';
    if (parentKey && !parentId) {
        locationOptions[key] = [];
        locationLoading[key] = false;
        return;
    }

    const version = ++requestVersion[key];
    locationLoading[key] = true;
    requestError.value = '';
    try {
        const parentParam = parentKey ? `${parentKey}_id` : null;
        const { data } = await axios.get(route(endpoints[key]), {
            params: parentParam ? { [parentParam]: parentId } : {},
        });
        if (version === requestVersion[key]) locationOptions[key] = normalizeOptions(data);
    } catch {
        if (version === requestVersion[key]) {
            locationOptions[key] = [];
            requestError.value = `Could not load ${key === 'lga' ? 'LGAs' : `${key[0].toUpperCase()}${key.slice(1)}s`}. Please retry.`;
        }
    } finally {
        if (version === requestVersion[key]) locationLoading[key] = false;
    }
}

async function hydrateLocationFilters() {
    if (!locationFilters.value.length) return;
    await loadLocation('state');
    operatingStateId.value = String(locationOptions.state[0]?.value ?? '');
    for (let index = 0; index < activeLocationOrder.value.length; index++) {
        const key = activeLocationOrder.value[index];
        if (key === 'state') continue;
        const parent = index > 0 ? activeLocationOrder.value[index - 1] : null;
        const parentValue = parent === 'state' ? operatingStateId.value : parent ? props.modelValue[parent] : undefined;
        if (parent && !parentValue) break;
        await loadLocation(key, parentValue);
    }
}

function set(key: string, rawValue: string | number | null) {
    const value = rawValue == null ? '' : String(rawValue);
    const next = { ...props.modelValue, [key]: value };

    if (isLocation(key)) {
        const index = activeLocationOrder.value.indexOf(key);
        for (const child of activeLocationOrder.value.slice(index + 1)) {
            next[child] = '';
            locationOptions[child] = [];
            requestVersion[child]++;
            locationLoading[child] = false;
        }
    }

    emit('update:modelValue', next);
    if (isLocation(key) && value) {
        const child = activeLocationOrder.value[activeLocationOrder.value.indexOf(key) + 1];
        if (child && locationFilters.value.some((filter) => filter.key === child)) void loadLocation(child, value);
    }
}

function clearAll() {
    const cleared = { ...props.modelValue };
    props.filters.forEach((filter) => {
        cleared[filter.key] = '';
    });
    activeLocationOrder.value.forEach((key) => {
        locationOptions[key] = [];
        requestVersion[key]++;
        locationLoading[key] = false;
    });
    emit('update:modelValue', cleared);
    if (locationFilters.value.length) void nextTick(hydrateLocationFilters);
}

/* Filters live behind one button so the toolbar stays light; the badge shows how many are on. */
const open = ref(false);
const root = ref<HTMLElement | null>(null);
onClickOutside(root, () => (open.value = false));

watch(() => props.filters.map((filter) => filter.key).join('|'), hydrateLocationFilters);
onMounted(hydrateLocationFilters);
</script>

<template>
    <div v-if="filters.length" ref="root" class="relative">
        <Button variant="neutral" :aria-expanded="open" aria-haspopup="dialog" @click="open = !open">
            <SlidersHorizontal class="h-4 w-4" />
            Filters
            <span v-if="activeCount" class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-red-700 px-1.5 text-[11px] font-bold text-white">{{ activeCount }}</span>
        </Button>

        <div
            v-if="open"
            role="dialog"
            aria-label="Table filters"
            class="absolute right-0 z-40 mt-2 w-[min(20rem,calc(100vw-2rem))] space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xl"
        >
            <template v-for="filter in filters" :key="filter.key">
                <SearchSelect
                    v-if="isLocation(filter.key)"
                    :label="filter.label"
                    :model-value="modelValue[filter.key] || null"
                    :options="locationOptions[filter.key]"
                    :placeholder="locationLoading[filter.key] ? 'Loading…' : 'All'"
                    :search-placeholder="`Search ${filter.label.toLowerCase()}…`"
                    :empty-text="`No ${filter.label.toLowerCase()} found`"
                    :disabled="
                        locationLoading[filter.key] ||
                        (activeLocationOrder.indexOf(filter.key as LocationFilter) > 0 && !modelValue[activeLocationOrder[activeLocationOrder.indexOf(filter.key as LocationFilter) - 1]])
                    "
                    @update:model-value="set(filter.key, $event)"
                />
                <SearchSelect
                    v-else
                    :label="filter.label"
                    :model-value="modelValue[filter.key] || null"
                    :options="filter.options"
                    placeholder="All"
                    :search-placeholder="`Search ${filter.label.toLowerCase()}…`"
                    @update:model-value="set(filter.key, $event)"
                />
            </template>

            <p v-if="requestError" class="text-xs text-red-600" role="alert">
                {{ requestError }} <button type="button" class="font-semibold underline" @click="hydrateLocationFilters">Retry</button>
            </p>

            <div class="flex justify-between gap-2 border-t border-gray-100 pt-3">
                <Button variant="ghost" size="sm" :disabled="!activeCount" @click="clearAll"><X class="h-3.5 w-3.5" />Clear</Button>
                <Button size="sm" @click="open = false">Done</Button>
            </div>
        </div>
    </div>
</template>
