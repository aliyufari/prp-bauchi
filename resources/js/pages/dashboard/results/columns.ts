import type { Column } from '@/components/tables/DataTable.vue'

export const columns: Column[] = [
  { key: 'pu', label: 'Polling unit', slot: 'pu', minWidth: '13rem' },
  { key: 'location', label: 'Ward / LGA', slot: 'location' },
  { key: 'turnout', label: 'Turnout', slot: 'turnout', hideOnTablet: true },
  { key: 'votes', label: 'Valid votes', sortable: true, sortKey: 'total_valid_votes', slot: 'votes' },
  { key: 'leading', label: 'Leading', slot: 'leading' },
  { key: 'checks', label: 'Checks', slot: 'checks' },
  { key: 'status', label: 'Status', slot: 'status' },
  { key: 'actions', label: '', slot: 'actions', class: 'text-right' },
]
