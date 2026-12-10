<?php

namespace App\Filament\Lts\Resources\Rosters\Schemas;

use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\Student;
use App\Services\CompetitionRosterEligibilityService;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CompetitionRosterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')->label('Kompetisi')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->where('status', CompetitionStatus::Registration)
                    ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Competition::query()->whereKey($value)->value('name') : null)
                ->afterStateUpdated(function (Set $set): void {
                    $set('competition_category_id', null);
                    $set('competition_entry_id', null);
                    $set('student_id', null);
                }),
            Select::make('competition_category_id')->label('Kelompok usia')->required()->searchable()->live()
                ->disabled(fn (Get $get): bool => blank($get('competition_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))->where('is_active', true)
                    ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
                    ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
                    ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? self::categoryLabel($value) : null)
                ->afterStateUpdated(function (Set $set): void {
                    $set('competition_entry_id', null);
                    $set('student_id', null);
                }),
            Select::make('competition_entry_id')->label('Peserta disetujui')->required()->searchable()->live()
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionEntry::query()
                    ->approved()->where('competition_category_id', $get('competition_category_id'))
                    ->where(function ($query) use ($search): void {
                        $pattern = '%' . addcslashes($search, '%_') . '%';
                        $query->where('display_name', 'like', $pattern)
                            ->orWhereHas('tenant', fn ($tenantQuery) => $tenantQuery->where('name', 'like', $pattern))
                            ->orWhereHas('tournamentTeam', fn ($teamQuery) => $teamQuery->where('name', 'like', $pattern));
                    })
                    ->with(['tenant', 'tournamentTeam'])->orderBy('display_name')->limit(50)
                    ->get()->mapWithKeys(fn (CompetitionEntry $entry): array => [
                        $entry->getKey() => $entry->participantLabel(),
                    ])->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? self::entryLabel($value) : null)
                ->afterStateUpdated(fn (Set $set): mixed => $set('student_id', null)),
            Select::make('student_id')->label('Pemain dari roster tim SSB')->required()->searchable()->live()
                ->disabled(fn (Get $get): bool => blank($get('competition_entry_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => self::candidateStudents($get, $search))
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Student::query()->whereKey($value)->value('name') : null)
                ->helperText('Pemain dipilih dari data siswa yang terdaftar pada roster tim turnamen SSB.'),
            TextInput::make('jersey_number')->label('Nomor punggung (opsional)')->numeric()->integer()->minValue(1)->maxValue(99),
            TextEntry::make('eligibility_context')->label('Aturan kategori')->state(function (Get $get): string {
                $category = filled($get('competition_category_id'))
                    ? CompetitionCategory::query()->with('ageGroup')->whereKey((string) $get('competition_category_id'))->first()
                    : null;

                if (! $category) {
                    return 'Pilih kategori untuk melihat kelompok usia dan batas pemain per tim.';
                }

                $ageGroup = $category->ageGroup;
                $age = $ageGroup ? $ageGroup->name . ' (' . $ageGroup->age . ' tahun)' : 'Kelompok usia belum diatur';
                $capacity = $category->max_roster_size === null ? 'tanpa batas jumlah pemain' : 'maksimal ' . $category->max_roster_size . ' pemain';

                return $age . '; ' . $capacity . '. Usia tim harus sesuai dengan kelompok usia kompetisi.';
            })->columnSpanFull(),
            TextEntry::make('student_eligibility_context')->label('Pemeriksaan awal pemain')
                ->state(fn (Get $get): string => self::studentEligibilityContext($get))
                ->visible(fn (Get $get): bool => filled($get('student_id')))
                ->columnSpanFull(),
        ]);
    }

    private static function studentEligibilityContext(Get $get): string
    {
        $entry = filled($get('competition_entry_id'))
            ? CompetitionEntry::query()->with(['category.competition', 'tenant', 'tournamentTeam'])->whereKey((string) $get('competition_entry_id'))->first()
            : null;
        $student = filled($get('student_id')) ? Student::query()->find((string) $get('student_id')) : null;

        if (! $entry || ! $student) {
            return 'Pilih peserta dan siswa untuk memeriksa kelayakan awal.';
        }

        $result = app(CompetitionRosterEligibilityService::class)->check($entry, $student);
        $category = $entry->category;
        $membershipLabel = $result->eligible
            ? 'Siswa aktif pada roster ' . $entry->participantLabel()
            : 'Siswa perlu diperiksa terhadap roster tim dan kelompok usianya';
        $lines = [
            'Usia tim: ' . ($category->ageGroup?->name ?? 'belum diatur') . ' · pemain harus terdaftar pada roster tim yang kelompok usianya cocok.',
            'Roster tim: ' . $membershipLabel,
            'Hasil awal: ' . ($result->eligible ? 'lulus' : implode(' ', $result->failureMessages())),
        ];

        if (auth('lts')->user()?->hasPermission('rosters.verify')) {
            $documentCount = $student->documents()->count();
            $lines[] = 'Dokumen pendukung siswa: ' . $documentCount . ' berkas tersedia untuk petugas verifikasi.';
        }

        return implode("\n", $lines);
    }

    /** @return array<string, string> */
    private static function candidateStudents(Get $get, string $search): array
    {
        $entry = filled($get('competition_entry_id'))
            ? CompetitionEntry::query()->with(['category.competition', 'tenant.settings', 'tournamentTeam.ageClass', 'tournamentTeam.squad.ageClass'])->whereKey((string) $get('competition_entry_id'))->first()
            : null;

        $team = $entry?->tournamentTeam;
        $ageClass = $team?->resolvedAgeClass();

        if (! $team || $entry->tenant_id === null || ($team->squad_id === null && $ageClass === null)) {
            return [];
        }

        $today = TenantTimezone::todayForTenant($entry->tenant);
        $referenceDate = $entry->category->competition->starts_on?->toDateString() ?? $today->toDateString();
        $rosteredStudentIds = CompetitionRoster::query()
            ->whereHas('entry', fn ($query) => $query->whereKey($entry->getKey()))
            ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
            ->pluck('student_id');

        $query = Student::query()
            ->where('tenant_id', $entry->tenant_id)
            ->where('registration_status', 'accepted')
            ->where('player_status', 'active')
            ->whereNotIn('id', $rosteredStudentIds)
            ->whereHas('tournamentRosters', fn ($query) => $query->where('tournament_team_id', $entry->tournament_team_id));

        if ($team->squad_id !== null) {
            $query->whereHas('squadMemberships', fn ($query) => $query->active()
                ->where('squad_id', $team->squad_id)
                ->whereDate('starts_at', '<=', $referenceDate)
                ->where(fn ($membershipQuery) => $membershipQuery->whereNull('ends_at')->orWhereDate('ends_at', '>=', $referenceDate)));
        } elseif ($ageClass !== null) {
            $birthDateRange = StudentAge::birthDateRangeForAge($ageClass->age, $today);
            $query->whereBetween('birth_date', [$birthDateRange['from'], $birthDateRange['to']]);
        }

        return $query
            ->where(fn ($query) => $query
                ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
                ->orWhere('student_code', 'like', '%' . addcslashes($search, '%_') . '%'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'student_code'])
            ->mapWithKeys(fn (Student $student): array => [$student->getKey() => $student->name . ' · ' . $student->student_code])
            ->all();
    }

    private static function categoryLabel(string $categoryId): ?string
    {
        return CompetitionCategory::query()->whereKey($categoryId)->value('name');
    }

    private static function entryLabel(string $entryId): ?string
    {
        $entry = CompetitionEntry::query()->approved()->with(['tenant', 'tournamentTeam'])->whereKey($entryId)->first();

        return $entry?->participantLabel();
    }
}
