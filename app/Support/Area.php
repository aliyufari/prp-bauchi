<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A node of the location tree (state, zone, LGA, ward or polling unit) that a dashboard reports on.
 *
 *   admin       -> the operating state
 *   coordinator -> his jurisdiction (state/zone/LGA/ward/PU)
 *   aspirant    -> his constituency (state for governor, zone for senate, ...)
 *
 * Every number on a dashboard is computed "inside" one Area, so a user can only ever see
 * figures for the part of the map he was given.
 */
final class Area
{
    public function __construct(public readonly string $level, public readonly string $id) {}

    public static function state(): ?self
    {
        $id = LocationChain::bauchiStateId();

        return $id ? new self('state', $id) : null;
    }

    /** The area a user is allowed to see on his dashboard, or null for none. */
    public static function forUser(User $user): ?self
    {
        return match (Access::dashboardFor($user)) {
            Access::ADMIN => self::fromJurisdiction(Jurisdiction::for($user)), // super admin: state
            Access::ASPIRANT => self::forAspirant($user),
            default => self::fromJurisdiction(Jurisdiction::for($user)),
        };
    }

    public static function fromJurisdiction(Jurisdiction $j): ?self
    {
        if ($j->unrestricted) {
            return self::state();
        }

        return $j->level && $j->id ? new self($j->level, $j->id) : null;
    }

    /** The constituency's most specific place, limited to the operating state. */
    public static function forAspirant(User $user): ?self
    {
        if (! $user->hasRole(Role::ASPIRANT->value)) {
            return null;
        }

        $c = $user->aspirant?->constituency;
        $stateId = LocationChain::bauchiStateId();

        if (! $c || ! $stateId || $c->state_id !== $stateId) {
            return null;
        }

        foreach (['ward', 'lga', 'zone'] as $level) {
            if ($c->{"{$level}_id"}) {
                return new self($level, $c->{"{$level}_id"});
            }
        }

        return new self('state', $stateId);
    }

    /**
     * The user's own area, optionally narrowed to an LGA or ward picked in the dashboard filters.
     * A filter outside the user's area is a 404, never a wider view.
     */
    public static function narrowedFor(User $user, ?string $lgaId, ?string $wardId): self
    {
        $base = self::forUser($user);
        abort_unless($base, 403, 'No area has been assigned to your account yet.');

        $order = array_flip(LocationChain::LEVELS); // state=0 ... pu=4
        $inside = fn (string $level, string $id) => $order[$level] > $order[$base->level]
            && LocationChain::within($level, $base->level, $base->id)->where('id', $id)->exists();

        if ($wardId) {
            abort_unless($inside('ward', $wardId), 404);
            abort_if($lgaId && ! DB::table('wards')->where('id', $wardId)->where('lga_id', $lgaId)->exists(), 404);

            return new self('ward', $wardId);
        }

        if ($lgaId) {
            abort_unless($inside('lga', $lgaId), 404);

            return new self('lga', $lgaId);
        }

        return $base;
    }

    /** Which dashboard filters make sense below this area. */
    public function filterLevels(): array
    {
        return match ($this->level) {
            'state', 'zone' => ['lga', 'ward'],
            'lga' => ['ward'],
            default => [],
        };
    }

    public function column(): string
    {
        return "{$this->level}_id";
    }

    public function name(): ?string
    {
        return LocationChain::name($this->level, $this->id);
    }

    public function childLevel(): ?string
    {
        return LocationChain::childOf($this->level);
    }

    /** Subquery of polling-unit ids inside this area. */
    public function puIds(): Builder
    {
        return LocationChain::within('pu', $this->level, $this->id);
    }

    /** The areas one level down, sorted by name: [['id' => .., 'name' => ..], ...]. */
    public function children(int $limit = 500): Collection
    {
        $child = $this->childLevel();
        if (! $child) {
            return collect();
        }

        $table = LocationChain::TABLES[$child];

        return DB::table($table)
            ->whereIn('id', LocationChain::within($child, $this->level, $this->id))
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name']);
    }

    public function toArray(): array
    {
        return ['level' => $this->level, 'id' => $this->id, 'name' => $this->name(), 'child' => $this->childLevel()];
    }
}
