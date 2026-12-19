<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class UniversalReportXlsxExport implements WithMultipleSheets
{
    public function __construct(
        private string $title,
        private array $columns,
        private array $rows,
        private array $summaryMeta = []
    ) {
    }

    public function sheets(): array
    {
        return [
            new UniversalReportSummarySheet($this->title, $this->summaryMeta, count($this->rows)),
            new UniversalReportDataSheet($this->columns, $this->rows),
        ];
    }
}
