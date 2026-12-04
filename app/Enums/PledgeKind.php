<?php

namespace App\Enums;

/** One named supporter, or a group pledge (e.g. a family or a village head's people) counted by headcount. */
enum PledgeKind: string
{
    case INDIVIDUAL = 'individual';
    case GROUP = 'group';

    public function label(): string
    {
        return $this === self::INDIVIDUAL ? 'Individual' : 'Group';
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
