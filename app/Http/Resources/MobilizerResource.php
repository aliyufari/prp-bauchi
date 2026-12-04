<?php

namespace App\Http\Resources;

use App\Traits\ExposesAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MobilizerResource extends JsonResource
{
    use ExposesAbilities;

    public function toArray(Request $request): array
    {
        $target = (int) ($this->mobilizer?->target ?? 0);
        $pledged = (int) ($this->pledged_headcount ?? 0);

        return [
            'can' => $this->abilities($request, 'mobilizers'),
            'id' => $this->id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_url,
            'status' => $this->is_active ? 'active' : 'inactive',

            'phone' => $this->profile?->phone,
            'gender' => $this->profile?->gender,
            'occupation' => $this->profile?->occupation,
            'education_status' => $this->profile?->education_status,

            'target' => $target,
            // Shown as "Type" on the shared people page.
            'type' => $target > 0 ? 'Quota of '.number_format($target).' supporters' : 'No quota yet',
            'notes' => $this->mobilizer?->notes,
            'supervisor' => $this->mobilizer?->supervisor
                ? trim($this->mobilizer->supervisor->first_name.' '.$this->mobilizer->supervisor->last_name)
                : null,

            // Filled by withSum / withCount in the controller.
            'pledged' => $pledged,
            'verified' => (int) ($this->verified_headcount ?? 0),
            'records' => (int) ($this->records_count ?? 0),
            'progress' => $target > 0 ? (int) min(100, round($pledged / $target * 100)) : null,
            'last_record_at' => $this->last_record_at,

            'state_id' => $this->profile?->state_id,
            'zone_id' => $this->profile?->zone_id,
            'lga_id' => $this->profile?->lga_id,
            'ward_id' => $this->profile?->ward_id,
            'pu_id' => $this->profile?->pu_id,
            'lga' => $this->profile?->lga?->name,
            'ward' => $this->profile?->ward?->name,
            'pu' => $this->profile?->pu?->name,

            'created_at' => $this->created_at?->toISOString(),
            'last_login_at' => $this->last_login_at?->toISOString(),
        ];
    }
}
