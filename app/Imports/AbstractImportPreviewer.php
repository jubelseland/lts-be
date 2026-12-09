<?php

namespace App\Imports;

use App\Imports\Contracts\PreviewableImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

abstract class AbstractImportPreviewer
{
    /**
     * @return array{rows: array<int, array<string, mixed>>, valid_count: int, invalid_count: int, total_rows: int, is_valid: bool, can_import: bool, errors: array<int, string>}
     */
    public function preview(User $actor, UploadedFile | string $file): array
    {
        return $this->inspect($actor, $file)->toPreview();
    }

    public function inspect(User $actor, UploadedFile | string $file): ImportInspection
    {
        $import = $this->makeImport($actor);
        $sheetRows = Excel::toCollection($import, $file)->get(0, collect());
        $totalRows = $sheetRows->count();
        $maxRows = (int) config('imports.max_rows', 1000);

        if ($totalRows === 0) {
            return new ImportInspection([], [], [$this->emptyFileMessage()], 0);
        }

        if ($totalRows > $maxRows) {
            return new ImportInspection([], [], [
                "File berisi {$totalRows} baris. Maksimal {$maxRows} baris per import, silakan pecah file menjadi beberapa bagian.",
            ], $totalRows);
        }

        $rows = $sheetRows
            ->map(fn (Collection $row, int $index): array => $import->prepareForValidation($row->all(), $index))
            ->all();
        $fieldErrorsByRow = $this->validationErrorsByRow($import, $rows);
        $evaluated = $this->evaluateRows($actor, $rows, $fieldErrorsByRow);
        $previewRows = [];
        $validRows = [];
        $position = 0;

        foreach ($rows as $index => $row) {
            $previewRow = $evaluated[$index] ?? [];
            $errors = array_values(array_unique($previewRow['errors'] ?? []));
            $isValid = $errors === [];

            $previewRows[] = [
                'row_number' => $position + 2,
                ...$previewRow,
                'errors' => $errors,
                'is_valid' => $isValid,
                ...($isValid ? [] : ['source' => $row]),
            ];

            if ($isValid) {
                $validRows[$position] = $row;
            }

            $position++;
        }

        return new ImportInspection($previewRows, $validRows, [], $totalRows);
    }

    abstract protected function makeImport(User $actor): PreviewableImport;

    abstract protected function emptyFileMessage(): string;

    /**
     * Menghasilkan data tampilan dan error tambahan (di luar aturan validasi bawaan) per baris.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, array<string, array<int, string>>>  $fieldErrorsByRow  error aturan validasi per indeks baris lalu per field
     * @return array<int, array<string, mixed>> kunci = indeks baris; wajib memuat `errors`
     */
    abstract protected function evaluateRows(User $actor, array $rows, array $fieldErrorsByRow): array;

    /**
     * @param  array<string, array<int, string>>  $fieldErrors
     * @return array<int, string>
     */
    protected function flattenErrors(array $fieldErrors): array
    {
        return array_merge([], ...array_values($fieldErrors));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, array<int, string>>>
     */
    private function validationErrorsByRow(PreviewableImport $import, array $rows): array
    {
        $rules = [];

        foreach ($import->rules() as $field => $fieldRules) {
            $rules['*.' . $field] = $fieldRules;
        }

        $validator = Validator::make($rows, $rules, $import->customValidationMessages());
        $fieldErrorsByRow = [];

        foreach ($validator->errors()->messages() as $key => $messages) {
            if (preg_match('/^(\d+)\.(.+)$/', $key, $matches) === 1) {
                $fieldErrorsByRow[(int) $matches[1]][$matches[2]] = array_values($messages);
            }
        }

        return $fieldErrorsByRow;
    }
}
