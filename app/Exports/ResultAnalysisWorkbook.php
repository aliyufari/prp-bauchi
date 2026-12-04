<?php

namespace App\Exports;

use App\Support\ResultTally;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The result analysis as an Excel workbook, ready to share:
 *
 *   Summary         headline figures, party table, column chart and pie chart
 *   By LGA / ward   collation by unit, with a chart of the leading parties
 *   Polling units   every polling unit in the area, one row each (filterable)
 *   Checks          results that need a second look
 *
 * The charts are real Excel charts built on the sheet's own cells.
 */
final class ResultAnalysisWorkbook
{
    private const FONT = 'Calibri';

    private const RED = '991B1B';

    private const DARK = '111827';

    private const MUTED = '6B7280';

    private const LINE = 'E5E7EB';

    private const ZEBRA = 'F9FAFB';

    private const OURS_FILL = 'FEE2E2';

    /** Fixed colour per party, our party always red. Mirrors resources/js/lib/parties.ts. */
    public const PARTY_COLORS = ['APC' => '1F2937', 'PDP' => '2563EB', 'NNPP' => '059669', 'ADC' => 'D97706', 'SDP' => '7C3AED',
        'LP' => '0891B2', 'APGA' => 'DB2777', 'YPP' => '65A30D', 'ZLP' => '4B5563', 'PRP' => 'DC2626'];

    private const FALLBACK = ['9CA3AF', 'A16207', '0F766E', '9333EA', '6B7280', 'BE185D'];

    private const LEVEL_NAMES = ['lga' => 'LGA', 'ward' => 'Ward', 'pu' => 'Polling unit'];

    private array $r;

    public function __construct(private readonly ResultTally $tally)
    {
        $this->r = $tally->report();
    }

    public function filename(): string
    {
        $m = $this->r['meta'];

        return str($m['election']['name'].' '.$m['office_label'].' '.$m['area']['name'].' results')->slug().'.xlsx';
    }

    public function save(string $path): void
    {
        $writer = new Xlsx($this->build());
        $writer->setIncludeCharts(true);
        $writer->save($path);
    }

    public function build(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11)->getColor()->setRGB(self::DARK);
        $book->getProperties()->setCreator('PRP Situation Room')->setTitle($this->r['meta']['election']['name'].' — '.$this->r['meta']['office_label']);

        $this->summary($book->getActiveSheet());
        if ($this->tally->groupLevel() && $this->tally->groupLevel() !== 'pu') {
            $this->breakdown($book->createSheet());
        }
        $this->pollingUnits($book->createSheet());
        $this->checks($book->createSheet());

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /* ---------------------------------------------------------------- Summary */

    private function summary(Worksheet $ws): void
    {
        $ws->setTitle('Summary');
        $m = $this->r['meta'];
        $s = $this->r['summary'];
        $lead = $this->r['leader'];
        $ours = $this->r['ours'];

        $ws->getColumnDimension('A')->setWidth(2);
        foreach (['B' => 30, 'C' => 18, 'D' => 3, 'E' => 8, 'F' => 14, 'G' => 14, 'H' => 11] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->setShowGridlines(false);

        $ws->setCellValue('B1', strtoupper('Election result analysis · '.$m['area']['name']));
        $ws->getStyle('B1')->getFont()->setBold(true)->setSize(10)->getColor()->setRGB(self::RED);
        $ws->setCellValue('B2', $m['election']['name']);
        $ws->getStyle('B2')->getFont()->setBold(true)->setSize(18);
        $ws->setCellValue('B3', $m['office_label'].' · '.ucfirst($m['area']['level'] === 'lga' ? 'LGA' : $m['area']['level']).': '.$m['area']['name']);
        $ws->getStyle('B3')->getFont()->setSize(12)->getColor()->setRGB(self::MUTED);
        $status = $s['complete'] ? 'FINAL — every polling unit verified' : 'PROVISIONAL — collation still going on';
        $ws->setCellValue('B4', $status.' · '.$m['basis_label'].' · Generated '.now()->format('j M Y, g:i a'));
        $ws->getStyle('B4')->getFont()->setSize(9)->setItalic(true)->getColor()->setRGB(self::MUTED);
        $ws->getRowDimension(2)->setRowHeight(26);

        // Headline figures.
        $kpis = [
            ['Polling units reported', $s['counted'], '#,##0', sprintf('of %s (%s%%)', number_format($s['pus_total']), $s['reported_pct'])],
            ['Registered voters (area)', $s['registered_total'], '#,##0', null],
            ['Accredited voters', $s['accredited'], '#,##0', null],
            ['Turnout (reported units)', $s['turnout'] / 100, '0.0%', null],
            ['Valid votes', $s['valid'], '#,##0', null],
            ['Rejected votes', $s['rejected'], '#,##0', $s['rejected_pct'].'% of votes cast'],
            ['Leading party', $lead ? ($lead['tie'] ? 'TIE' : $lead['party']) : '—', '@', $lead ? number_format($lead['votes']).' votes ('.$lead['share'].'%)' : null],
            ['Lead over runner-up', $lead['margin'] ?? 0, '#,##0', $lead && $lead['runner_up'] ? 'ahead of '.$lead['runner_up'] : null],
            ['Registered voters still to report', $s['outstanding'], '#,##0', $lead ? ($lead['decided'] ? 'Lead can no longer be overturned' : 'Lead can still change') : null],
            [$ours['party'].' votes', $ours['votes'], '#,##0', $ours['rank'] ? 'Position '.$ours['rank'].' · '.$ours['share'].'%' : 'No votes yet'],
            ['Serious problems to check', $s['flags'], '#,##0', number_format($s['warnings']).' smaller warnings (see the Checks sheet)'],
        ];
        $row = 6;
        $ws->setCellValue("B{$row}", 'HEADLINE');
        $this->sectionLabel($ws, "B{$row}");
        foreach ($kpis as [$label, $value, $format, $note]) {
            $row++;
            $ws->setCellValue("B{$row}", $label);
            $ws->setCellValue("C{$row}", $value);
            $ws->getStyle("B{$row}")->getFont()->getColor()->setRGB(self::MUTED);
            $ws->getStyle("C{$row}")->getFont()->setBold(true)->setSize(12);
            $ws->getStyle("C{$row}")->getNumberFormat()->setFormatCode($format);
            $ws->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $ws->getStyle("B{$row}:C{$row}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::LINE);
            $ws->getRowDimension($row)->setRowHeight(20);
        }
        // Notes under the values, readable without hovering.
        $noteRow = $row + 2;
        $ws->setCellValue("B{$noteRow}", 'NOTES');
        $this->sectionLabel($ws, "B{$noteRow}");
        foreach ($kpis as [$label, , , $note]) {
            if ($note) {
                $noteRow++;
                $ws->setCellValue("B{$noteRow}", $label.': '.$note);
                $ws->mergeCells("B{$noteRow}:C{$noteRow}");
                $ws->getStyle("B{$noteRow}")->getFont()->setSize(9)->getColor()->setRGB(self::MUTED);
            }
        }

        // Party table.
        $ws->setCellValue('E6', 'PARTY RESULTS');
        $this->sectionLabel($ws, 'E6');
        $this->header($ws, 'E7', ['#', 'Party', 'Votes', 'Share']);
        $parties = $this->r['parties'];
        $r = 7;
        foreach ($parties as $i => $p) {
            $r++;
            $ws->fromArray([$i + 1, $p['party'], $p['votes'], $p['share'] / 100], null, "E{$r}");
            $this->zebra($ws, "E{$r}:H{$r}", $i);
            if ($p['ours']) {
                $ws->getStyle("E{$r}:H{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::OURS_FILL);
                $ws->getStyle("E{$r}:H{$r}")->getFont()->setBold(true)->getColor()->setRGB(self::RED);
            }
        }
        $last = max(8, $r);
        if ($parties) {
            $r++;
            $ws->setCellValue("F{$r}", 'Total valid votes');
            $ws->setCellValue("G{$r}", "=SUM(G8:G{$last})");
            $ws->setCellValue("H{$r}", 1);
            $ws->getStyle("E{$r}:H{$r}")->getFont()->setBold(true);
            $ws->getStyle("E{$r}:H{$r}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::DARK);
        }
        $ws->getStyle("G8:G{$r}")->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle("H8:H{$r}")->getNumberFormat()->setFormatCode('0.0%');
        $ws->getStyle("E8:E{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle("F8:F{$r}")->getFont()->setBold(true);

        if (! $parties) {
            $ws->setCellValue('E8', 'No votes counted yet.');

            return;
        }

        // Pie helper: top five parties + all others, kept beside the table (hidden columns).
        $top = array_slice($parties, 0, 5);
        $others = array_sum(array_column(array_slice($parties, 5), 'votes'));
        $pie = array_map(fn ($p) => [$p['party'], $p['votes']], $top);
        if ($others > 0) {
            $pie[] = ['Others', $others];
        }
        $ws->fromArray($pie, null, 'Z8');
        $ws->getColumnDimension('Z')->setVisible(false);
        $ws->getColumnDimension('AA')->setVisible(false);
        $pieEnd = 7 + count($pie);

        $chartTop = max($noteRow, $r) + 3;
        $barRows = min(count($parties), 12);
        $barEnd = 7 + $barRows;

        $this->columnChart($ws, 'votes', 'Votes by party',
            "'Summary'!\$F\$8:\$F\${$barEnd}", ["'Summary'!\$G\$8:\$G\${$barEnd}"], ["'Summary'!\$G\$7"],
            "B{$chartTop}", 'I'.($chartTop + 20), $this->colors(array_slice($parties, 0, $barRows)), true);

        $this->pieChart($ws, "'Summary'!\$Z\$8:\$Z\${$pieEnd}", "'Summary'!\$AA\$8:\$AA\${$pieEnd}",
            'B'.($chartTop + 22), 'I'.($chartTop + 42), array_column($pie, 0));

        $ws->freezePane('A6');
        $this->printSetup($ws, PageSetup::ORIENTATION_PORTRAIT);
    }

    /* -------------------------------------------------------------- Breakdown */

    private function breakdown(Worksheet $ws): void
    {
        $level = $this->tally->groupLevel();
        $title = 'By '.self::LEVEL_NAMES[$level];
        $ws->setTitle($title);
        $ours = $this->r['ours']['party'];
        // Top five parties, plus ours if it is not among them.
        $top = array_slice($this->r['top_parties'], 0, 5);
        if (! in_array($ours, $top, true) && $this->r['ours']['votes'] > 0) {
            $top[] = $ours;
        }

        $this->sheetTitle($ws, $title, 'Collation by '.strtolower(self::LEVEL_NAMES[$level]).' · '.$this->r['meta']['basis_label']);

        // A..N fixed, then one column per party (O onwards), then Checks.
        $fixed = [self::LEVEL_NAMES[$level], 'Polling units', 'Reported', 'Reported %', 'Registered', 'Accredited', 'Turnout', 'Valid votes', 'Rejected', 'Leading', 'Leader votes', 'Leader %', 'Lead', "{$ours} %"];
        $headings = array_merge($fixed, $top, ['Serious checks']);
        $firstParty = count($fixed) + 1;
        $lastCol = Coordinate::stringFromColumnIndex(count($headings));
        $this->header($ws, 'A4', $headings);

        $first = 5;
        $row = 4;
        foreach ($this->r['rows'] as $i => $u) {
            $row++;
            $values = [
                $u['name'], $u['pus'], $u['counted'], $u['reported_pct'] / 100, $u['registered'], $u['accredited'], $u['turnout'] / 100,
                $u['valid'], $u['rejected'], $u['tie'] ? 'TIE' : ($u['leader'] ?? '—'), $u['leader_votes'], $u['leader_share'] / 100, $u['margin'],
                $u['ours_share'] / 100,
            ];
            foreach ($top as $p) {
                $values[] = $u['top'][$p] ?? (int) round(($u['shares'][$p] ?? 0) * $u['valid'] / 100);
            }
            $values[] = $u['flags'];
            $ws->fromArray($values, null, "A{$row}", true);
            $this->zebra($ws, "A{$row}:{$lastCol}{$row}", $i);
            if ($u['leader'] === $ours && ! $u['tie']) {
                $ws->getStyle("J{$row}")->getFont()->setBold(true)->getColor()->setRGB(self::RED);
            }
            if ($u['flags'] > 0) {
                $ws->getStyle("{$lastCol}{$row}")->getFont()->setBold(true)->getColor()->setRGB('B91C1C');
            }
        }

        if ($row >= $first) {
            $total = $row + 1;
            $s = $this->r['summary'];
            $lead = $this->r['leader'];
            $ws->fromArray(['TOTAL', "=SUM(B{$first}:B{$row})", "=SUM(C{$first}:C{$row})", "=IF(B{$total}>0,C{$total}/B{$total},0)",
                "=SUM(E{$first}:E{$row})", "=SUM(F{$first}:F{$row})", $s['turnout'] / 100, "=SUM(H{$first}:H{$row})", "=SUM(I{$first}:I{$row})",
                $lead['party'] ?? '—', $lead['votes'] ?? 0, ($lead['share'] ?? 0) / 100, $lead['margin'] ?? 0, $this->r['ours']['share'] / 100], null, "A{$total}");
            for ($c = $firstParty; $c <= count($headings); $c++) {
                $col = Coordinate::stringFromColumnIndex($c);
                $ws->setCellValue("{$col}{$total}", "=SUM({$col}{$first}:{$col}{$row})");
                $ws->getStyle("{$col}{$first}:{$col}{$total}")->getNumberFormat()->setFormatCode('#,##0');
                if ($c < count($headings) && $headings[$c - 1] === $ours) {
                    $ws->getStyle("{$col}4")->getFill()->getStartColor()->setRGB('7F1D1D');
                }
            }
            $ws->getStyle("A{$total}:{$lastCol}{$total}")->getFont()->setBold(true);
            $ws->getStyle("A{$total}:{$lastCol}{$total}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::DARK);
            $this->formats($ws, $first, $total, ['B', 'C', 'E', 'F', 'H', 'I', 'K', 'M'], ['D', 'G', 'L', 'N']);

            // The four leading parties side by side for every unit.
            $chartParties = array_slice($top, 0, 4);
            if ($chartParties) {
                $values = [];
                $labels = [];
                foreach ($chartParties as $i => $p) {
                    $col = Coordinate::stringFromColumnIndex($firstParty + $i);
                    $values[] = "'{$title}'!\${$col}\${$first}:\${$col}\${$row}";
                    $labels[] = "'{$title}'!\${$col}\$4";
                }
                $height = max(20, min(40, ($row - $first) + 14));
                $this->columnChart($ws, 'units', 'Votes for the leading parties by '.strtolower(self::LEVEL_NAMES[$level]),
                    "'{$title}'!\$A\${$first}:\$A\${$row}", $values, $labels,
                    'A'.($total + 3), 'P'.($total + 3 + $height), $this->colors(array_map(fn ($p) => ['party' => $p], $chartParties)), false);
            }
        }

        $ws->getColumnDimension('A')->setWidth(26);
        for ($c = 2; $c <= count($headings); $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(11);
        }
        $ws->freezePane('B5');
        $ws->setAutoFilter("A4:{$lastCol}".max(4, $row));
        $this->printSetup($ws, PageSetup::ORIENTATION_LANDSCAPE);
    }

    /* ---------------------------------------------------------- Polling units */

    private function pollingUnits(Worksheet $ws): void
    {
        $ws->setTitle('Polling units');
        $this->sheetTitle($ws, 'Polling units', 'One row per polling unit in '.$this->r['meta']['area']['name'].'. Use the filter arrows to narrow down.');
        $parties = array_column($this->r['parties'], 'party');
        $headings = array_merge(['LGA', 'Ward', 'PU code', 'Polling unit', 'Status', 'Counted', 'Registered', 'Accredited', 'Turnout', 'Valid votes', 'Rejected', 'Leading'], $parties, ['Sheet photos', 'Checks']);
        $this->header($ws, 'A4', $headings);
        $flagLabels = array_map(fn ($f) => $f['label'], ResultTally::FLAGS);

        $rows = [];
        foreach ($this->r['pus'] as $u) {
            $line = [$u['lga'], $u['ward'], $u['code'], $u['name'], ucfirst($u['status'] === 'missing' ? 'not in' : $u['status']), $u['counted'] ? 'Yes' : 'No',
                $u['registered'], $u['result_id'] ? $u['accredited'] : null, $u['turnout'] !== null ? $u['turnout'] / 100 : null,
                $u['result_id'] ? $u['valid'] : null, $u['result_id'] ? $u['rejected'] : null, $u['leader']];
            foreach ($parties as $p) {
                $line[] = $u['result_id'] ? ($u['votes'][$p] ?? 0) : null;
            }
            $line[] = $u['evidence'];
            $line[] = implode('; ', array_map(fn ($f) => $flagLabels[$f], $u['flags']));
            $rows[] = $line;
        }
        if ($rows) {
            $ws->fromArray($rows, null, 'A5', true);
        }
        $last = 4 + count($rows);
        $lastCol = Coordinate::stringFromColumnIndex(count($headings));

        if ($last >= 5) {
            // Whole-range styles and conditional colours: one rule each instead of 5,000+ cell styles.
            $this->formats($ws, 5, $last, ['G', 'H', 'J', 'K'], ['I']);
            if ($parties) {
                $from = Coordinate::stringFromColumnIndex(13);
                $to = Coordinate::stringFromColumnIndex(12 + count($parties));
                $ws->getStyle("{$from}5:{$to}{$last}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $rules = [];
            foreach (['Verified' => '047857', 'Pending' => 'B45309', 'Disputed' => 'B91C1C', 'Not in' => '9CA3AF'] as $text => $color) {
                $rule = new Conditional;
                $rule->setConditionType(Conditional::CONDITION_CELLIS)->setOperatorType(Conditional::OPERATOR_EQUAL)->addCondition('"'.$text.'"');
                $rule->getStyle()->getFont()->setBold(true)->getColor()->setRGB($color);
                $rules[] = $rule;
            }
            $ws->getStyle("E5:E{$last}")->setConditionalStyles($rules);
            $ws->getStyle("{$lastCol}5:{$lastCol}{$last}")->getFont()->getColor()->setRGB('B91C1C');
        }

        foreach (['A' => 18, 'B' => 18, 'C' => 14, 'D' => 34, 'E' => 10, 'F' => 9, 'G' => 11, 'H' => 11, 'I' => 9, 'J' => 11, 'K' => 9, 'L' => 9] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        for ($c = 13; $c < 13 + count($parties); $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(8);
        }
        $ws->getColumnDimension(Coordinate::stringFromColumnIndex(count($headings) - 1))->setWidth(9);
        $ws->getColumnDimension($lastCol)->setWidth(44);
        $ws->freezePane('E5');
        $ws->setAutoFilter("A4:{$lastCol}".max(4, $last));
        $this->printSetup($ws, PageSetup::ORIENTATION_LANDSCAPE);
    }

    /* ----------------------------------------------------------------- Checks */

    private function checks(Worksheet $ws): void
    {
        $ws->setTitle('Checks');
        $this->sheetTitle($ws, 'Results that need a second look', count($this->r['flags']).' item(s). Over-voting can lead to a polling unit being cancelled; check these first.');
        $this->header($ws, 'A4', ['Severity', 'Check', 'LGA', 'Ward', 'PU code', 'Polling unit', 'Status']);
        $rows = array_map(fn ($f) => [ucfirst($f['severity']), $f['label'], $f['lga'], $f['ward'], $f['code'], $f['pu'], ucfirst($f['status'])], $this->r['flags']);
        $row = 4 + count($rows);
        if ($rows) {
            // One write and two rules, however many rows there are.
            $ws->fromArray($rows, null, 'A5', true);
            $rules = [];
            foreach (['Critical' => 'B91C1C', 'Warning' => 'B45309'] as $text => $color) {
                $rule = new Conditional;
                $rule->setConditionType(Conditional::CONDITION_CELLIS)->setOperatorType(Conditional::OPERATOR_EQUAL)->addCondition('"'.$text.'"');
                $rule->getStyle()->getFont()->setBold(true)->getColor()->setRGB($color);
                $rules[] = $rule;
            }
            $ws->getStyle("A5:A{$row}")->setConditionalStyles($rules);
        } else {
            $ws->setCellValue('A5', 'Nothing to check: every result received passed the checks.');
            $ws->getStyle('A5')->getFont()->getColor()->setRGB('047857');
        }
        foreach (['A' => 11, 'B' => 38, 'C' => 18, 'D' => 18, 'E' => 14, 'F' => 34, 'G' => 11] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->freezePane('A5');
        $ws->setAutoFilter('A4:G'.max(5, $row));
        $this->printSetup($ws, PageSetup::ORIENTATION_LANDSCAPE);
    }

    /* ---------------------------------------------------------------- Helpers */

    private function sheetTitle(Worksheet $ws, string $title, string $sub): void
    {
        $ws->setCellValue('A1', $title);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $m = $this->r['meta'];
        $ws->setCellValue('A2', $m['election']['name'].' · '.$m['office_label'].' · '.$m['area']['name'].' — '.$sub);
        $ws->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB(self::MUTED);
        $ws->getRowDimension(1)->setRowHeight(24);
    }

    private function sectionLabel(Worksheet $ws, string $cell): void
    {
        $ws->getStyle($cell)->getFont()->setBold(true)->setSize(9)->getColor()->setRGB(self::RED);
    }

    private function header(Worksheet $ws, string $start, array $labels): void
    {
        $ws->fromArray($labels, null, $start);
        [$col, $row] = Coordinate::coordinateFromString($start);
        $end = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($col) + count($labels) - 1).$row;
        $style = $ws->getStyle("{$start}:{$end}");
        $style->getFont()->setBold(true)->setSize(10)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::RED);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getRowDimension((int) $row)->setRowHeight(30);
    }

    private function zebra(Worksheet $ws, string $range, int $i): void
    {
        if ($i % 2 === 1) {
            $ws->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::ZEBRA);
        }
    }

    private function formats(Worksheet $ws, int $from, int $to, array $numbers, array $percents): void
    {
        foreach ($numbers as $c) {
            $ws->getStyle("{$c}{$from}:{$c}{$to}")->getNumberFormat()->setFormatCode('#,##0');
        }
        foreach ($percents as $c) {
            $ws->getStyle("{$c}{$from}:{$c}{$to}")->getNumberFormat()->setFormatCode('0.0%');
        }
    }

    private function printSetup(Worksheet $ws, string $orientation): void
    {
        $ws->getPageSetup()->setOrientation($orientation)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.4)->setRight(0.4);
        $ws->getHeaderFooter()->setOddFooter('&L&8'.$this->r['meta']['election']['name'].'&R&8Page &P of &N');
    }

    private function color(string $party): string
    {
        if ($party === $this->r['ours']['party']) {
            return self::RED;
        }
        if ($party === 'Others') {
            return 'D1D5DB';
        }
        if (isset(self::PARTY_COLORS[$party])) {
            return self::PARTY_COLORS[$party];
        }
        $h = 0;
        foreach (str_split($party) as $c) {
            $h = ($h * 31 + ord($c)) % 4294967296;
        }

        return self::FALLBACK[$h % count(self::FALLBACK)];
    }

    private function colors(array $parties): array
    {
        return array_map(fn ($p) => $this->color($p['party']), $parties);
    }

    private function columnChart(Worksheet $ws, string $name, string $title, string $categories, array $values, array $labels, string $from, string $to, array $colors, bool $perPoint): void
    {
        $series = [];
        $labelRefs = [];
        foreach ($values as $i => $ref) {
            $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $ref, '#,##0');
            $perPoint ? $v->setFillColor($colors) : $v->setFillColor($colors[$i] ?? '9CA3AF');
            $series[] = $v;
            $labelRefs[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $labels[$i], null, 1);
        }
        $cats = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $categories, null, 100)];
        $ds = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($series) - 1), $labelRefs, $cats, $series);
        $ds->setPlotDirection(DataSeries::DIRECTION_COL);
        $layout = new Layout;
        if ($perPoint) {
            $layout->setShowVal(true);
        }
        $chart = new Chart($name, new Title($title), $perPoint ? null : new Legend(Legend::POSITION_TOP, null, false), new PlotArea($layout, [$ds]), true, DataSeries::EMPTY_AS_GAP);
        $chart->setTopLeftPosition($from);
        $chart->setBottomRightPosition($to);
        $ws->addChart($chart);
    }

    private function pieChart(Worksheet $ws, string $categories, string $values, string $from, string $to, array $highlight): void
    {
        $colors = array_map(fn ($name) => $this->color($name), $highlight);
        $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $values, '#,##0');
        $v->setFillColor($colors);
        $ds = new DataSeries(DataSeries::TYPE_DONUTCHART, null, [0], [], [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $categories, null, 10)], [$v]);
        $layout = new Layout;
        $layout->setShowPercent(true);
        $chart = new Chart('share', new Title('Share of valid votes'), new Legend(Legend::POSITION_RIGHT, null, false), new PlotArea($layout, [$ds]), true, DataSeries::EMPTY_AS_GAP);
        $chart->setTopLeftPosition($from);
        $chart->setBottomRightPosition($to);
        $ws->addChart($chart);
    }
}
