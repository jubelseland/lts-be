<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Filament\App\Widgets\ScholarshipStudentSummaryStats;
use App\Models\Scholarship;
use App\Models\StudentScholarship;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ScholarshipStudents extends SsbListPage implements HasTable
{
    use ExposesTableToWidgets;
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Penerima Beasiswa';

    protected static ?string $title = 'Penerima Beasiswa';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.app.pages.scholarship-students';

    public ?string $activeTab = null;

    public ?Model $parentRecord = null;

    public static function canAccess(): bool
    {
        return ScholarshipResource::canViewAny();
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
                TextColumn::make('student.name')->label('Nama siswa')->searchable()->sortable(),
                TextColumn::make('student.nisn')->label('NISN')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.nik')->label('NIK')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('scholarship.name')->label('Kategori beasiswa')->badge()->searchable(),
                TextColumn::make('starts_on')->label('Mulai')->date()->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                static::dateRangeFilter(),
                SelectFilter::make('scholarship_id')
                    ->label('Kategori beasiswa')
                    ->options(fn (): array => Scholarship::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options(['1' => 'Aktif', '0' => 'Tidak aktif']),
            ]);
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range masa beasiswa')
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
            ->with(['student', 'scholarship']);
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

        foreach (['scholarship_id', 'is_active'] as $filter) {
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
