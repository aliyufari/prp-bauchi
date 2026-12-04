<?php

namespace App\Imports;

use App\Models\Lga;
use App\Models\Pu;
use App\Models\State;
use App\Models\Ward;
use App\Models\Zone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithGroupedHeadingRow;

/**
 * Imports the INEC polling-unit sheet: STATE, ZONE, LGA, RA (ward), PU, DELIM (PU code), TOTAL.
 *
 * The sheet carries two "TOTAL" columns; grouped headings turn them into ['total' => [a, b]].
 * The FIRST one is the registered-voter count (the second is always the first + 70) and is
 * stored on pus.registered_voters, the base for every voter figure in the app.
 * Re-running the import is safe: it updates names and voter counts in place.
 */
class BauchiLocationsImport implements ToCollection, WithGroupedHeadingRow, WithChunkReading
{
    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $stateName = $this->normalizeName($row['state'] ?? null);
            $zoneName  = $this->normalizeName($row['zone'] ?? null);
            $lgaName   = $this->normalizeName($row['lga'] ?? null);
            $wardName  = $this->normalizeName($row['ra'] ?? null);
            $puName    = $this->normalizeName($row['pu'] ?? null);
            $puCode    = $this->normalizeCode($row['delim'] ?? null);
            $voters    = $this->registeredVoters($row['total'] ?? null);

            // Skip blank or incomplete rows.
            if (
                ! $stateName ||
                ! $zoneName ||
                ! $lgaName ||
                ! $wardName ||
                ! $puName ||
                ! $puCode
            ) {
                continue;
            }

            try {
                DB::transaction(function () use (
                    $stateName,
                    $zoneName,
                    $lgaName,
                    $wardName,
                    $puName,
                    $puCode,
                    $voters
                ) {
                    // State
                    $state = State::firstOrCreate(
                        ['name' => $stateName],
                        ['id' => (string) Str::uuid()]
                    );

                    // Zone belongs to State
                    $zone = Zone::firstOrCreate(
                        [
                            'name' => $zoneName,
                            'state_id' => $state->id,
                        ],
                        ['id' => (string) Str::uuid()]
                    );

                    // LGA belongs to Zone
                    $lga = Lga::firstOrCreate(
                        [
                            'name' => $lgaName,
                            'zone_id' => $zone->id,
                        ],
                        ['id' => (string) Str::uuid()]
                    );

                    // Ward (RA) belongs to LGA
                    $ward = Ward::firstOrCreate(
                        [
                            'name' => $wardName,
                            'lga_id' => $lga->id,
                        ],
                        ['id' => (string) Str::uuid()]
                    );

                    // PU belongs to Ward.
                    // The code is kept as a string to preserve its format.
                    Pu::updateOrCreate(
                        [
                            'code' => $puCode,
                            'ward_id' => $ward->id,
                        ],
                        array_filter([
                            'name' => $puName,
                            // Keep an existing count when the sheet has none for this unit.
                            'registered_voters' => $voters,
                        ], fn ($v) => $v !== null)
                    );
                });
            } catch (\Throwable $exception) {
                Log::error('Bauchi location import failed.', [
                    'row' => $index,
                    'pu_code' => $puCode,
                    'error' => $exception->getMessage(),
                ]);

                throw $exception;
            }
        }
    }

    private function normalizeName(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // Kept in capitals exactly as INEC publishes them; only extra spaces are removed.
        return mb_strtoupper(preg_replace('/\s+/u', ' ', $value), 'UTF-8');
    }

    /** First TOTAL column (registered voters). Accepts the grouped array or a single value. */
    private function registeredVoters(mixed $value): ?int
    {
        $first = is_array($value) ? ($value[0] ?? null) : $value;

        if ($first === null || $first === '' || ! is_numeric($first)) {
            return null;
        }

        return max(0, (int) $first);
    }

    private function normalizeCode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    public function chunkSize(): int
    {
        return 500;
    }
}
