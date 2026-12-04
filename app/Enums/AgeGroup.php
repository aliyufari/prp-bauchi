<?php

namespace App\Enums;

enum AgeGroup: string
{
    case YOUTH = '18-24';
    case YOUNG_ADULT = '25-34';
    case ADULT = '35-49';
    case SENIOR = '50+';

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->value], self::cases());
    }
}
