<script setup lang="ts">
import { downloadFile } from '@/lib/download'
import Button from '@/components/ui/Button.vue';
import { useToast } from '@/composables/useToast'
import ActionDropdown from '@/components/tables/ActionDropdown.vue';
import BulkActions from '@/components/tables/BulkActions.vue';
import DataTable from '@/components/tables/DataTable.vue';
import DataTablePagination from '@/components/tables/DataTablePagination.vue';
import DataTableToolbar from '@/components/tables/DataTableToolbar.vue';
import StatusBadge from '@/components/tables/StatusBadge.vue';
import UserAvatarCell from '@/components/tables/UserAvatarCell.vue';
import ConfirmDialog from '@/components/ui/overlay/ConfirmDialog.vue';
import SlideOver from '@/components/ui/SlideOver.vue';
import { useDataTable } from '@/composables/table/useDataTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { rowActions } from '@/lib/rowActions';
import type { LocationOption } from '@/types/member';
import type {
    SupervisoryAgent,
    SupervisoryAgentFilterOptions,
    SupervisoryAgentStatistics,
    SupervisoryAgentTypeOption,
} from '@/types/supervisory-agent';
import type { DataTableResponse } from '@/types/table';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { columns } from './columns';
import SupervisoryAgentFilters from './components/SupervisoryAgentFilters.vue';
import SupervisoryAgentForm from './components/SupervisoryAgentForm.vue';
import SupervisoryAgentStats from './components/SupervisoryAgentStats.vue';

interface FormOptions {
    states: LocationOption[];
    zones: LocationOption[];
    lgas: LocationOption[];
    wards: LocationOption[];
    pus: LocationOption[];
    types: SupervisoryAgentTypeOption[];
}

interface Props {
    agents: DataTableResponse<SupervisoryAgent>;
    statistics: SupervisoryAgentStatistics;
    filterOptions: SupervisoryAgentFilterOptions;
    formOptions: FormOptions;
    filters: Record<string, string>;
}

const props = withDefaults(defineProps<Props>(), {
    filters: () => ({}),
    filterOptions: () => ({ states: [], zones: [], lgas: [], wards: [], statuses: [], types: [] }),
    formOptions: () => ({ states: [], zones: [], lgas: [], wards: [], pus: [], types: [] }),
});

const table = useDataTable()
const toast = useToast();

table.search.value = props.filters?.search ?? '';
table.filters.value = {
    zone: props.filters?.zone ?? '',
    lga: props.filters?.lga ?? '',
    ward: props.filters?.ward ?? '',
    pu: props.filters?.pu ?? '',
    status: props.filters?.status ?? '',
    type: props.filters?.type ?? '',
};

function exportReport() {
    const params = {
        search: table.search.value || undefined,
        ...table.filters.value,
        sort_by: table.sortBy.value,
        sort_direction: table.sortDirection.value,
    }
    downloadFile(route('supervisory-agents.export', params))
}

function query() {
    router.get(
        route('supervisory-agents.index'),
        {
            search: table.search.value,
            ...table.filters.value,
            sort_by: table.sortBy.value,
            sort_direction: table.sortDirection.value,
            page: table.page.value,
            per_page: table.perPage.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

let debounce: ReturnType<typeof setTimeout>;
watch(table.search, () => {
    clearTimeout(debounce);
    table.page.value = 1;
    debounce = setTimeout(query, 350);
});
watch(
    table.filters,
    () => {
        table.page.value = 1;
        query();
    },
    { deep: true },
);
watch([table.sortBy, table.sortDirection, table.page, table.perPage], query);

/* ---------------------------------------------------------------------- */
/* Create / Edit modal                                                    */
/* ---------------------------------------------------------------------- */
type ModalMode = 'create' | 'edit' | null;
const modalMode = ref<ModalMode>(null);
const editingAgent = ref<SupervisoryAgent | null>(null);

function emptyFormValues() {
    return {
        first_name: '',
        avatar: null as File | null,
        middle_name: '' as string | null,
        last_name: '',
        email: '',
        password: '',
        phone: '' as string | null,
        gender: null as string | null,
        occupation: '' as string | null,
        education_status: '' as string | null,
        application_id: '' as string | null,
        type: '' as string | null,
        agents_supervised: 0 as number,
        state_id: null as number | string | null,
        zone_id: null as number | string | null,
        lga_id: null as number | string | null,
        ward_id: null as number | string | null,
        pu_id: null as number | string | null,
    };
}

const form = useForm(emptyFormValues());

function openCreateModal() {
    editingAgent.value = null;
    form.clearErrors();
    form.defaults(emptyFormValues());
    form.reset();
    modalMode.value = 'create';
}

function openEditModal(row: SupervisoryAgent) {
    editingAgent.value = row;
    form.clearErrors();
    const values = {
        first_name: row.first_name,
        avatar: null,
        middle_name: row.middle_name,
        last_name: row.last_name,
        email: row.email,
        password: '',
        phone: row.phone,
        gender: row.gender,
        occupation: row.occupation,
        education_status: row.education_status,
        application_id: row.agent_no,
        type: row.supervisor_type,
        agents_supervised: row.agents_supervised,
        state_id: row.state_id,
        zone_id: row.zone_id,
        lga_id: row.lga_id,
        ward_id: row.ward_id,
        pu_id: row.pu_id,
    };
    form.defaults(values);
    form.reset();
    Object.assign(form, values);
    modalMode.value = 'edit';
}

function closeModal() {
    modalMode.value = null;
    editingAgent.value = null;
    form.clearErrors();
}

function submitForm() {
    const options = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { closeModal(); toast.success('Changes saved successfully.'); router.reload() },
    };
    if (modalMode.value === 'create') {
        form.transform((data) => data).post(route('supervisory-agents.store'), options);
    } else if (modalMode.value === 'edit' && editingAgent.value) {
        form.transform((data) => ({ ...data, _method: 'patch' })).post(route('supervisory-agents.update', editingAgent.value.id), options);
    }
}

/* ---------------------------------------------------------------------- */
/* Row / bulk actions                                                     */
/* ---------------------------------------------------------------------- */
function viewAgent(row: SupervisoryAgent) {
    router.visit(route('supervisory-agents.show', row.id));
}

function handleRowAction(key: string, row: SupervisoryAgent) {
    if (key === 'view') return viewAgent(row);
    if (key === 'edit') return openEditModal(row);
    if (key === 'assign') return openEditModal(row);
    if (key === 'suspend') {
        const next = row.status !== 'active';
        requestAction(`${next ? 'Reactivate' : 'Suspend'} ${row.first_name} ${row.last_name}?`, next ? 'Reactivate' : 'Suspend', next ? 'primary' : 'danger', () => {
            router.patch(route('managed-users.status', { module: 'supervisory-agents', user: row.id }), { is_active: next }, { preserveScroll: true, onSuccess: () => { toast.success(next ? 'Account reactivated.' : 'Account suspended.'); router.reload() } });
        });
        return;
    }
    if (key === 'delete') {
        requestDelete(`Delete ${row.first_name} ${row.last_name}?`, () => {
            router.delete(route('supervisory-agents.destroy', row.id), { preserveScroll: true, onSuccess: () => { toast.success('Record deleted.'); router.reload() } });
        });
    }
}

function handleBulkAction(key: string) {
    if (key === 'delete') {
        requestDelete(`Delete ${table.selected.value.length} supervisory agents?`, () => {
            router.post(
                route('supervisory-agents.bulk-destroy'),
                { ids: table.selected.value },
                { preserveScroll: true, onSuccess: () => { table.clearSelection(); toast.success('Selected records deleted.'); router.reload() } },
            );
        });
    }
}

function toggleAll() {
    const ids = props.agents.data.map((a) => a.id);
    table.togglePage(ids);
}

const deleteDialog = ref<{ message: string; action: () => void; title?: string; confirmText?: string; variant?: 'danger' | 'primary' } | null>(null);
function requestDelete(message: string, action: () => void) {
    deleteDialog.value = { message, action };
}
function requestAction(message: string, confirmText: string, variant: 'danger' | 'primary', action: () => void) {
    deleteDialog.value = { message, action, title: `${confirmText} account`, confirmText, variant };
}
function confirmDelete() {
    const pending = deleteDialog.value;
    deleteDialog.value = null;
    pending?.action();
}
function closeDeleteDialog() {
    deleteDialog.value = null;
}
</script>

<template>
    <Head title="Supervisory Agents" />
    <AppLayout>
        <div class="space-y-4 sm:space-y-6">
            <!-- Header -->
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-black text-gray-900 sm:text-xl">Supervisory Agents</h2>
                    <p class="mt-1 text-xs font-medium text-gray-500 sm:text-sm">
                        Manage agents supervising party agent deployment across jurisdictions
                    </p>
                </div>
                <Button @click="openCreateModal" class="w-full sm:w-auto">
                    <Plus class="h-4 w-4" />
                    Add Supervisory Agent
                </Button>
            </div>

            <!-- Stats -->
            <SupervisoryAgentStats :statistics="statistics" />

            <!-- Toolbar + filters -->
            <DataTableToolbar
                v-model="table.search.value"
                placeholder="Search by name, email, phone or agent no..."
                show-export
                show-refresh
                @refresh="query"
                @export="exportReport"
            >
                <template #filters>
                    <SupervisoryAgentFilters v-model="table.filters.value" :options="filterOptions" />
                </template>
            </DataTableToolbar>

            <!-- Bulk actions -->
            <BulkActions :selected="table.selected.value" @clear="table.clearSelection" @action="handleBulkAction" />

            <!-- Table -->
            <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
                <div class="min-w-0">
                    <DataTable
                        :columns="columns"
                        :rows="agents.data"
                        :selected="table.selected.value"
                        :sort-by="table.sortBy.value"
                        :sort-direction="table.sortDirection.value"
                        @toggle-selection="table.toggleSelection"
                        @toggle-all="toggleAll"
                        @sort="table.toggleSort"
                    >
                        <template #agent="{ row }">
                            <UserAvatarCell
                                :first-name="row.first_name"
                                :middle-name="row.middle_name"
                                :last-name="row.last_name"
                                :avatar-url="row.avatar_url"
                                :subtitle="row.agent_no"
                            />
                        </template>
                        <template #type="{ row }">
                            <span class="text-sm text-gray-700">{{ row.supervisor_type_label ?? '—' }}</span>
                        </template>
                        <template #supervised="{ row }">
                            <span class="text-sm font-semibold text-gray-700">{{ row.agents_supervised }}</span>
                        </template>
                        <template #location="{ row }">
                            <div class="text-sm text-gray-700">{{ row.lga ?? '—' }} LGA</div>
                            <div class="text-xs text-gray-400">{{ row.ward ?? '—' }} Ward</div>
                        </template>
                        <template #status="{ row }">
                            <StatusBadge :status="row.status" />
                        </template>
                        <template #actions="{ row }">
                            <div class="flex justify-end">
                                <ActionDropdown
                                    :actions="rowActions(row.can, row.can?.update ? [
                                        { key: 'assign', label: 'Assign / change area', icon: 'assign' },
                                        { key: 'suspend', label: row.status === 'active' ? 'Suspend account' : 'Reactivate account', icon: 'suspend', danger: row.status === 'active' },
                                    ] : [])"
                                    @action="(key) => handleRowAction(key, row)"
                                />
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>

            <!-- Pagination -->
            <DataTablePagination
                :current-page="agents.meta.current_page"
                :last-page="agents.meta.last_page"
                :from="agents.meta.from"
                :to="agents.meta.to"
                :per-page="agents.meta.per_page"
                :total="agents.meta.total"
                @update:current-page="table.page.value = $event"
                @update:per-page="table.perPage.value = $event"
            />
        </div>

        <!-- Create / Edit modal -->
        <SlideOver
            :open="modalMode !== null"
            :title="modalMode === 'create' ? 'Add Supervisory Agent' : 'Edit Supervisory Agent'"
            :description="
                modalMode === 'create'
                    ? 'Register a new supervisory agent and their jurisdiction.'
                    : editingAgent
                      ? `Update details for ${editingAgent.first_name} ${editingAgent.last_name}.`
                      : ''
            "
            size="lg"
            side="right"
            @close="closeModal"
        >
            <SupervisoryAgentForm
                v-if="modalMode"
                :avatar-url="editingAgent?.avatar_url"
                :form="form"
                :submit-label="modalMode === 'create' ? 'Create supervisor' : 'Save changes'"
                :password-optional="modalMode === 'edit'"
                :types="formOptions.types"
                @submit="submitForm"
                @cancel="closeModal"
            />
        </SlideOver>
        <ConfirmDialog
            :open="deleteDialog !== null"
            :title="deleteDialog?.title ?? 'Confirm deletion'"
            :description="deleteDialog?.message ?? ''"
            :confirm-text="deleteDialog?.confirmText ?? 'Delete'"
            :variant="deleteDialog?.variant ?? 'danger'"
            @confirm="confirmDelete"
            @cancel="closeDeleteDialog"
            @close="closeDeleteDialog"
        />
    </AppLayout>
</template>
