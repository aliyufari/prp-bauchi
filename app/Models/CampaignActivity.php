<?php

namespace App\Models;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Support\Jurisdiction;
use App\Support\LocationChain;
use App\Traits\HasJurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A rally, town hall, door-to-door day... held somewhere on the map.
 * Mobilization records can point at the activity that produced them, which is how the
 * dashboards tell which activities actually bring supporters in.
 */
class CampaignActivity extends Model
{
    use HasUuids, HasJurisdiction;

    protected $fillable = [
        'title', 'type', 'status', 'starts_at', 'ends_at', 'venue',
        'state_id', 'zone_id', 'lga_id', 'ward_id', 'pu_id',
        'expected_attendance', 'actual_attendance', 'notes', 'organizer_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'status' => ActivityStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expected_attendance' => 'integer',
            'actual_attendance' => 'integer',
        ];
    }

    /**
     * Activities a field user can take part in: those inside his own area, plus broader ones
     * held for an area that contains him (an LGA rally is relevant to every ward of that LGA).
     */
    public function scopeReachableBy(Builder $q, User $user): Builder
    {
        $j = Jurisdiction::for($user);

        if ($j->unrestricted) {
            return $q;
        }
        if (! $j->hasAccess()) {
            return $q->whereRaw('1 = 0');
        }

        $chain = $j->lockedIds(); // ['state_id' => .., 'zone_id' => .., ..., own level]

        return $q->where(function (Builder $w) use ($j, $chain) {
            $w->where($this->qualifyColumn($j->column()), $j->id);

            foreach ($chain as $column => $id) {
                if ($column === $j->column()) {
                    continue;
                }
                $child = LocationChain::childOf(str_replace('_id', '', $column));
                $w->orWhere(fn (Builder $o) => $o->where($this->qualifyColumn($column), $id)
                    ->whereNull($this->qualifyColumn("{$child}_id")));
            }
        });
    }

    public function lga(): BelongsTo { return $this->belongsTo(Lga::class); }
    public function ward(): BelongsTo { return $this->belongsTo(Ward::class); }
    public function pu(): BelongsTo { return $this->belongsTo(Pu::class); }
    public function organizer(): BelongsTo { return $this->belongsTo(User::class, 'organizer_id'); }

    public function records(): HasMany
    {
        return $this->hasMany(MobilizationRecord::class, 'activity_id');
    }

    /** Most specific place name for display. */
    public function placeName(): ?string
    {
        return $this->pu?->name ?? $this->ward?->name ?? $this->lga?->name;
    }
}
