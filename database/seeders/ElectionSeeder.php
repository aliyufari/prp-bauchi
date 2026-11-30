<?php

namespace Database\Seeders;

use App\Enums\ElectionType;
use App\Models\Election;
use Illuminate\Database\Seeder;

class ElectionSeeder extends Seeder
{
    public function run(): void
    {
        $elections = [
            [
                'name' => '2027 Presidential and National Assembly Election',
                'type' => ElectionType::FEDERAL,
                'date' => '2027-01-16',
                'description' => 'Bauchi State federal election group: President, Vice President, Senate and House of Representatives. INEC scheduled date: 16 January 2027.',
                'is_active' => true,
            ],
            [
                'name' => '2027 Governorship and State House of Assembly Election',
                'type' => ElectionType::STATE,
                'date' => '2027-02-06',
                'description' => 'Bauchi State election group: Governor, Deputy Governor and State House of Assembly. INEC scheduled date: 6 February 2027.',
                'is_active' => true,
            ],
            [
                'name' => '2026 Bauchi Local Government Election',
                'type' => ElectionType::LOCAL_GOVERNMENT,
                'date' => '2026-08-17',
                'description' => 'Bauchi State BASIEC election group: Local Government Chairman and Councillors. Polling was held on 17 August 2026.',
                'is_active' => true,
            ],
        ];

        // Upgrade the old generic starter record only when it has no submitted results.
        $legacy = Election::query()->where('name', '2027 General Election')->first();
        if ($legacy && ! $legacy->results()->exists()) {
            $legacy->fill([
                'name' => $elections[0]['name'],
                'type' => $elections[0]['type'],
                'date' => $elections[0]['date'],
                'description' => $elections[0]['description'],
                'is_active' => true,
            ])->save();
        }

        // The earlier starter record used a generic local-government name and omitted its date.
        $legacyLocal = Election::query()->where('name', 'Bauchi Local Government Election')->first();
        if ($legacyLocal && ! $legacyLocal->results()->exists()) {
            $legacyLocal->fill($elections[2])->save();
        }

        foreach ($elections as $attributes) {
            $election = Election::query()->firstOrNew(['name' => $attributes['name']]);

            // Never rewrite an election record that already contains submitted results.
            if ($election->exists && $election->results()->exists()) {
                continue;
            }

            $election->fill($attributes)->save();
        }
    }
}
