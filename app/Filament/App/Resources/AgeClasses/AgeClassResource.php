<?php

namespace App\Filament\App\Resources\AgeClasses;

use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\User;
use App\Services\NameCodeGenerator;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class AgeClassResource extends TenantResource
{
    protected static ?string $model = AgeClass::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Siswa';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Kelompok Usia';

    protected static ?string $modelLabel = 'Kelompok Usia';

    protected static ?string $pluralModelLabel = 'Kelompok Usia';

    protected static string $viewPermission = 'age_class.view';

    protected static ?string $createPermission = 'age_class.create';

    protected static ?string $updatePermission = 'age_class.update';

    protected static ?string $deletePermission = 'age_class.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Kelompok Usia')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Kelompok Usia')
                        ->placeholder('Contoh: Usia 12')
                        ->required()
                        ->maxLength(100)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (blank($get('code'))) {
                                $set('code', static::generateCode($state));
                            }
                        }),
                    TextInput::make('age')
                        ->label('Usia')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->scopedUnique(
                            AgeClass::class,
                            'age',
                            ignoreRecord: true,
                            modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages(['unique' => 'Kelompok usia dengan umur tersebut sudah digunakan.']),
                    Toggle::make('is_active')
                        ->label('Status aktif')
                        ->default(true),
                    TextInput::make('code')
                        ->label('Kode Kelompok Usia')
                        ->placeholder('Contoh: usia_12_661234')
                        ->helperText('Kode otomatis dari nama, 2 digit kode Akademi, dan 4 digit acak. Kode tersimpan tidak berubah.')
                        ->readOnly()
                        ->required()
                        ->alphaDash()
                        ->maxLength(20)
                        ->scopedUnique(
                            AgeClass::class,
                            'code',
                            ignoreRecord: true,
                            modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                        )
                        ->validationMessages(['unique' => 'Kode kelompok usia sudah digunakan.']),
                ]),
        ]);
    }

    /**
     * Compact fields used to add an age group from another form's select.
     *
     * @return array<int, TextInput>
     */
    public static function quickCreateFormComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama Kelompok Usia')
                ->placeholder('Contoh: Usia 12')
                ->required()
                ->maxLength(100),
            TextInput::make('age')
                ->label('Usia')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->required()
                ->unique(
                    AgeClass::class,
                    'age',
                    modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                )
                ->validationMessages(['unique' => 'Kelompok usia dengan umur tersebut sudah digunakan.']),
        ];
    }

    /**
     * Creates an active age group for the current academy and returns its key.
     *
     * @param  array<string, mixed>  $data
     */
    public static function createFromQuickForm(array $data): string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! static::canCreate()) {
            throw ValidationException::withMessages(['name' => 'Anda tidak memiliki izin membuat kelompok usia.']);
        }

        $ageClass = AgeClass::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => trim((string) $data['name']),
            'age' => (int) $data['age'],
            'is_active' => true,
        ]);

        return (string) $ageClass->getKey();
    }

    public static function codeFromName(?string $name): string
    {
        return Str::slug($name ?? '', '_');
    }

    public static function generateCode(?string $name): string
    {
        return app(NameCodeGenerator::class)->generate(
            AgeClass::class,
            $name,
            auth()->user()?->tenant_id,
            'code',
            20,
        );
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('code')->label('Kode')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('age')->label('Usia')->formatStateUsing(fn (int $state): string => $state . ' tahun')->sortable(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->withCount('squads')
            ->orderBy('age')
            ->orderBy('name')
            ->orderBy('id'))
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        '1' => $query->where('is_active', true),
                        '0' => $query->where('is_active', false),
                        default => $query,
                    }),
                SelectFilter::make('age')
                    ->label('Usia')
                    ->options(fn (): array => AgeClass::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->select('age')
                        ->distinct()
                        ->orderBy('age')
                        ->pluck('age')
                        ->mapWithKeys(fn (int $age): array => [(string) $age => "{$age} tahun"])
                        ->all()),
                SelectFilter::make('squad_usage')
                    ->label('Penggunaan tim')
                    ->options(['used' => 'Sudah masuk tim', 'unused' => 'Belum masuk tim'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'used' => $query->whereHas('squads', fn (Builder $squadQuery): Builder => $squadQuery
                            ->where('tenant_id', auth()->user()?->tenant_id)),
                        'unused' => $query->whereDoesntHave('squads', fn (Builder $squadQuery): Builder => $squadQuery
                            ->where('tenant_id', auth()->user()?->tenant_id)),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (AgeClass $record): string => $record->hasRelatedRecords()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus kelompok usia')
                    ->visible(fn (AgeClass $record): bool => static::canManageDelete($record))
                    ->disabled(fn (AgeClass $record): bool => ! static::canDelete($record))
                    ->before(function (AgeClass $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Kelompok usia tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof AgeClass
            && static::canManageDelete($record)
            && ! $record->hasRelatedRecords();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof AgeClass && parent::canDelete($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAgeClasses::route('/'),
        ];
    }
}
