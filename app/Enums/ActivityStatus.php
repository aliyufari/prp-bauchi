<?php

namespace App\Enums;

enum ActivityStatus: string
{
    case PLANNED = 'planned';
    case DONE = 'done';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PLANNED => 'Planned',
            self::DONE => 'Held',
            self::CANCELLED => 'Cancelled',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
