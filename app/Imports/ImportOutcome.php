<?php

namespace App\Imports;

use App\Enums\ImportKind;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Ringkasan akhir import: berapa baris masuk, berapa dilewati, dan tautan laporan.
 */
final readonly class ImportOutcome
{
    /**
     * @param  array<int, array{row_number: int, message: string}>  $writeFailures
     */
    public function __construct(
        public ImportKind $kind,
        public int $imported,
        public int $invalidSkipped,
        public array $writeFailures,
        public ?string $reportToken,
    ) {}

    public function skipped(): int
    {
        return $this->invalidSkipped + count($this->writeFailures);
    }

    public function title(): string
    {
        $label = $this->kind->label();

        return match (true) {
            $this->imported === 0 => "Import {$label} tidak ada yang masuk",
            $this->skipped() === 0 => "Import {$label} berhasil",
            default => "Import {$label} selesai sebagian",
        };
    }

    public function message(): string
    {
        return match (true) {
            $this->imported === 0 => "Seluruh {$this->skipped()} baris belum valid. Perbaiki baris yang ditandai lalu unggah ulang.",
            $this->skipped() === 0 => "{$this->imported} baris berhasil diimpor.",
            default => "{$this->imported} baris berhasil diimpor, {$this->skipped()} baris dilewati. Unduh baris yang dilewati, perbaiki, lalu import ulang hanya baris tersebut.",
        };
    }

    public function reportUrl(): ?string
    {
        return $this->reportToken === null
            ? null
            : route('imports.error-report', ['token' => $this->reportToken]);
    }

    public function notification(): Notification
    {
        $notification = Notification::make()->title($this->title())->body($this->message());

        if ($this->imported === 0) {
            $notification->danger();
        } elseif ($this->skipped() === 0) {
            return $notification->success();
        } else {
            $notification->warning()->persistent();
        }

        $reportUrl = $this->reportUrl();

        if ($reportUrl === null) {
            return $notification;
        }

        return $notification->actions([
            Action::make('downloadReport')
                ->label('Unduh baris bermasalah')
                ->url($reportUrl, shouldOpenInNewTab: true)
                ->button(),
        ]);
    }
}
