<?php

namespace App\Exports;

use App\Enums\ImportKind;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Baris import yang tidak lolos validasi, dengan kolom template yang sama sehingga
 * dapat diperbaiki lalu diunggah ulang. Nilai disimpan sebagai teks agar NIK/NISN
 * tidak berubah menjadi angka ilmiah.
 */
final class ImportErrorReportExport implements Export, FromArray, WithCustomValueBinder, WithHeadings
{
    /**
     * @param  array<int, array{row_number: int, source: array<string, mixed>, errors: array<int, string>}>  $rows
     */
    public function __construct(
        private readonly ImportKind $kind,
        private readonly array $rows,
    ) {}

    /** @return array<int, array<int, string>> */
    public function array(): array
    {
        $keys = $this->kind->templateKeys();

        return array_map(
            fn (array $row): array => [
                ...array_map(fn (string $key): string => (string) ($row['source'][$key] ?? ''), $keys),
                (string) $row['row_number'],
                implode('; ', $row['errors']),
            ],
            $this->rows,
        );
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return [...$this->kind->templateKeys(), 'baris_asal', 'keterangan_error'];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit((string) ($value ?? ''), DataType::TYPE_STRING);

        return true;
    }
}
