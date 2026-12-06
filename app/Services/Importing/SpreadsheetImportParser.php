<?php

namespace App\Services\Importing;

use PhpOffice\PhpSpreadsheet\IOFactory;

class SpreadsheetImportParser
{
    /**
     * Normalize a header string and apply module aliases.
     */
    public function normalizeHeader(string $header, array $aliases = []): string
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', $header)));
        if (isset($aliases[$clean])) {
            return $aliases[$clean];
        }

        return str_replace([' ', '-', '/'], '_', $clean);
    }

    /**
     * Check whether an entire spreadsheet row is blank.
     */
    public function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Parse a CSV or XLSX/XLS file into normalized associative rows, skipping blank rows.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<string, mixed>>, skipped_blank_rows: int}
     */
    public function parseFile(string $fullPath, array $aliases = [], array $customMapping = [], ?int $limit = null): array
    {
        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $rawRows = [];

        if (in_array($extension, ['csv', 'txt'], true)) {
            $handle = fopen($fullPath, 'r');
            if ($handle === false) {
                throw new \RuntimeException("Unable to open CSV file: {$fullPath}");
            }
            while (($row = fgetcsv($handle)) !== false) {
                $rawRows[] = $row;
            }
            fclose($handle);
        } else {
            $spreadsheet = IOFactory::load($fullPath);
            $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        }

        if (empty($rawRows)) {
            return ['headers' => [], 'rows' => [], 'skipped_blank_rows' => 0];
        }

        $headerRow = array_shift($rawRows);
        $headers = [];
        foreach ($headerRow as $idx => $rawHeader) {
            $rawStr = trim((string) ($rawHeader ?? ''));
            if ($rawStr === '') {
                $headers[$idx] = "col_{$idx}";
                continue;
            }

            if (isset($customMapping[$rawStr])) {
                $headers[$idx] = (string) $customMapping[$rawStr];
            } else {
                $headers[$idx] = $this->normalizeHeader($rawStr, $aliases);
            }
        }

        $rows = [];
        $skippedBlank = 0;

        foreach ($rawRows as $rowIdx => $rawRow) {
            if ($this->isBlankRow($rawRow)) {
                $skippedBlank++;
                continue;
            }

            $assoc = ['__row_number' => $rowIdx + 2];
            foreach ($headers as $colIdx => $fieldKey) {
                $val = $rawRow[$colIdx] ?? null;
                $assoc[$fieldKey] = is_string($val) ? trim($val) : $val;
            }

            $rows[] = $assoc;
            if ($limit !== null && count($rows) >= $limit) {
                break;
            }
        }

        return [
            'headers' => array_values($headers),
            'rows' => $rows,
            'skipped_blank_rows' => $skippedBlank,
        ];
    }
}
