<?php

namespace App\Enums;

enum ActivityType: string
{
    case RALLY = 'rally';
    case TOWN_HALL = 'town_hall';
    case DOOR_TO_DOOR = 'door_to_door';
    case STAKEHOLDER_MEETING = 'stakeholder_meeting';
    case TRAINING = 'training';
    case MEDIA = 'media';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::RALLY => 'Rally',
            self::TOWN_HALL => 'Town hall',
            self::DOOR_TO_DOOR => 'Door-to-door',
            self::STAKEHOLDER_MEETING => 'Stakeholder meeting',
            self::TRAINING => 'Training',
            self::MEDIA => 'Media / radio',
            self::OTHER => 'Other',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
