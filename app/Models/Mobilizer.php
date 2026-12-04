<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Profile row of a user with the "mobilizers" role. Their area lives on user_profiles (ward or PU). */
class Mobilizer extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'supervisor_id', 'target', 'notes'];

    protected function casts(): array
    {
        return ['target' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
