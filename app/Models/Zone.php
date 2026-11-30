<?php

namespace App\Models;

use App\Traits\HasUppercaseLocationName;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Zone extends Model
{
    use HasUppercaseLocationName;
    use HasUuids;

    protected $fillable = ['name', 'state_id'];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lgas(): HasMany
    {
        return $this->hasMany(Lga::class);
    }

    public function users(): MorphMany
    {
        return $this->morphMany(User::class, 'location');
    }
}
