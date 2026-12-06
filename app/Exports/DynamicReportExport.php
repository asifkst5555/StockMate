<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DynamicReportExport implements FromArray, WithHeadings
{
    public function __construct(
        private array $headings,
        private array $rows
    ) {
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        $ordered = [];
        foreach ($this->rows as $row) {
            $line = [];
            foreach ($this->headings as $col) {
                $line[] = $row[$col] ?? '';
            }
            $ordered[] = $line;
        }

        return $ordered;
    }
}
