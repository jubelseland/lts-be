<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Filament\App\Widgets\ScholarshipStudentSummaryStats;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\AgeClass;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use UnitEnum;

class ScholarshipStudents extends SsbListPage implements HasTable
{
    use ExposesTableToWidgets;
    use InteractsWithTable;
    use RequiresSubscriptionFeature;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Penerima Beasiswa';

    protected static ?string $title = 'Penerima Beasiswa';

    protected static ?int $navigationSort = 8;

    protected string $view = 'filament.app.pages.scholarship-students';

    public ?string $activeTab = null;

    public ?Model $parentRecord = null;

    public static function canAccess(): bool
    {
        return static::includedInPlan() && ScholarshipResource::canViewAny();
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [ScholarshipStudentSummaryStats::class];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('assignScholarshipToStudent')
                ->label('Tambah penerima beasiswa')
                ->icon(Heroicon::OutlinedPlus)
                ->schema([
                    Select::make('student_id')
                        ->label('Siswa')
                        ->options(fn (): array => static::studentSearchResults(null))
                        ->searchable()
                        ->preload()
                        ->getSearchResultsUsing(fn (?string $search): array => static::studentSearchResults($search))
                        ->getOptionLabelUsing(fn (mixed $value): ?string => static::studentOptionLabel($value))
                        ->required(),
                    Select::make('scholarship_id')
                        ->label('Beasiswa')
                        ->options(fn (): array => Scholarship::query()
                            ->where('tenant_id', auth()->user()?->tenant_id)
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->required(),
                    DatePicker::make('starts_on')
                        ->label('Mulai')
                        ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                        ->helperText('Tagihan belum dibayar yang jatuh temponya dalam masa beasiswa otomatis dipotong.')
                        ->required(),
                    DatePicker::make('ends_on')
                        ->label('Selesai')
                        ->afterOrEqual('starts_on'),
                    Toggle::make('is_active')
                        ->label('Aktif')
                        ->default(true),
                    Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(3),
                ])
                ->visible(fn (): bool => ScholarshipResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User && ScholarshipResource::canCreate(), 403);
                    abort_unless(Student::query()->where('tenant_id', $user->tenant_id)->whereKey($data['student_id'])->exists(), 404);
                    abort_unless(Scholarship::query()
                        ->where('tenant_id', $user->tenant_id)
                        ->where('is_active', true)
                        ->whereKey($data['scholarship_id'])
                        ->exists(), 404);

                    StudentScholarship::query()->create([
                        ...$data,
                        'tenant_id' => $user->tenant_id,
                    ]);

                    Notification::make()->success()->title('Penerima beasiswa ditambahkan')->send();
                }),
            Action::make('exportScholarshipStudents')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('scholarship-students.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => ScholarshipResource::canViewAny()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.student_code')->label('Kode siswa')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.name')->label('Nama siswa')->searchable()->sortable(),
                TextColumn::make('student.nisn')->label('NISN')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.nik')->label('NIK')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('scholarship.name')->label('Kategori beasiswa')->badge()->searchable(),
                TextColumn::make('starts_on')->label('Mulai')->date()->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->groups([
                Group::make('student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false),
            ])
            ->defaultGroup('student.name')
            ->groupingSettingsHidden()
            ->filters([
                static::dateRangeFilter(),
                SelectFilter::make('scholarship_id')
                    ->label('Kategori beasiswa')
                    ->options(fn (): array => Scholarship::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload(),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options(['1' => 'Aktif', '0' => 'Tidak aktif']),
                static::ageClassFilter(),
                static::squadFilter(),
            ])
            ->recordActions([
                Action::make('editStudentScholarship')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah beasiswa siswa')
                    ->modalHeading(fn (StudentScholarship $record): string => 'Ubah Beasiswa ' . ($record->getRelation('student') instanceof Student ? $record->getRelation('student')->name : 'Siswa'))
                    ->modalSubmitActionLabel('Simpan')
                    ->schema(fn (StudentScholarship $record): array => static::studentScholarshipFormComponents((string) $record->scholarship_id))
                    ->fillForm(fn (StudentScholarship $record): array => $record->only(['scholarship_id', 'starts_on', 'ends_on', 'is_active', 'notes']))
                    ->visible(fn (): bool => ScholarshipResource::canCreate())
                    ->action(function (StudentScholarship $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && ScholarshipResource::canCreate(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        abort_unless(Scholarship::query()->where('tenant_id', $user->tenant_id)->whereKey($data['scholarship_id'])->exists(), 404);

                        $record->update($data);

                        Notification::make()
                            ->success()
                            ->title('Beasiswa siswa diperbarui')
                            ->body('Tagihan belum dibayar yang jatuh temponya dalam masa beasiswa sudah disesuaikan.')
                            ->send();
                    }),
                Action::make('deleteStudentScholarship')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus beasiswa siswa')
                    ->modalHeading('Hapus beasiswa siswa')
                    ->modalDescription('Tagihan yang belum dibayar akan kembali ke nominal penuh. Tagihan yang sudah dibayar tidak berubah.')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => ScholarshipResource::canCreate())
                    ->action(function (StudentScholarship $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && ScholarshipResource::canCreate(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);

                        $record->delete();

                        Notification::make()->success()->title('Beasiswa siswa dihapus')->send();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    public static function studentScholarshipFormComponents(?string $currentScholarshipId = null): array
    {
        return [
            Select::make('scholarship_id')
                ->label('Beasiswa')
                ->options(fn (): array => Scholarship::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where(fn (Builder $query): Builder => filled($currentScholarshipId)
                        ? $query->where('is_active', true)->orWhereKey($currentScholarshipId)
                        : $query->where('is_active', true))
                    ->orderBy('name')
                    ->get(['id', 'name', 'is_active'])
                    ->mapWithKeys(fn (Scholarship $scholarship): array => [
                        $scholarship->id => $scholarship->name . ($scholarship->is_active ? '' : ' [Nonaktif]'),
                    ])
                    ->all())
                ->searchable()
                ->required(),
            DatePicker::make('starts_on')
                ->label('Mulai')
                ->helperText('Tagihan belum dibayar yang jatuh temponya dalam masa beasiswa otomatis dipotong.')
                ->required(),
            DatePicker::make('ends_on')
                ->label('Selesai')
                ->afterOrEqual('starts_on'),
            Toggle::make('is_active')
                ->label('Aktif'),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(3),
        ];
    }

    public static function ageClassFilter(): SelectFilter
    {
        return SelectFilter::make('age_class_id')
            ->label('Kelompok usia saat ini')
            ->options(fn (): array => AgeClass::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->whereHas('squads.memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where('status', StudentSquadMembership::STATUS_ACTIVE))
                ->orderBy('age')
                ->pluck('name', 'id')
                ->all())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applyAgeClassFilter($query, $data['value'] ?? null));
    }

    public static function squadFilter(): SelectFilter
    {
        return SelectFilter::make('squad_id')
            ->label('Tim siswa saat ini')
            ->options(fn (): array => Squad::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->whereHas('memberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->where('status', StudentSquadMembership::STATUS_ACTIVE))
                ->with('ageClass:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'age_class_id'])
                ->mapWithKeys(fn (Squad $squad): array => [
                    $squad->getKey() => $squad->ageClass === null ? $squad->name : "{$squad->name} â€” {$squad->ageClass->name}",
                ])
                ->all())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applySquadFilter($query, $data['value'] ?? null));
    }

    public static function applyAgeClassFilter(Builder $query, ?string $ageClassId): Builder
    {
        if (blank($ageClassId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->where('age_class_id', $ageClassId)));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        if (blank($squadId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->where('squad_id', $squadId)
            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                ->where('tenant_id', auth()->user()?->tenant_id)));
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang masa beasiswa')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(1)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data));
    }

    /** @param array<string, mixed>|string|null $dateFrom */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        return $query->when(
            filled($dateFrom) || filled($dateUntil),
            fn (Builder $scholarshipQuery): Builder => $scholarshipQuery
                ->when(filled($dateFrom), fn (Builder $query): Builder => $query->where(function (Builder $rangeQuery) use ($dateFrom): Builder {
                    return $rangeQuery->whereNull('ends_on')->orWhereDate('ends_on', '>=', $dateFrom);
                }))
                ->when(filled($dateUntil), fn (Builder $query): Builder => $query->whereDate('starts_on', '<=', $dateUntil)),
        );
    }

    protected function getTableQuery(): Builder
    {
        $user = auth()->user();

        return StudentScholarship::query()
            ->where('student_scholarships.tenant_id', $user instanceof User ? $user->tenant_id : '__no_tenant__')
            ->with([
                'student:id,student_code,name,nisn,nik',
                'scholarship:id,name,discount_type,discount_value',
            ])
            ->orderByDesc('student_scholarships.is_active')
            ->orderByDesc('student_scholarships.starts_on')
            ->orderByDesc('student_scholarships.id');
    }

    /** @return array<string, string> */
    private static function studentSearchResults(?string $search): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->when(filled($search), function (Builder $query) use ($search): void {
                $query
                    ->whereLike('name', '%' . $search . '%')
                    ->orWhereLike('student_code', '%' . $search . '%');
            })
            ->with(['squadMemberships' => fn (HasMany $query): HasMany => $query
                ->where('tenant_id', $user->tenant_id)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with('squad.ageClass')])
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->getKey() => static::studentLabel($student)])
            ->all();
    }

    private static function studentOptionLabel(mixed $studentId): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User || blank($studentId)) {
            return null;
        }

        $student = Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->with(['squadMemberships' => fn (HasMany $query): HasMany => $query
                ->where('tenant_id', $user->tenant_id)
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with('squad.ageClass')])
            ->find($studentId);

        return $student instanceof Student ? static::studentLabel($student) : null;
    }

    private static function studentLabel(Student $student): string
    {
        $placements = $student->squadMemberships
            ->map(fn (StudentSquadMembership $membership): ?string => $membership->squad === null
                ? null
                : $membership->squad->name . ' â€” ' . ($membership->squad->ageClass?->name ?? 'Kelompok usia belum ditentukan'))
            ->filter()
            ->unique()
            ->implode(', ');

        return $student->name . ' â€” ' . ($placements !== '' ? $placements : 'Tim belum ditentukan â€” Kelompok usia belum ditentukan');
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];
        $dateRange = data_get($this->tableFilters, 'date_range');

        if (is_array($dateRange) && (filled($dateRange['date_from'] ?? null) || filled($dateRange['date_until'] ?? null))) {
            $filters['date_range'] = [
                'date_from' => $dateRange['date_from'] ?? null,
                'date_until' => $dateRange['date_until'] ?? null,
            ];
        }

        foreach (['scholarship_id', 'is_active', 'age_class_id', 'squad_id'] as $filter) {
            $value = data_get($this->tableFilters, "{$filter}.value");

            if (filled($value)) {
                $filters[$filter] = ['value' => $value];
            }
        }

        return $filters;
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Masa: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }
}
