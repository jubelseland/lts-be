<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Enums\ImportKind;
use App\Filament\App\Resources\Pages\Concerns\HasImportWizard;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Students\StudentResource;
use App\Imports\ImportWizardConfig;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageStudents extends ManageTenantRecords
{
    use ExposesTableToWidgets;
    use HasImportWizard;

    protected static string $resource = StudentResource::class;

    protected function canRunImport(): bool
    {
        return StudentResource::canCreate();
    }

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
            $this->importWizardAction('importStudents', 'Import Siswa', new ImportWizardConfig(
                kind: ImportKind::Student,
                modalHeading: 'Import Data Siswa',
                modalDescription: 'Unduh template, isi data siswa, lalu unggah file Excel. Periksa preview dan password sebelum mengimpor. Hanya baris yang valid yang diimpor; baris bermasalah dilewati dan bisa diimpor ulang setelah diperbaiki. Kolom bertanda * wajib diisi.',
                templateUrl: route('students.import-template'),
                templateDescription: 'Gunakan sheet Data Siswa untuk mengisi data. Sheet Contoh Data berisi contoh pengisian. Status siswa otomatis Diterima dan Aktif, lalu sistem membuat akun baru.',
                uploadDescription: 'Unggah sheet pertama setelah selesai diisi. Format XLSX, XLS, atau CSV; ukuran maksimal 10 MB.',
                fileLabel: 'File Excel siswa',
                uploadHelper: 'Sheet contoh dan petunjuk tidak diproses.',
                submitLabel: 'Import Siswa',
                columns: [
                    ['label' => 'Nama', 'key' => 'name', 'strong' => true],
                    ['label' => 'Tanggal lahir', 'key' => 'birth_date'],
                    ['label' => 'Tempat lahir', 'key' => 'birth_place'],
                    ['label' => 'Agama', 'key' => 'religion'],
                    ['label' => 'Jenis kelamin', 'key' => 'gender'],
                    ['label' => 'Alamat', 'key' => 'address'],
                    ['label' => 'No. telepon', 'key' => 'phone'],
                    ['label' => 'NIK', 'key' => 'nik', 'mono' => true],
                    ['label' => 'NIS/NISN', 'key' => 'nisn', 'mono' => true],
                    ['label' => 'Sekolah asal', 'key' => 'origin_school'],
                    ['label' => 'Tanggal bergabung', 'key' => 'join_date'],
                    ['label' => 'Email akun', 'key' => 'email'],
                    ['label' => 'Password awal', 'key' => 'password', 'mono' => true],
                ],
                previewHint: 'Password awal menggunakan tanggal lahir dengan format DDMMYY. Status pendaftaran menjadi Diterima dan status pemain menjadi Aktif.',
                refreshEvent: 'student-summary-updated',
            ))->visible(fn (): bool => $this->canRunImport()),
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
