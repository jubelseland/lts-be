<?php

namespace App\Filament\App\Resources\Pages\Concerns;

use App\Imports\ImportErrorReport;
use App\Imports\ImportRunner;
use App\Imports\ImportWizardConfig;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Wizard import Upload → Preview → Konfirmasi. Hanya baris yang lolos validasi
 * yang diimpor; baris bermasalah dilewati dan tersedia sebagai laporan unduhan.
 */
trait HasImportWizard
{
    /** @var array<string, mixed> */
    public array $importPreview = [];

    public ?string $importPreviewError = null;

    public ?string $importErrorReportToken = null;

    abstract protected function canRunImport(): bool;

    public function canImportPreview(): bool
    {
        return ($this->importPreview['can_import'] ?? false) === true;
    }

    protected function importWizardAction(string $name, string $label, ImportWizardConfig $config): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading($config->modalHeading)
            ->modalDescription($config->modalDescription)
            ->modalWidth('7xl')
            ->beforeFormFilled(fn () => $this->resetImportPreview())
            ->modalSubmitActionLabel($config->submitLabel)
            ->modalSubmitAction(fn (Action $action): Action => $action
                ->disabled(fn (): bool => ! $this->canImportPreview()))
            ->steps([
                Step::make('Upload')
                    ->description('Unduh template dan unggah file')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->schema([
                        Section::make('Unduh template')
                            ->description($config->templateDescription)
                            ->schema([
                                SchemaActions::make([
                                    Action::make('downloadTemplate')
                                        ->label('Unduh Template Excel')
                                        ->icon(Heroicon::OutlinedArrowDownTray)
                                        ->color('gray')
                                        ->url($config->templateUrl, shouldOpenInNewTab: true),
                                ])->fullWidth(),
                            ]),
                        Section::make('Unggah file')
                            ->description($config->uploadDescription)
                            ->schema([
                                FileUpload::make('file')
                                    ->label($config->fileLabel)
                                    ->live()
                                    ->afterStateUpdated(fn (mixed $state) => $this->refreshImportPreview($config, $state))
                                    ->acceptedFileTypes([
                                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                        'application/vnd.ms-excel',
                                        'text/csv',
                                    ])
                                    ->storeFiles(false)
                                    ->maxSize(10240)
                                    ->required()
                                    ->helperText($config->uploadHelper),
                            ]),
                    ]),
                Step::make('Preview')
                    ->description('Tinjau baris yang akan diimpor dan yang dilewati')
                    ->icon(Heroicon::OutlinedEye)
                    ->schema([
                        SchemaView::make('filament.app.imports.preview')
                            ->viewData(fn (): array => $this->importViewData($config)),
                    ]),
                Step::make('Konfirmasi')
                    ->description('Konfirmasi sebelum mengimpor')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->schema([
                        SchemaView::make('filament.app.imports.confirmation')
                            ->viewData(fn (): array => $this->importViewData($config)),
                    ]),
            ])
            ->action(fn (array $data) => $this->runImportWizard($config, $data));
    }

    /** @return array<string, mixed> */
    protected function importViewData(ImportWizardConfig $config): array
    {
        return [
            'preview' => $this->importPreview,
            'previewError' => $this->importPreviewError,
            'columns' => $config->columns,
            'unit' => $config->kind->label(),
            'hint' => $config->previewHint,
            'readyLabel' => $config->readyLabel,
            'reportUrl' => $this->importErrorReportToken !== null
                ? route('imports.error-report', ['token' => $this->importErrorReportToken])
                : null,
            'displayLimit' => (int) config('imports.preview_display_limit', 100),
            'queueThreshold' => (int) config('imports.queue_threshold', 200),
        ];
    }

    protected function resetImportPreview(): void
    {
        $this->importPreview = [];
        $this->importPreviewError = null;
        $this->importErrorReportToken = null;
    }

    protected function refreshImportPreview(ImportWizardConfig $config, mixed $file): void
    {
        $this->resetImportPreview();

        if (is_array($file)) {
            $file = reset($file);
        }

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $user = auth()->user();

        abort_unless($user instanceof User && $this->canRunImport(), 403);

        try {
            $inspection = app(ImportRunner::class)->inspect($config->kind, $user, $file);

            $this->importPreview = $inspection->toPreview();
            $this->importErrorReportToken = app(ImportErrorReport::class)
                ->store($config->kind, $user, $inspection->invalidReportRows());
        } catch (Throwable $exception) {
            Log::warning('Import preview failed.', ['kind' => $config->kind->value, 'exception_class' => $exception::class]);

            $this->importPreviewError = 'File tidak dapat dibaca. Periksa format dan isi file Excel.';
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function runImportWizard(ImportWizardConfig $config, array $data): void
    {
        $user = auth()->user();

        abort_unless($user instanceof User && $this->canRunImport(), 403);

        $file = $data['file'] ?? null;

        if (is_array($file)) {
            $file = reset($file);
        }

        if (! $file instanceof TemporaryUploadedFile) {
            Notification::make()->danger()->title('File Excel tidak ditemukan')->send();

            return;
        }

        $label = $config->kind->label();
        $runner = app(ImportRunner::class);

        try {
            $inspection = $runner->inspect($config->kind, $user, $file);

            if (! $inspection->canImport()) {
                $this->importPreview = $inspection->toPreview();

                Notification::make()
                    ->danger()
                    ->title("Import {$label} belum dapat dijalankan")
                    ->body($inspection->errors[0] ?? 'Tidak ada baris yang lolos validasi. Perbaiki file lalu unggah ulang.')
                    ->send();

                return;
            }

            if ($runner->shouldRunInBackground($inspection)) {
                $runner->dispatchInBackground($config->kind, $user, $file);

                Notification::make()
                    ->info()
                    ->title("Import {$label} diproses di latar belakang")
                    ->body("{$inspection->validCount()} baris valid akan diimpor dan {$inspection->invalidCount()} baris belum valid akan dilewati. Hasilnya dikirim lewat notifikasi.")
                    ->send();

                $this->resetImportPreview();

                return;
            }

            $outcome = $runner->importInspection($config->kind, $user, $inspection);
        } catch (Throwable $exception) {
            Log::error('Import failed.', ['kind' => $config->kind->value, 'exception' => $exception]);

            Notification::make()
                ->danger()
                ->title("Import {$label} gagal")
                ->body('Periksa kembali data pada file Excel lalu coba lagi.')
                ->send();

            return;
        }

        $outcome->notification()->send();

        $this->resetImportPreview();

        if ($config->refreshEvent !== null) {
            $this->dispatch($config->refreshEvent);
        }
    }
}
