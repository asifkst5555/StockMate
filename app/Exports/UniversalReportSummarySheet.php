<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class UniversalReportSummarySheet implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        private string $title,
        private array $summaryMeta,
        private int $rowCount
    ) {
    }

    public function title(): string
    {
        return 'Summary';
    }

    public function headings(): array
    {
        return ['Field', 'Value'];
    }

    public function array(): array
    {
        $rows = [
            ['Report Title', $this->title],
            ['Store', $this->summaryMeta['store_name'] ?? 'StockMate'],
            ['Generated At', $this->summaryMeta['generated_at'] ?? now()->format('Y-m-d H:i:s')],
            ['Total Matching Rows', $this->rowCount],
        ];

        foreach (($this->summaryMeta['filters'] ?? []) as $filter) {
            $rows[] = [
                'Filter: ' . ($filter['label'] ?? 'Filter'),
                (string) ($filter['value'] ?? ''),
            ];
        }

        foreach (($this->summaryMeta['totals'] ?? []) as $label => $val) {
            $rows[] = [
                'Total: ' . $label,
                is_numeric($val) ? (float) $val : (string) $val,
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getStyle('A1:B1')->getFont()->setBold(true);
                $sheet->getStyle('A1:B1')->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFFFF7ED');
                $sheet->freezePane('A2');
            },
        ];
    }
}
