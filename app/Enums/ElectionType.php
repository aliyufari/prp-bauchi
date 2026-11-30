<?php

namespace App\Enums;

enum ElectionType: string
{
    case FEDERAL = 'federal';
    case STATE = 'state';
    case LOCAL_GOVERNMENT = 'local_government';
    case BY_ELECTION = 'bye_election';
    case RE_RUN = 're_run';
    case SUPPLEMENTARY = 'supplementary';
    case OFF_CYCLE = 'off_cycle';
    case FCT_AREA_COUNCIL = 'fct_area_council';

    public function label(): string
    {
        return match ($this) {
            self::FEDERAL => 'Presidential & National Assembly Election',
            self::STATE => 'Governorship & State House of Assembly Election',
            self::LOCAL_GOVERNMENT => 'Local Government Election (BASIEC — Chairman & Councillors)',
            self::BY_ELECTION => 'Bye-election',
            self::RE_RUN => 'Re-run Election',
            self::SUPPLEMENTARY => 'Supplementary Election',
            self::OFF_CYCLE => 'Off-cycle Election',
            self::FCT_AREA_COUNCIL => 'FCT Area Council Election',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            [self::FEDERAL, self::STATE, self::LOCAL_GOVERNMENT],
        );
    }

    /** Offices contested together in the Bauchi election workflow. */
    public function officeValues(): array
    {
        return match ($this) {
            self::FEDERAL => [
                AspirantOffice::PRESIDENT->value,
                AspirantOffice::SENATE->value,
                AspirantOffice::HOUSE_OF_REPS->value,
            ],
            self::STATE => [
                AspirantOffice::GOVERNOR->value,
                AspirantOffice::HOUSE_OF_ASSEMBLY->value,
            ],
            self::LOCAL_GOVERNMENT => [
                AspirantOffice::CHAIRMAN->value,
                AspirantOffice::COUNCILLOR->value,
            ],
            self::FCT_AREA_COUNCIL => [AspirantOffice::CHAIRMAN->value, AspirantOffice::COUNCILLOR->value],
            self::BY_ELECTION, self::RE_RUN, self::SUPPLEMENTARY, self::OFF_CYCLE => array_column(AspirantOffice::cases(), 'value'),
        };
    }

    public function allowsOffice(string $office): bool
    {
        return in_array($office, $this->officeValues(), true);
    }
}
