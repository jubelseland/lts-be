<?php

namespace App\Jobs;

use App\Enums\ImportKind;
use App\Imports\ImportRunner;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunImportJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly ImportKind $kind,
        public readonly string $actorId,
        public readonly string $storedPath,
    ) {}

    public function handle(ImportRunner $runner, NotificationService $notifications): void
    {
        $actor = User::query()->find($this->actorId);

        if (! $actor instanceof User) {
            $runner->discardStoredFile($this->storedPath);

            return;
        }

        $outcome = $runner->importStoredFile($this->kind, $actor, $this->storedPath);
        $reportUrl = $outcome->reportUrl();

        $notifications->create(
            $actor,
            'import_completed',
            $outcome->title(),
            $outcome->message() . ($reportUrl !== null ? " Laporan baris bermasalah: {$reportUrl}" : ''),
            [
                'kind' => $this->kind->value,
                'imported' => $outcome->imported,
                'skipped' => $outcome->skipped(),
                'report_url' => $reportUrl,
            ],
        );
    }

    public function failed(Throwable $exception): void
    {
        app(ImportRunner::class)->discardStoredFile($this->storedPath);

        $actor = User::query()->find($this->actorId);

        if ($actor instanceof User) {
            app(NotificationService::class)->create(
                $actor,
                'import_failed',
                "Import {$this->kind->label()} gagal",
                'Terjadi kesalahan saat memproses file. Silakan coba lagi.',
                ['kind' => $this->kind->value],
            );
        }
    }
}
