<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class UniversalReportDataSheet implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    public function __construct(
        private array $columns,
        private array $rows
    ) {
    }

    public function title(): string
    {
        return 'Report Data';
    }

    public function headings(): array
    {
        return array_map(fn ($col) => (string) ($col['label'] ?? $col['key'] ?? ''), $this->columns);
    }

    public function array(): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            $line = [];
            foreach ($this->columns as $col) {
                $key = $col['key'] ?? '';
                $raw = $row[$key] ?? '';
                $type = $col['type'] ?? 'string';
                if (($type === 'number' || $type === 'currency') && is_numeric($raw)) {
                    $line[] = (float) $raw;
                } elseif (is_numeric($raw) && ($col['align'] ?? '') === 'right') {
                    $line[] = (float) $raw;
                } else {
                    $line[] = self::neutralizeFormula((string) $raw);
                }
            }
            $out[] = $line;
        }

        return $out;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $colCount = max(1, count($this->columns));
                $lastCol = Coordinate::stringFromColumnIndex($colCount);
                $sheet = $event->sheet->getDelegate();

                $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
                $sheet->getStyle("A1:{$lastCol}1")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFFFF7ED');
                $sheet->freezePane('A2');
                $sheet->setAutoFilter("A1:{$lastCol}1");
            },
        ];
    }

    public static function neutralizeFormula(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }
}
