<?php

namespace App\Http\Resources;

use App\Support\ElectionOffices;
use App\Support\ResultTally;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResultResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $partyVotes = array_filter(array_map('intval', $this->party_votes ?? []));
        arsort($partyVotes);
        $lead = ResultTally::leaderOf($partyVotes);
        $leadingParty = $lead['tie'] ? 'TIE' : $lead['party'];
        $leadingVotes = $lead['votes'];

        // Registered voters come from the polling-unit register, as in the analysis.
        $registered = (int) ($this->pu?->registered_voters ?: $this->registered_voters);
        $sheets = $this->relationLoaded('pu') && $this->pu?->relationLoaded('submissions')
            ? count($this->pu->submissions->firstWhere('office', $this->office)?->sheets ?? [])
            : null;
        $checks = ResultTally::checks($registered, (int) $this->accredited_voters, (int) $this->total_valid_votes, (int) $this->rejected_votes,
            (string) $this->status?->value, $sheets === null || $sheets > 0 || (bool) $this->result_sheet_url);

        $user = $request->user();

        return [
            'id' => $this->id,
            'election_id' => $this->election_id,
            'election_name' => $this->election?->name,
            'pu_id' => $this->pu_id,
            'pu' => $this->pu?->name,
            'pu_code' => $this->pu?->code,
            'ward' => $this->ward?->name,
            'lga' => $this->lga?->name,
            'zone' => $this->zone?->name,
            'state' => $this->state?->name,

            'office' => $this->office?->value,
            'office_label' => $this->office ? ElectionOffices::labelFor($this->office->value) : null,
            'date' => $this->date?->toDateString(),

            'registered_voters' => $registered,
            'turnout' => ResultTally::pct((int) $this->accredited_voters, $registered),
            'checks' => array_values(array_diff($checks, ['disputed'])),
            'accredited_voters' => $this->accredited_voters,
            'rejected_votes' => $this->rejected_votes,
            'party_votes' => $partyVotes,
            'total_valid_votes' => $this->total_valid_votes,

            'leading_party' => $leadingParty,
            'leading_votes' => $leadingVotes,

            'status' => $this->status?->value,
            'status_label' => $this->status ? ucfirst(strtolower($this->status->value)) : null,
            'result_sheet_url' => $this->result_sheet_url,
            'remarks' => $this->remarks,

            'uploaded_by' => $this->uploaded_by,
            'uploaded_by_name' => $this->uploader ? trim("{$this->uploader->first_name} {$this->uploader->last_name}") : null,
            'verified_by_name' => $this->verifier ? trim("{$this->verifier->first_name} {$this->verifier->last_name}") : null,
            'verified_at' => $this->verified_at?->toISOString(),

            'can_edit' => $user ? $user->can('update', $this->resource) : false,
            'can_verify' => $user ? $user->can('verify', $this->resource) : false,

            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
