<?php

namespace App\Support;

use App\Enums\AspirantOffice;
use App\Models\Aspirant;

/** Central office options and aspirant-registration checks for election entry. */
final class ElectionOffices
{
    /**
     * Offices available for new registration and election results.
     *
     * Legacy Vice offices are deliberately excluded.
     *
     * @return array<int, AspirantOffice>
     */
    private static function selectableCases(): array
    {
        return [
            AspirantOffice::PRESIDENT,
            AspirantOffice::GOVERNOR,
            AspirantOffice::SENATE,
            AspirantOffice::HOUSE_OF_REPS,
            AspirantOffice::HOUSE_OF_ASSEMBLY,
            AspirantOffice::CHAIRMAN,
            AspirantOffice::COUNCILLOR,
            AspirantOffice::OTHER,
        ];
    }

    /** @return array<int, AspirantOffice> */
    public static function registered(): array
    {
        $registered = Aspirant::query()
            ->pluck('office')
            ->map(fn ($office) => $office instanceof AspirantOffice
                ? $office->value
                : (string) $office)
            ->unique()
            ->all();

        return array_values(array_filter(
            self::selectableCases(),
            fn (AspirantOffice $office) => in_array(
                $office->value,
                $registered,
                true
            ),
        ));
    }

    /** @return array<int, AspirantOffice> */
    public static function available(): array
    {
        return self::registered();
    }

    /**
     * Offices to show in the party-figure form, including offices awaiting an aspirant.
     *
     * @return array<int, array{value: string, label: string, enabled: bool}>
     */
    public static function allOptions(): array
    {
        $registered = array_map(
            fn (AspirantOffice $office) => $office->value,
            self::registered()
        );

        return array_map(
            fn (AspirantOffice $office) => [
                'value' => $office->value,
                'label' => self::label($office),
                'enabled' => in_array($office->value, $registered, true),
            ],
            self::selectableCases()
        );
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (AspirantOffice $office) => [
                'value' => $office->value,
                'label' => self::label($office),
            ],
            self::registered()
        );
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(
            fn (AspirantOffice $office) => $office->value,
            self::registered()
        );
    }

    /** @return array<int, string> */
    public static function registeredValues(): array
    {
        return self::values();
    }

    public static function isRegistered(string $value): bool
    {
        return in_array($value, self::values(), true);
    }

    public static function default(): AspirantOffice
    {
        return self::registered()[0] ?? AspirantOffice::GOVERNOR;
    }

    public static function labelFor(string $value): string
    {
        $office = AspirantOffice::tryFrom($value);

        return $office ? self::label($office) : ucwords(str_replace('_', ' ', $value));
    }

    private static function label(AspirantOffice $office): string
    {
        return match ($office) {
            AspirantOffice::PRESIDENT => 'President',
            AspirantOffice::GOVERNOR => 'Governor',
            AspirantOffice::SENATE => 'Senator',
            AspirantOffice::HOUSE_OF_REPS => 'House of Representatives',
            AspirantOffice::HOUSE_OF_ASSEMBLY => 'State House of Assembly',
            AspirantOffice::CHAIRMAN => 'Local Government / FCT Area Council Chairman',
            AspirantOffice::COUNCILLOR => 'Councillor',
            AspirantOffice::OTHER => 'Other',

            // Retained only to support existing records.
            AspirantOffice::VICE_PRESIDENT => 'Vice President (Legacy)',
            AspirantOffice::DEPUTY_GOVERNOR => 'Deputy Governor (Legacy)',
            AspirantOffice::VICE_CHAIRMAN => 'Vice Chairman (Legacy)',
        };
    }
}