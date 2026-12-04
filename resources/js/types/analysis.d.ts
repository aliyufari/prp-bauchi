/** Shapes produced by App\Support\ResultTally (result analysis). */

export interface TallyParty { party: string; votes: number; share: number; ours: boolean }

export interface TallyRow {
  id: string; name: string; code: string | null
  pus: number; received: number; counted: number; reported_pct: number
  registered: number; accredited: number; turnout: number; valid: number; rejected: number
  leader: string | null; leader_votes: number; leader_share: number; runner_up: string | null; margin: number; tie: boolean
  ours_votes: number; ours_share: number
  top: Record<string, number>; shares: Record<string, number>
  flags: number; status: 'verified' | 'pending' | 'disputed' | 'missing' | null; result_id: string | null
}

export interface TallyFlag {
  type: string; label: string; severity: 'critical' | 'warning'
  pu_id: string; pu: string; code: string; ward: string; lga: string; result_id: string; status: string
}

export interface AreaRef { level: string; id: string; name: string | null; child?: string | null }

export interface TallyReport {
  meta: {
    election: { id: string; name: string; type: string | null; date: string | null }
    office: string; office_label: string; basis: 'received' | 'verified'; basis_label: string
    area: AreaRef; trail: AreaRef[]; group: 'lga' | 'ward' | 'pu' | null; our_party: string; generated_at: string
  }
  summary: {
    pus_total: number; registered_total: number; received: number; counted: number
    verified: number; pending: number; disputed: number
    registered_counted: number; accredited: number; valid: number; rejected: number
    reported_pct: number; turnout: number; cast: number; rejected_pct: number; outstanding: number
    complete: boolean; flags: number; warnings: number
  }
  parties: TallyParty[]
  top_parties: string[]
  leader: {
    party: string; votes: number; share: number; runner_up: string | null; runner_up_votes: number
    margin: number; margin_pct: number; tie: boolean; decided: boolean
  } | null
  ours: { party: string; votes: number; share: number; rank: number | null; gap: number; leading: boolean }
  spread: { lgas: number; required: number; parties: { party: string; lgas: number; met: boolean; ours: boolean }[] } | null
  rows: TallyRow[]
  flags: TallyFlag[]
  flag_counts: Record<string, number>
  timeline: { hour: string; received: number; total: number }[]
}
