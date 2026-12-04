<?php

namespace App\Enums;

/**
 * Life of a mobilization record (a supporter, or a group of supporters, brought in by a mobilizer).
 *   pledged  -> recorded by the mobilizer, not yet checked
 *   verified -> a coordinator confirmed it (call-back, visit, PVC seen)
 *   rejected -> duplicate, fake or unreachable; never counted
 *   voted    -> confirmed to have voted on election day (get-out-the-vote check-in)
 */
enum PledgeStatus: string
{
    case PLEDGED = 'pledged';
    case VERIFIED = 'verified';
    case REJECTED = 'rejected';
    case VOTED = 'voted';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Statuses that count towards a target. */
    public static function counted(): array
    {
        return [self::PLEDGED->value, self::VERIFIED->value, self::VOTED->value];
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
