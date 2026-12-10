<?php

namespace App\Filament\App\Resources\Employees\Pages;

use App\Enums\ImportKind;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Filament\App\Resources\Pages\Concerns\HasImportWizard;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Imports\ImportWizardConfig;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class ManageEmployees extends ManageTenantRecords
{
    use HasImportWizard;

    protected static string $resource = EmployeeResource::class;

    protected function canRunImport(): bool
    {
        return EmployeeResource::canCreate();
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return EmployeeResource::getWidgets();
    }

    public function getHeaderWidgetsColumns(): int
    {
        return 1;
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createEmployee')
                ->label('Tambah Official/Pelatih')
                ->icon(Heroicon::OutlinedPlus)
                ->url(EmployeeResource::getUrl('create'))
                ->visible(fn (): bool => EmployeeResource::canCreate()),
            Action::make('exportEmployees')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('employees.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => EmployeeResource::canViewAny()),
            $this->importWizardAction('importEmployees', 'Import Official', new ImportWizardConfig(
                kind: ImportKind::Employee,
                modalHeading: 'Import Data Official',
                modalDescription: 'Unduh template, gunakan contoh data sebagai panduan, lalu unggah file Excel. Hanya baris yang valid yang diimpor; baris bermasalah dilewati dan bisa diimpor ulang setelah diperbaiki. Kolom bertanda * wajib diisi.',
                templateUrl: route('employees.import-template'),
                templateDescription: 'Template berisi sheet kosong, contoh data untuk semua pilihan utama, dan petunjuk pengisian. Import otomatis membuat akun baru.',
                uploadDescription: 'Format yang didukung: XLSX, XLS, atau CSV. Ukuran maksimal 10 MB.',
                fileLabel: 'File Excel Official',
                uploadHelper: 'Unggah sheet pertama dari template setelah diisi. Sheet contoh tidak diproses.',
                submitLabel: 'Import Official',
                columns: [
                    ['label' => 'Nama', 'key' => 'name', 'strong' => true],
                    ['label' => 'Role', 'key' => 'role'],
                    ['label' => 'Kode tim', 'key' => 'squad_code', 'mono' => true],
                    ['label' => 'NIK', 'key' => 'nik', 'mono' => true],
                    ['label' => 'No. KTP', 'key' => 'ktp_number', 'mono' => true],
                    ['label' => 'No. KTA', 'key' => 'kta_number', 'mono' => true],
                    ['label' => 'Lisensi', 'key' => 'license_number'],
                    ['label' => 'Telepon', 'key' => 'phone'],
                    ['label' => 'Alamat', 'key' => 'address'],
                    ['label' => 'Tanggal lahir', 'key' => 'birth_date'],
                    ['label' => 'Tempat lahir', 'key' => 'birth_place'],
                    ['label' => 'Jenis kelamin', 'key' => 'gender'],
                    ['label' => 'Agama', 'key' => 'religion'],
                    ['label' => 'Tanggal bergabung', 'key' => 'join_date'],
                    ['label' => 'Status', 'key' => 'employment_status'],
                    ['label' => 'Email akun', 'key' => 'email'],
                    ['label' => 'Password akun', 'key' => 'password', 'mono' => true],
                ],
                previewHint: 'Nomor Official dibuat otomatis setelah import. Password akun mengikuti nilai pada file.',
                refreshEvent: 'employee-summary-updated',
            ))->visible(fn (): bool => $this->canRunImport()),
        ];
    }

    /** @return array<string, array{value: mixed}> */
    protected function getExportFilters(): array
    {
        $filters = [];

        foreach (['status', 'employee_role', 'gender', 'religion'] as $filter) {
            $value = data_get($this->tableFilters, "{$filter}.value");

            if (filled($value)) {
                $filters[$filter] = ['value' => $value];
            }
        }

        return $filters;
    }
}
