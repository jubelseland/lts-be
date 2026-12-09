<?php

namespace App\Imports;

use App\Enums\ImportKind;
use App\Jobs\RunImportJob;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menjalankan import dengan aturan: hanya baris valid yang ditulis, baris
 * bermasalah dilewati dan dicatat ke laporan agar bisa diperbaiki dan diimpor ulang.
 */
class ImportRunner
{
    public const STORAGE_DISK = 'local';

    public const STORAGE_DIRECTORY = 'temp-imports';

    public function __construct(private readonly ImportErrorReport $reports) {}

    public function inspect(ImportKind $kind, User $actor, UploadedFile | string $file): ImportInspection
    {
        return $kind->previewer()->inspect($actor, $file);
    }

    public function shouldRunInBackground(ImportInspection $inspection): bool
    {
        return $inspection->validCount() > (int) config('imports.queue_threshold', 200);
    }

    /**
     * Menyimpan file lalu mengantrekan import. File dihapus oleh job setelah selesai.
     */
    public function dispatchInBackground(ImportKind $kind, User $actor, UploadedFile $file): void
    {
        $path = $file->storeAs(
            self::STORAGE_DIRECTORY,
            Str::uuid() . '.' . ($file->getClientOriginalExtension() ?: 'xlsx'),
            self::STORAGE_DISK,
        );

        RunImportJob::dispatch($kind, (string) $actor->getKey(), (string) $path);
    }

    public function importInspection(ImportKind $kind, User $actor, ImportInspection $inspection): ImportOutcome
    {
        $result = $inspection->canImport()
            ? $kind->importer($actor)->importPreparedRows($inspection->validRows)
            : new ImportResult(0);

        $reportRows = $inspection->invalidReportRows();
        $writeFailures = [];

        foreach ($result->failures as $failure) {
            $writeFailures[] = ['row_number' => $failure['row_number'], 'message' => $failure['message']];
            $reportRows[] = [
                'row_number' => $failure['row_number'],
                'source' => $inspection->validRows[$failure['index']] ?? [],
                'errors' => [$failure['message']],
            ];
        }

        return new ImportOutcome(
            kind: $kind,
            imported: $result->imported,
            invalidSkipped: $inspection->invalidCount(),
            writeFailures: $writeFailures,
            reportToken: $this->reports->store($kind, $actor, $reportRows),
        );
    }

    public function importStoredFile(ImportKind $kind, User $actor, string $storedPath): ImportOutcome
    {
        $disk = Storage::disk(self::STORAGE_DISK);

        try {
            $inspection = $this->inspect($kind, $actor, $disk->path($storedPath));

            return $this->importInspection($kind, $actor, $inspection);
        } finally {
            $disk->delete($storedPath);
        }
    }

    public function discardStoredFile(string $storedPath): void
    {
        Storage::disk(self::STORAGE_DISK)->delete($storedPath);
    }
}
