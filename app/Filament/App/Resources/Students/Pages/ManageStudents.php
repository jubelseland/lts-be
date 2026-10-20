<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Students\StudentResource;
use App\Imports\StudentImport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException as IlluminateValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\Failure;
use Maatwebsite\Excel\Validators\ValidationException;
use Throwable;

class ManageStudents extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = StudentResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return StudentResource::getWidgets();
    }

    public function getHeaderWidgetsColumns(): int
    {
        return 1;
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createStudent')
                ->label('Tambah Siswa')
                ->icon(Heroicon::OutlinedPlus)
                ->url(StudentResource::getUrl('create'))
                ->visible(fn (): bool => StudentResource::canCreate()),
            Action::make('exportStudents')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('students.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => StudentResource::canViewAny()),
            Action::make('importStudents')
                ->label('Import Siswa')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->modalHeading('Import Data Siswa')
                ->modalDescription('Unduh template, isi data siswa, lalu unggah file Excel. Kolom bertanda * wajib diisi. Import otomatis menetapkan status Diterima dan Aktif serta membuat akun siswa baru.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Import Siswa')
                ->schema([
                    Section::make('1. Unduh template')
                        ->description('Gunakan sheet Data Siswa untuk mengisi data baru. Sheet Contoh Data berisi contoh pengisian. Status siswa otomatis Diterima dan Aktif, lalu sistem membuat akun baru.')
                        ->schema([
                            SchemaActions::make([
                                Action::make('downloadTemplate')
                                    ->label('Unduh Template Excel')
                                    ->icon(Heroicon::OutlinedArrowDownTray)
                                    ->color('gray')
                                    ->url(route('students.import-template'), shouldOpenInNewTab: true),
                            ])->fullWidth(),
                        ]),
                    Section::make('2. Unggah file')
                        ->description('Format yang didukung: XLSX, XLS, atau CSV. Ukuran maksimal 10 MB (tidak ada batas minimum).')
                        ->schema([
                            FileUpload::make('file')
                                ->label('File Excel siswa')
                                ->acceptedFileTypes([
                                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                    'application/vnd.ms-excel',
                                    'text/csv',
                                ])
                                ->storeFiles(false)
                                ->maxSize(10240)
                                ->required()
                                ->helperText('Unggah sheet pertama (Data Siswa) setelah diisi. Sheet contoh dan petunjuk tidak diproses. Format: XLSX, XLS, CSV. Ukuran maksimal 10 MB.'),
                        ]),
                ])
                ->action(function (array $data, Component $livewire): void {
                    $user = auth()->user();

                    abort_unless($user instanceof User && StudentResource::canCreate(), 403);

                    $file = $data['file'] ?? null;

                    if (! $file instanceof TemporaryUploadedFile) {
                        Notification::make()
                            ->danger()
                            ->title('File Excel tidak ditemukan')
                            ->send();

                        return;
                    }

                    $import = new StudentImport($user);

                    try {
                        Excel::import($import, $file);
                    } catch (ValidationException $exception) {
                        $details = collect($exception->failures())
                            ->take(3)
                            ->map(fn (Failure $failure): string => "Baris {$failure->row()}: " . implode(', ', $failure->errors()))
                            ->implode(' | ');

                        Notification::make()
                            ->danger()
                            ->title('Import siswa gagal')
                            ->body($details ?: 'Periksa kembali format dan isi file Excel.')
                            ->send();

                        return;
                    } catch (IlluminateValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Import siswa gagal')
                            ->body(collect($exception->errors())->flatten()->take(3)->implode(' | '))
                            ->send();

                        return;
                    } catch (Throwable $exception) {
                        Log::error('Student import failed.', ['exception' => $exception]);

                        Notification::make()
                            ->danger()
                            ->title('Import siswa gagal')
                            ->body('Periksa kembali data pada file Excel lalu coba lagi.')
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Import siswa berhasil')
                        ->body("{$import->importedRows()} siswa berhasil ditambahkan.")
                        ->send();

                    $livewire->dispatch('student-summary-updated');
                })
                ->visible(fn (): bool => StudentResource::canCreate()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        if (filled(data_get($this->tableFilters, 'date_range.from')) || filled(data_get($this->tableFilters, 'date_range.until'))) {
            $filters['date_range'] = [
                'from' => data_get($this->tableFilters, 'date_range.from'),
                'until' => data_get($this->tableFilters, 'date_range.until'),
            ];
        }

        foreach (['squad_id', 'age_group', 'registration_status', 'player_status'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = [
                    'value' => data_get($this->tableFilters, "{$filter}.value"),
                ];
            }
        }

        return $filters;
    }
}
