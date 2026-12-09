<?php

namespace App\Imports\Contracts;

use Maatwebsite\Excel\Concerns\Import;

/**
 * Import yang aturan validasi dan normalisasinya dipakai ulang oleh previewer.
 */
interface PreviewableImport extends Import, ImportsPreparedRows
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array;

    /** @return array<string, string> */
    public function customValidationMessages(): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForValidation(array $data, int $index): array;
}
