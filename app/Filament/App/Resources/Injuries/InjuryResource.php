<?php

namespace App\Filament\App\Resources\Injuries;

use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TenantResource;
use App\Models\Injury;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\InjuryService;
use App\Support\ImageStorage;
use App\Support\StudentValueLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use UnitEnum;

class InjuryResource extends TenantResource
{
    protected static ?string $model = Injury::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Riwayat Cidera';

    protected static ?string $modelLabel = 'Riwayat Cidera Siswa';

    protected static ?string $pluralModelLabel = 'Cidera Siswa';

    protected static string $viewPermission = 'injury.view';

    protected static ?string $createPermission = null;

    protected static ?string $updatePermission = null;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Select::make('student_id')->label('Siswa')->options(fn (): array => Student::query()->where('tenant_id', auth()->user()?->tenant_id)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            TextInput::make('category')->label('Kategori cidera')->required()->maxLength(100),
            Textarea::make('detail')->label('Keterangan detail')->required()->rows(5),
            Textarea::make('review_note')->label('Catatan keputusan')->disabled()->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('student_team')
                    ->label('Tim & kelompok usia')
                    ->state(fn (Injury $record): ?string => static::studentTeamLabel($record))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('category')->label('Kategori cidera')->searchable(),
                TextColumn::make('detail')->label('Keterangan')->limit(50)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('image_path')
                    ->label('Gambar')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Tersedia' : '-')
                    ->icon(fn (?string $state): ?Heroicon => filled($state) ? Heroicon::OutlinedPhoto : null)
                    ->color(fn (?string $state): string => filled($state) ? 'info' : 'gray')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Tanggal laporan')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
            ])
            ->groups([
                Group::make('student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false),
            ])
            ->defaultGroup('student.name')
            ->groupingSettingsHidden()
            ->toolbarActions([
                Action::make('teamFilterInfo')
                    ->label('Keterangan filter tim siswa')
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->iconButton()
                    ->tooltip('Mengikuti tim siswa saat ini. Jika siswa pindah tim, riwayat cidera ikut muncul pada tim barunya. Tim saat laporan dibuat tidak disimpan.')
                    ->extraAttributes(['class' => 'ssb-student-team-help-action']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status persetujuan')
                    ->options(['pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']),
                SelectFilter::make('age_group')
                    ->label('Kelompok usia')
                    ->options(fn (): array => StudentResource::ageGroupOptions())
                    ->query(fn (Builder $query, array $data): Builder => static::applyAgeGroupFilter($query, $data['value'] ?? null)),
                static::squadFilter(),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                Action::make('viewImage')
                    ->label('Lihat gambar')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat gambar cidera')
                    ->url(fn (Injury $record): ?string => ImageStorage::temporaryUrl($record->image_path))
                    ->openUrlInNewTab()
                    ->visible(fn (Injury $record): bool => static::canView($record) && filled($record->image_path)),
                Action::make('approve')
                    ->label('Setujui')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Setujui laporan cidera')
                    ->color('success')
                    ->schema([Textarea::make('note')->label('Catatan')->rows(3)])
                    ->visible(fn (Injury $record): bool => $record->status === Injury::STATUS_PENDING && static::allowsPermission('injury.update'))
                    ->action(function (Injury $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryService::class)->review($user, $record, Injury::STATUS_APPROVED, $data['note'] ?? null);
                        Notification::make()->success()->title('cidera disetujui')->send();
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Tolak laporan cidera')
                    ->color('danger')
                    ->schema([Textarea::make('note')->label('Catatan penolakan')->required()->rows(3)])
                    ->visible(fn (Injury $record): bool => $record->status === Injury::STATUS_PENDING && static::allowsPermission('injury.update'))
                    ->action(function (Injury $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryService::class)->review($user, $record, Injury::STATUS_REJECTED, $data['note']);
                        Notification::make()->success()->title('cidera ditolak')->send();
                    }),
            ])
            ->poll('10s');
    }

    protected static function allowsPermission(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user instanceof User && static::isCoachScoped($user)) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->whereHas('student.squadMemberships.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery->active()->where('coach_profile_id', $coachProfileId));
        }

        return $query
            ->select([
                'id',
                'tenant_id',
                'student_id',
                'category',
                'detail',
                'image_path',
                'status',
                'reviewed_by',
                'reviewed_at',
                'review_note',
                'created_at',
            ])
            ->with([
                'student:id,tenant_id,name',
                'student.squadMemberships' => function (HasMany $membershipQuery): void {
                    $membershipQuery
                        ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                        ->orderByDesc('starts_at')
                        ->with('squad:id,name,age_class_id', 'squad.ageClass:id,name,age');
                },
            ])
            ->orderByDesc('injuries.created_at')
            ->orderByDesc('injuries.id');
    }

    private static function studentTeamLabel(Injury $record): ?string
    {
        $squad = $record->student?->squadMemberships->first()?->squad;
        $ageClass = $squad?->ageClass;

        if ($squad === null) {
            return null;
        }

        $ageClassLabel = $ageClass?->name;

        if ($ageClass?->age !== null) {
            $ageClassLabel .= sprintf(' (U-%d)', $ageClass->age);
        }

        return filled($ageClassLabel) ? sprintf('%s · %s', $squad->name, $ageClassLabel) : $squad->name;
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            Injury::STATUS_PENDING => 'warning',
            Injury::STATUS_APPROVED => 'success',
            Injury::STATUS_REJECTED => 'danger',
            default => 'gray',
        };
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Tanggal laporan')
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

        $bounds = static::tenantUtcDateBounds($dateFrom, $dateUntil);

        return $query
            ->when($bounds['from'] !== null, fn (Builder $injuryQuery): Builder => $injuryQuery->where('created_at', '>=', $bounds['from']))
            ->when($bounds['until'] !== null, fn (Builder $injuryQuery): Builder => $injuryQuery->where('created_at', '<=', $bounds['until']));
    }

    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return $query->when(filled($status), fn (Builder $statusQuery): Builder => $statusQuery->where('status', $status));
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Tanggal laporan: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    public static function squadFilter(): SelectFilter
    {
        return SelectFilter::make('squad_id')
            ->label('Tim siswa saat ini')
            ->options(fn (): array => static::squadOptions())
            ->searchable()
            ->preload()
            ->query(fn (Builder $query, array $data): Builder => static::applySquadFilter($query, $data['value'] ?? null));
    }

    /** @return array<string, string> */
    public static function squadOptions(): array
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? $user->tenant_id : null;

        if ($tenantId === null) {
            return [];
        }

        return Squad::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('memberships', fn (Builder $query): Builder => $query->where('status', 'active'))
            ->when($user instanceof User && static::isCoachScoped($user), function (Builder $query) use ($user): void {
                $coachProfileId = $user->coachProfile?->getKey();

                if ($coachProfileId === null) {
                    $query->whereKey('__no_coach_scope__');

                    return;
                }

                $query->whereHas('coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                    ->active()
                    ->where('coach_profile_id', $coachProfileId));
            })
            ->with('ageClass:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'age_class_id'])
            ->mapWithKeys(fn (Squad $squad): array => [
                $squad->getKey() => $squad->ageClass === null
                    ? $squad->name
                    : "{$squad->name} — {$squad->ageClass->name}",
            ])
            ->all();
    }

    public static function applyAgeGroupFilter(Builder $query, ?string $ageGroup): Builder
    {
        if (blank($ageGroup)) {
            return $query;
        }

        return $query->whereHas('student', fn (Builder $studentQuery): Builder => StudentResource::applyAgeGroupFilter($studentQuery, $ageGroup));
    }

    public static function applySquadFilter(Builder $query, ?string $squadId): Builder
    {
        if (blank($squadId)) {
            return $query;
        }

        return $query->whereHas('student.squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
            ->where('status', 'active')
            ->where('squad_id', $squadId));
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null || (string) $record->getAttribute('tenant_id') !== (string) $user->tenant_id) {
            return false;
        }

        if (! static::isCoachScoped($user)) {
            return true;
        }

        if ($record->relationLoaded('student')) {
            return true;
        }

        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageInjuries::route('/'),
        ];
    }
}
