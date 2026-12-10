<?php

namespace App\Imports;

/**
 * Hasil pemeriksaan file import: baris untuk preview, baris valid yang siap
 * ditulis, dan error umum pada file.
 */
final readonly class ImportInspection
{
    /**
     * @param  array<int, array<string, mixed>>  $previewRows
     * @param  array<int, array<string, mixed>>  $validRows  baris valid yang sudah dinormalisasi, kunci = indeks baris pada file
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public array $previewRows,
        public array $validRows,
        public array $errors,
        public int $totalRows,
    ) {}

    public function validCount(): int
    {
        return count($this->validRows);
    }

    public function invalidCount(): int
    {
        return count($this->previewRows) - count($this->validRows);
    }

    public function canImport(): bool
    {
        return $this->errors === [] && $this->validRows !== [];
    }

    /**
     * Baris yang gagal validasi, dalam bentuk siap dimasukkan ke laporan.
     *
     * @return array<int, array{row_number: int, source: array<string, mixed>, errors: array<int, string>}>
     */
    public function invalidReportRows(): array
    {
        $rows = [];

        foreach ($this->previewRows as $row) {
            if ($row['is_valid']) {
                continue;
            }

            $rows[] = [
                'row_number' => $row['row_number'],
                'source' => $row['source'] ?? [],
                'errors' => $row['errors'],
            ];
        }

        return $rows;
    }

    /**
     * State ringan untuk view preview.
     *
     * @return array{rows: array<int, array<string, mixed>>, valid_count: int, invalid_count: int, total_rows: int, is_valid: bool, can_import: bool, errors: array<int, string>}
     */
    public function toPreview(): array
    {
        return [
            'rows' => $this->previewRows,
            'valid_count' => $this->validCount(),
            'invalid_count' => $this->invalidCount(),
            'total_rows' => $this->totalRows,
            'is_valid' => $this->errors === [] && $this->totalRows > 0 && $this->invalidCount() === 0,
            'can_import' => $this->canImport(),
            'errors' => $this->errors,
        ];
    }
}
