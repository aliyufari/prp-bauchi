<?php

namespace App\Exports;

use App\Models\Election;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ElectionAnalysisSummarySheet implements FromArray, WithCharts, WithColumnWidths, WithStyles, WithTitle
{
    public function __construct(
        private readonly Election $election,
        private readonly string $officeLabel,
        private readonly array $summary,
        private readonly array $partyRows,
    ) {}

    public function title(): string
    {
        return 'Analysis Summary';
    }

    public function array(): array
    {
        return [
            ['BAUCHI STATE ELECTION RESULT ANALYSIS'],
            ['Election', $this->election->name],
            ['Election Group', $this->election->type?->label() ?? '—'],
            ['Election Date', $this->election->date?->format('d M Y') ?? 'Not announced'],
            ['Contested Office', $this->officeLabel],
            ['Generated', now()->format('d M Y, h:i A')],
            [],
            ['PERFORMANCE SUMMARY'],
            ['Metric', 'Value'],
            ['Results submitted', $this->summary['submitted']],
            ['Verified results', $this->summary['verified']],
            ['Pending results', $this->summary['pending']],
            ['Disputed results', $this->summary['disputed']],
            ['Results counted', $this->summary['counted']],
            ['Total polling units', $this->summary['polling_units']],
            ['Result coverage', $this->summary['coverage'].'%'],
            ['Valid votes counted', $this->summary['valid_votes']],
            ['Accredited voters', $this->summary['accredited_voters']],
            ['Rejected ballots', $this->summary['rejected_votes']],
            ['Leading party', $this->summary['leading_party']],
            ['Leading party votes', $this->summary['leading_votes']],
            ['Result status', $this->summary['analysis_status']],
            ['Analysis basis', $this->summary['analysis_basis']],
            [],
            ['PARTY VOTE BREAKDOWN'],
            ['Party', 'Valid votes', 'Share of valid votes'],
            ...array_map(fn (array $row) => [$row['party'], $row['votes'], $row['share'].'%'], $this->partyRows),
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 28, 'C' => 22, 'D' => 3, 'E' => 18, 'F' => 18, 'G' => 18, 'H' => 18, 'I' => 18, 'J' => 18, 'K' => 18, 'L' => 18, 'M' => 18, 'N' => 18, 'O' => 18, 'P' => 18];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastPartyRow = max(27, 26 + count($this->partyRows));

        return [
            1 => ['font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '14532D']], 'alignment' => ['vertical' => 'center']],
            'A2:A6' => ['font' => ['bold' => true, 'color' => ['rgb' => '475569']]],
            8 => ['font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '166534']]],
            9 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '334155']]],
            25 => ['font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '166534']]],
            26 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '334155']]],
            "A27:C{$lastPartyRow}" => ['borders' => ['bottom' => ['borderStyle' => 'hair', 'color' => ['rgb' => 'CBD5E1']]]],
        ];
    }

    public function charts(): array
    {
        if (count($this->partyRows) === 0) return [];

        $lastRow = 26 + count($this->partyRows);
        $categories = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Analysis Summary'!\$A\$27:\$A\${$lastRow}", null, count($this->partyRows));
        $values = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Analysis Summary'!\$B\$27:\$B\${$lastRow}", null, count($this->partyRows));
        $label = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Analysis Summary'!\$B\$26", null, 1);

        $barSeries = new DataSeries(
            DataSeries::TYPE_BARCHART,
            DataSeries::GROUPING_CLUSTERED,
            [0],
            [$label],
            [$categories],
            [$values],
            DataSeries::DIRECTION_COL,
        );
        $bar = new Chart(
            'party-vote-bar-chart',
            new Title('Party vote totals'),
            new Legend(Legend::POSITION_BOTTOM, null, false),
            new PlotArea(null, [$barSeries]),
        );
        $bar->setTopLeftPosition('E8');
        $bar->setBottomRightPosition('L23');

        $pieSeries = new DataSeries(
            DataSeries::TYPE_PIECHART,
            DataSeries::GROUPING_STANDARD,
            [0],
            [$label],
            [$categories],
            [$values],
        );
        $pie = new Chart(
            'party-vote-pie-chart',
            new Title('Share of valid votes'),
            new Legend(Legend::POSITION_RIGHT, null, false),
            new PlotArea(null, [$pieSeries]),
        );
        $pie->setTopLeftPosition('M8');
        $pie->setBottomRightPosition('T23');

        return [$bar, $pie];
    }
}
