<?php

namespace App\Exports;

use App\Enums\ElectionParty;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ElectionAnalysisResultsSheet implements FromArray, ShouldAutoSize, WithColumnWidths, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private readonly array $rows) {}

    public function title(): string
    {
        return 'Polling Unit Results';
    }

    public function headings(): array
    {
        $headings = [
            'Polling Unit', 'PU Code', 'Ward', 'LGA', 'Election', 'Election Group', 'Election Date',
            'Office', 'Verification Status', 'Included in Analysis', 'Registered Voters', 'Accredited Voters',
        ];
        foreach (ElectionParty::cases() as $party) $headings[] = $party->value.' Votes';
        return array_merge($headings, [
            'Total Valid Votes', 'Rejected Ballots', 'Uploaded By', 'Verified By', 'Submitted At',
        ]);
    }

    public function array(): array
    {
        return array_map(fn (array $row) => array_values($row), $this->rows);
    }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 18, 'C' => 24, 'D' => 22, 'E' => 38, 'F' => 42, 'G' => 16, 'H' => 22, 'I' => 18, 'J' => 20];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '14532D']],
                'alignment' => ['vertical' => 'center', 'wrapText' => true],
            ],
        ];
    }
}
