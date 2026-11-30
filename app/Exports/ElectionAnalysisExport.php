<?php

namespace App\Exports;

use App\Models\Election;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ElectionAnalysisExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly Election $election,
        private readonly string $office,
        private readonly string $officeLabel,
        private readonly array $summary,
        private readonly array $partyRows,
        private readonly array $details,
    ) {}

    public function sheets(): array
    {
        return [
            new ElectionAnalysisSummarySheet($this->election, $this->officeLabel, $this->summary, $this->partyRows),
            new ElectionAnalysisResultsSheet($this->details),
        ];
    }
}
