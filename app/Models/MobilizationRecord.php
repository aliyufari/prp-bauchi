<?php

namespace App\Models;

use App\Enums\AgeGroup;
use App\Enums\PledgeKind;
use App\Enums\PledgeStatus;
use App\Traits\HasJurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supporter (or group of supporters) a mobilizer brought in, at a polling unit. */
class MobilizationRecord extends Model
{
    use HasUuids, HasJurisdiction;

    protected $fillable = [
        'mobilizer_id', 'activity_id',
        'state_id', 'zone_id', 'lga_id', 'ward_id', 'pu_id',
        'kind', 'full_name', 'phone', 'gender', 'age_group', 'has_pvc', 'headcount',
        'status', 'verified_by', 'verified_at', 'note',
    ];

    protected function casts(): array
    {
        return [
            'kind' => PledgeKind::class,
            'status' => PledgeStatus::class,
            'age_group' => AgeGroup::class,
            'has_pvc' => 'boolean',
            'headcount' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    /** Store Nigerian numbers one way (0803...), so duplicates are caught however they were typed. */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $v) => self::normalizePhone($v));
    }

    public static function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '234') && strlen($digits) === 13) {
            $digits = '0'.substr($digits, 3);
        }

        return $digits;
    }

    /** Records that count towards targets (everything except rejected). */
    public function scopeCounted(Builder $q): Builder
    {
        return $q->whereIn($this->qualifyColumn('status'), PledgeStatus::counted());
    }

    public function mobilizer(): BelongsTo { return $this->belongsTo(User::class, 'mobilizer_id'); }
    public function activity(): BelongsTo { return $this->belongsTo(CampaignActivity::class, 'activity_id'); }
    public function pu(): BelongsTo { return $this->belongsTo(Pu::class); }
    public function ward(): BelongsTo { return $this->belongsTo(Ward::class); }
    public function lga(): BelongsTo { return $this->belongsTo(Lga::class); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
}
