/**
 * A fixed colour per party, our party always red, so a party looks the same on every screen,
 * in print, in the image and in Excel (App\Exports\ResultAnalysisWorkbook::color mirrors this).
 */
export const OURS_COLOR = '#991b1b'
export const PARTY_COLORS: Record<string, string> = {
  APC: '#1f2937', PDP: '#2563eb', NNPP: '#059669', ADC: '#d97706', SDP: '#7c3aed',
  LP: '#0891b2', APGA: '#db2777', YPP: '#65a30d', ZLP: '#4b5563', PRP: '#dc2626',
}
const FALLBACK = ['#9ca3af', '#a16207', '#0f766e', '#9333ea', '#6b7280', '#be185d']

export function partyColor(party: string, ours: string): string {
  if (party === ours) return OURS_COLOR
  if (PARTY_COLORS[party]) return PARTY_COLORS[party]
  let h = 0
  for (const c of party) h = (h * 31 + c.charCodeAt(0)) >>> 0
  return FALLBACK[h % FALLBACK.length]
}

export function partyColors(parties: string[], ours: string): Record<string, string> {
  return Object.fromEntries(parties.map((p) => [p, partyColor(p, ours)]))
}

export const fmt = (n: number | null | undefined): string => (Number(n) || 0).toLocaleString()

export const LEVEL_LABEL: Record<string, string> = { state: 'State', zone: 'Senatorial district', lga: 'LGA', ward: 'Ward', pu: 'Polling unit' }
