<?php

namespace App\Filament\App\Resources\Injuries;

use App\Filament\App\Resources\TenantResource;
use App\Models\Injury;
use App\Models\Student;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class InjuryResource extends TenantResource
{
    protected static ?string $model = Injury::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Kesehatan';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Cedera';

    protected static ?string $modelLabel = 'Siswa Cedera';

    protected static ?string $pluralModelLabel = 'Siswa Cedera';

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
            TextInput::make('category')->label('Kategori cedera')->required()->maxLength(100),
            Textarea::make('detail')->label('Keterangan detail')->required()->rows(5),
            Textarea::make('review_note')->label('Catatan keputusan')->disabled()->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('category')->label('Kategori cedera')->searchable(),
                TextColumn::make('detail')->label('Keterangan')->limit(50)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('image_path')
                    ->label('Gambar')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Tersedia' : '-')
                    ->icon(fn (?string $state): ?Heroicon => filled($state) ? Heroicon::OutlinedPhoto : null)
                    ->color(fn (?string $state): string => filled($state) ? 'info' : 'gray')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Tanggal laporan')->date()->sortable(),
                TextColumn::make('status')->label('Status')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Small)
            ->recordActions([
                Action::make('viewImage')
                    ->label('Lihat gambar')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat gambar cedera')
                    ->url(fn (Injury $record): ?string => ImageStorage::temporaryUrl($record->image_path))
                    ->openUrlInNewTab()
                    ->visible(fn (Injury $record): bool => static::canView($record) && filled($record->image_path)),
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->schema([Textarea::make('note')->label('Catatan')->rows(3)])
                    ->visible(fn (Injury $record): bool => $record->status === Injury::STATUS_PENDING && static::allowsPermission('injury.update'))
                    ->action(function (Injury $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryService::class)->review($user, $record, Injury::STATUS_APPROVED, $data['note'] ?? null);
                        Notification::make()->success()->title('Cedera disetujui')->send();
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->schema([Textarea::make('note')->label('Catatan penolakan')->required()->rows(3)])
                    ->visible(fn (Injury $record): bool => $record->status === Injury::STATUS_PENDING && static::allowsPermission('injury.update'))
                    ->action(function (Injury $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryService::class)->review($user, $record, Injury::STATUS_REJECTED, $data['note']);
                        Notification::make()->success()->title('Cedera ditolak')->send();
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

        return $query;
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range tanggal')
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

        return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return static::getEloquentQuery()->whereKey($record->getKey())->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageInjuries::route('/'),
        ];
    }
}
