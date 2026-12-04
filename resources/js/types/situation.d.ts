/** Payload of App\Support\SituationReport (shared by admin, coordinator and aspirant dashboards). */
export interface SituationKpis {
  registered: number
  pollingUnits: number
  target: number
  pledged: number
  pledgedThisWeek: number
  pledgedPct: number
  verified: number
  verifiedPct: number
  pendingVerification: number
  withPvc: number
  mobilizers: { total: number; active: number; inactive: number; quota: number }
  members: number
  partyAgents: number
  coordinators: number
  puWithAgents: number
  agentCoveragePct: number
  activitiesPlanned: number
  activitiesHeldLast30: number
  activitiesThisWeek: number
}

export interface BreakdownRow {
  id: string
  name: string
  registered: number
  target: number
  pollingUnits: number
  pledged: number
  verified: number
  pending: number
  pledgedPct: number
  gap: number
  mobilizers: number
  agents: number
  members: number
  agentCoveragePct: number
  activities: number
  reportedPus: number
  ourVotes: number
  leader: string | null
  conversionPct: number | null
}

export interface ActivityItem {
  id: string
  title: string
  type: string | null
  status: string | null
  startsAt: string | null
  place: string | null
  venue: string | null
  expected: number | null
  attended: number | null
  pledges: number
}

export interface MobilizerRow {
  id: string
  name: string
  place: string | null
  target: number
  pledged: number
  verified: number
  rejected: number
  records: number
  progress: number | null
  lastActivityAt: string | null
  inactive: boolean
  suspended: boolean
}

export interface Situation {
  area: { level: string; id: string; name: string | null; child: string | null }
  office: string | null
  generatedAt: string
  kpis: SituationKpis
  funnel: { key: string; label: string; value: number }[]
  trend: { labels: string[]; pledged: number[]; verified: number[]; activities: number[] }
  mix: { gender: Record<string, number>; age: Record<string, number>; pvc: { yes: number; no: number; unknown: number } }
  mobilizerBoard: MobilizerRow[]
  activities: { upcoming: ActivityItem[]; recent: ActivityItem[]; counts: { planned: number; heldLast30: number; thisWeek: number } }
  activityEffect: { type: string; events: number; pledges: number; perEvent: number }[]
  results: {
    office: string | null
    ourParty: string
    reportedPus: number
    status: Record<string, number>
    accredited: number
    totalVotes: number
    ourVotes: number
    ourShare: number
    leader: string | null
    parties: { party: string; votes: number }[]
  }
  breakdown: { level: string | null; rows: BreakdownRow[] }
  attention: { level: 'high' | 'medium' | 'info'; title: string; detail: string }[]
}
