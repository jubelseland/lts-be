<?php

namespace App\Filament\App\Resources\Squads\Pages;

use App\Enums\ImportKind;
use App\Filament\App\Resources\Pages\Concerns\HasImportWizard;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Widgets\TeamSummaryStats;
use App\Imports\ImportWizardConfig;
use App\Models\Squad;
use App\Models\StudentSquadMembership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageSquads extends ManageTenantRecords
{
    use HasImportWizard;

    protected static string $resource = SquadResource::class;

    protected function canRunImport(): bool
    {
        return self::canAssign();
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [TeamSummaryStats::class];
    }

    public function getHeaderWidgetsColumns(): int
    {
        return 1;
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            Action::make('exportTeams')
                ->label('Export Data')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->modalHeading('Export Data Siswa berdasarkan Tim')
                ->modalDescription('Pilih semua Tim atau hanya Tim tertentu dari data yang tersedia.')
                ->modalSubmitActionLabel('Export')
                ->schema([
                    Radio::make('scope')
                        ->label('Pilihan Tim')
                        ->options([
                            'all' => 'Semua Tim',
                            'selected' => 'Pilih Tim tertentu',
                        ])
                        ->default('all')
                        ->live()
                        ->required()
                        ->validationMessages([
                            'required' => 'Pilihan cakupan export wajib dipilih.',
                        ]),
                    CheckboxList::make('squads')
                        ->label('Pilih Tim untuk export individu')
                        ->options(fn (): array => static::exportSquadOptions())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => $get('scope') === 'selected')
                        ->required(fn (Get $get): bool => $get('scope') === 'selected')
                        ->validationMessages([
                            'required' => 'Pilih minimal satu tim untuk di-export.',
                        ]),
                ])
                ->visible(fn (): bool => SquadResource::canViewAny())
                ->action(function (array $data): void {
                    $parameters = [];

                    if (($data['scope'] ?? 'all') === 'selected') {
                        $parameters['squads'] = $data['squads'] ?? [];
                    }

                    redirect()->to(route('teams.students.export-all', $parameters));
                }),
            $this->importWizardAction('importStudentsGlobally', 'Import Siswa ke Tim', new ImportWizardConfig(
                kind: ImportKind::GlobalSquadStudent,
                modalHeading: 'Import Siswa ke Tim',
                modalDescription: 'Gunakan satu template untuk memasukkan siswa ke banyak Tim. Kode Tim pada setiap baris menentukan Tim tujuan. Hanya baris yang valid yang diimpor; baris bermasalah dilewati dan bisa diimpor ulang setelah diperbaiki.',
                templateUrl: route('teams.students.global-import-template'),
                templateDescription: 'Satu template dapat digunakan untuk banyak Tim. Hanya sheet pertama yang diproses.',
                uploadDescription: 'Isi kode Tim dan kode siswa 6 angka dari Data Siswa. Kode siswa harus berasal dari Akademi yang sama dan bersifat tetap.',
                fileLabel: 'File Excel siswa',
                uploadHelper: 'Sheet pertama harus Data Siswa Tim. Gunakan Kode siswa dari daftar atau export Data Siswa. Sheet Contoh Data dan Petunjuk tidak diproses.',
                submitLabel: 'Import Siswa',
                columns: [
                    ['label' => 'Kode Tim', 'key' => 'team_code', 'mono' => true],
                    ['label' => 'Nama Tim', 'key' => 'team_name', 'strong' => true],
                    ['label' => 'Kode siswa', 'key' => 'student_code', 'mono' => true],
                    ['label' => 'Nama siswa', 'key' => 'student_name'],
                    ['label' => 'Tanggal mulai', 'key' => 'start_date'],
                    ['label' => 'Catatan', 'key' => 'notes'],
                ],
                readyLabel: 'Siap ditambahkan',
            ))->visible(fn (): bool => $this->canRunImport()),
        ];
    }

    /** @return array<string, string> */
    public static function exportSquadOptions(): array
    {
        return SquadResource::getEloquentQuery()
            ->select(['id', 'tenant_id', 'age_class_id', 'name'])
            ->with('ageClass:id,name,age')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (Squad $squad): array {
                $ageClass = $squad->ageClass;
                $label = $ageClass?->name ?? 'Kelompok usia belum diatur';

                if ($ageClass?->age !== null) {
                    $label .= ' (U-' . $ageClass->age . ')';
                }

                return [$squad->id => $squad->name . ' — ' . $label];
            })
            ->all();
    }

    protected function getTableQuery(): Builder
    {
        return SquadResource::getEloquentQuery()
            ->with('ageClass')
            ->withCount([
                'memberships as active_members_count' => fn (Builder $query): Builder => $query
                    ->where('status', StudentSquadMembership::STATUS_ACTIVE),
            ]);
    }

    private static function canAssign(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.student.assign'));
    }
}
