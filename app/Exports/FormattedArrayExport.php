<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Every list export (members, coordinators, party agents, stakeholders, aspirants, mobilizers,
 * polling units, pledges, situation report) in one clean house style:
 *
 *   title + "exported on … · N records" above the table
 *   party-red header row, frozen, with filter arrows
 *   column widths fitted to the content, numbers with thousands separators
 *   phone numbers and codes kept as text (no lost leading 0)
 *   light banding and coloured status words, A4 landscape print setup
 *
 * Styling is applied to whole ranges and as conditional rules, so large exports stay fast.
 */
class FormattedArrayExport extends DefaultValueBinder implements FromArray, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    private const HEADER_ROW = 4;

    private const RED = '991B1B';

    private const MUTED = '6B7280';

    /** Status words coloured wherever a "Status" column appears. */
    private const STATUS_COLORS = [
        '047857' => ['active', 'verified', 'approved', 'confirmed', 'completed', 'voted', 'yes'],
        'B45309' => ['pending', 'to review', 'pledged', 'in progress', 'not in'],
        'B91C1C' => ['inactive', 'suspended', 'rejected', 'disputed', 'cancelled', 'no'],
    ];

    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
        private readonly string $title = 'Report',
        private readonly ?string $subtitle = null,
    ) {}

    public function headings(): array
    {
        return array_map(fn ($h) => (string) $h, $this->headings);
    }

    private ?array $prepared = null;

    public function array(): array
    {
        return $this->prepared ??= array_map(fn ($row) => array_values((array) $row), $this->rows);
    }

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->title) ?: 'Report', 0, 31);
    }

    /** Keep phone numbers, IDs and codes as text so a leading 0 or + is never lost. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && preg_match('/^\+?0\d+$|^\d{10,}$/', trim($value))) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->style($event->sheet->getDelegate())];
    }

    private function style(Worksheet $ws): void
    {
        $cols = max(1, count($this->headings));
        $lastCol = Coordinate::stringFromColumnIndex($cols);
        $h = self::HEADER_ROW;
        $count = count($this->rows);
        $last = $h + max(1, $count);

        $ws->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $ws->setShowGridlines(false);

        // Title block.
        $ws->setCellValue('A1', $this->title);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $ws->getRowDimension(1)->setRowHeight(24);
        $ws->setCellValue('A2', trim(($this->subtitle ? $this->subtitle.' · ' : '').'Exported '.now()->format('j M Y, g:i a').' · '.number_format($count).' '.($count === 1 ? 'record' : 'records').' · PRP Bauchi State'));
        $ws->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB(self::MUTED);

        // Header.
        $header = $ws->getStyle("A{$h}:{$lastCol}{$h}");
        $header->getFont()->setBold(true)->setSize(10)->getColor()->setRGB('FFFFFF');
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::RED);
        $header->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getRowDimension($h)->setRowHeight(28);

        if ($count === 0) {
            $ws->setCellValue('A'.($h + 1), 'No records match these filters.');
            $ws->getStyle('A'.($h + 1))->getFont()->setItalic(true)->getColor()->setRGB(self::MUTED);
        } else {
            $data = "A".($h + 1).":{$lastCol}{$last}";
            $ws->getStyle($data)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

            // Light banding on every other row.
            $band = new Conditional;
            $band->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition('MOD(ROW(),2)=0');
            $band->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F9FAFB');
            $band->getStyle()->getFill()->getEndColor()->setRGB('F9FAFB');
            // Status columns get their colour rules instead (some apps apply only the first matching rule).
            $statusCols = array_keys(array_filter(array_values($this->headings), fn ($hd) => str_contains(strtolower((string) $hd), 'status')));
            foreach (range(0, $cols - 1) as $i) {
                if (! in_array($i, $statusCols, true)) {
                    $c = Coordinate::stringFromColumnIndex($i + 1);
                    $ws->getStyle("{$c}".($h + 1).":{$c}{$last}")->setConditionalStyles([$band]);
                }
            }

            foreach (array_values($this->headings) as $i => $heading) {
                $col = Coordinate::stringFromColumnIndex($i + 1);
                $range = "{$col}".($h + 1).":{$col}{$last}";
                $values = array_filter(array_column($this->array(), $i), fn ($v) => $v !== null && $v !== '');

                if ($values && collect($values)->every(fn ($v) => is_int($v) || is_float($v))) {
                    $ws->getStyle($range)->getNumberFormat()->setFormatCode(collect($values)->contains(fn ($v) => is_float($v)) ? '#,##0.0' : '#,##0');
                    $ws->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }

                if (str_contains(strtolower((string) $heading), 'status')) {
                    $ws->getStyle($range)->setConditionalStyles($this->statusRules($col.($h + 1)));
                }
            }
        }

        $this->fitColumns($ws);
        $ws->freezePane('A'.($h + 1));
        $ws->setAutoFilter("A{$h}:{$lastCol}{$last}");
        $ws->setSelectedCell('A'.($h + 1));

        $ws->getPageSetup()->setOrientation($cols > 6 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($h, $h);
        $ws->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.4)->setRight(0.4);
        $ws->getHeaderFooter()->setOddFooter('&L&8'.$this->title.'&R&8Page &P of &N');
    }

    /** Width from the longest value in each column (fast: no cell-by-cell auto-size). */
    private function fitColumns(Worksheet $ws): void
    {
        $rows = array_slice($this->array(), 0, 2000);
        foreach (array_values($this->headings) as $i => $heading) {
            $longest = mb_strlen((string) $heading) * 0.9;
            foreach ($rows as $row) {
                $v = $row[$i] ?? '';
                $len = is_numeric($v) ? strlen(number_format((float) $v)) : mb_strlen((string) $v);
                $longest = max($longest, $len);
            }
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth(min(48, max(9, $longest + 3)));
        }
    }

    /** One rule per colour: the cell's word (any case) is in that colour's list. */
    private function statusRules(string $firstCell): array
    {
        $rules = [];
        foreach (self::STATUS_COLORS as $color => $words) {
            $tests = implode(',', array_map(fn ($w) => 'LOWER(TRIM('.$firstCell.'))="'.$w.'"', $words));
            $rule = new Conditional;
            $rule->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition('OR('.$tests.')');
            $rule->getStyle()->getFont()->setBold(true)->getColor()->setRGB($color);
            $rules[] = $rule;
        }

        return $rules;
    }
}
