<?php

namespace App\Filament\App\Resources\Scholarships;

use App\Filament\App\Resources\TenantResource;
use App\Models\BillType;
use App\Models\Scholarship;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

class ScholarshipResource extends TenantResource
{
    protected static ?string $model = Scholarship::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Data Beasiswa';

    protected static ?string $modelLabel = 'Beasiswa';

    protected static ?string $pluralModelLabel = 'Beasiswa';

    protected static string $viewPermission = 'scholarship.view';

    protected static ?string $createPermission = 'scholarship.manage';

    protected static ?string $updatePermission = 'scholarship.manage';

    protected static ?string $deletePermission = 'scholarship.manage';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama beasiswa')
                ->required()
                ->maxLength(150),
            Select::make('discount_type')
                ->label('Jenis diskon')
                ->options([
                    'full' => 'Gratis penuh (100%)',
                    'percentage' => 'Persentase (%)',
                    'fixed' => 'Nominal tetap (Rp)',
                ])
                ->helperText('Gratis penuh membebaskan seluruh tagihan. Pilih persentase atau nominal jika hanya sebagian.')
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if ($state === 'full') {
                        $set('discount_value', null);
                    }
                })
                ->required(),
            TextInput::make('discount_value')
                ->label('Nilai diskon')
                ->numeric()
                ->prefix(fn (Get $get): ?string => $get('discount_type') === 'fixed' ? 'Rp' : null)
                ->mask(fn (Get $get): ?RawJs => $get('discount_type') === 'fixed'
                    ? RawJs::make('$money($input, \',\', \'.\', 0)')
                    : null)
                ->afterStateHydrated(fn (TextInput $component, ?Scholarship $record, mixed $state): TextInput => $component->state(
                    $record instanceof Scholarship ? self::discountValueForForm($record->discount_type, $record->discount_value) : $state,
                ))
                ->stripCharacters(fn (Get $get): ?string => $get('discount_type') === 'fixed' ? '.' : null)
                ->dehydrateStateUsing(fn (Get $get, mixed $state): mixed => match (true) {
                    blank($state) => null,
                    $get('discount_type') === 'fixed' => str_replace('.', '', (string) $state),
                    default => str_replace(',', '.', (string) $state),
                })
                ->minValue(0)
                ->maxValue(fn (Get $get): ?int => $get('discount_type') === 'percentage' ? 100 : null)
                ->suffix(fn (Get $get): ?string => match ($get('discount_type')) {
                    'percentage' => '%',
                    'fixed' => null,
                    default => null,
                })
                ->helperText(fn (Get $get): string => match ($get('discount_type')) {
                    'full' => 'Tidak perlu diisi karena beasiswa ini membebaskan 100% tagihan.',
                    'percentage' => 'Masukkan angka persentase diskon. Contoh: 25 berarti diskon 25%.',
                    'fixed' => 'Masukkan nominal rupiah. Contoh: 100000 berarti potongan Rp100.000.',
                    default => 'Pilih jenis diskon terlebih dahulu.',
                })
                ->required(fn (Get $get): bool => in_array($get('discount_type'), ['percentage', 'fixed'], true))
                ->disabled(fn (Get $get): bool => $get('discount_type') === 'full')
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    if ($get('discount_type') === 'percentage' && is_numeric($state) && (float) $state > 100) {
                        $set('discount_value', 100);
                    }
                })
                ->nullable(),
            Toggle::make('applies_to_all_bill_types')
                ->label('Berlaku untuk semua jenis tagihan')
                ->helperText('Matikan jika beasiswa hanya menanggung jenis tagihan tertentu, misalnya SPP saja.')
                ->default(true)
                ->afterStateHydrated(fn (Toggle $component, ?Scholarship $record): Toggle => $component->state(
                    ! $record instanceof Scholarship || ! $record->billTypes()->exists(),
                ))
                ->dehydrated(false)
                ->live(),
            Select::make('billTypes')
                ->label('Jenis tagihan yang ditanggung')
                ->options(fn (): array => BillType::query()
                    ->where('tenant_id', self::currentTenantId() ?? '__no_tenant__')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->afterStateHydrated(fn (Select $component, ?Scholarship $record): Select => $component->state(
                    $record instanceof Scholarship ? $record->billTypes()->pluck('bill_types.id')->map(static fn (mixed $id): string => (string) $id)->all() : [],
                ))
                ->dehydrated(false)
                ->multiple()
                ->preload()
                ->searchable()
                ->helperText('Pilih satu atau beberapa jenis tagihan.')
                ->visible(fn (Get $get): bool => ! $get('applies_to_all_bill_types'))
                ->required(fn (Get $get): bool => ! $get('applies_to_all_bill_types'))
                ->validationMessages(['required' => 'Pilih minimal satu jenis tagihan atau aktifkan "Berlaku untuk semua jenis tagihan".'])
                ->saveRelationshipsUsing(function (Scholarship $record, Get $get, mixed $state): void {
                    $record->syncCoveredBillTypes($get('applies_to_all_bill_types')
                        ? []
                        : array_map(static fn (mixed $billTypeId): string => (string) $billTypeId, is_array($state) ? $state : []));
                })
                ->saveRelationshipsWhenHidden(),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')
                ->label('Nama beasiswa')
                ->searchable()
                ->sortable(),
            TextColumn::make('discount_type')
                ->label('Jenis diskon')
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'full' => 'Gratis penuh',
                    'percentage' => 'Persentase',
                    'fixed' => 'Nominal tetap',
                    default => $state,
                })
                ->badge(),
            TextColumn::make('discount_value')
                ->label('Nilai diskon')
                ->state(fn (Scholarship $record): string => match ($record->discount_type) {
                    'full' => '100% (Gratis penuh)',
                    'percentage' => number_format((float) $record->discount_value, 0, ',', '.') . '%',
                    'fixed' => 'Rp' . number_format((float) $record->discount_value, 0, ',', '.'),
                    default => '-',
                }),
            TextColumn::make('covered_bill_types')
                ->label('Berlaku untuk')
                ->state(fn (Scholarship $record): array => $record->billTypes->isEmpty()
                    ? ['Semua jenis tagihan']
                    : $record->billTypes->pluck('name')->all())
                ->badge()
                ->color(fn (Scholarship $record): string => $record->billTypes->isEmpty() ? 'gray' : 'info'),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])->filters([
            SelectFilter::make('is_active')
                ->label('Status')
                ->options(['1' => 'Aktif', '0' => 'Nonaktif']),
            SelectFilter::make('discount_type')
                ->label('Jenis diskon')
                ->options([
                    'full' => 'Gratis penuh',
                    'percentage' => 'Persentase',
                    'fixed' => 'Nominal tetap',
                ]),
        ])->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->withCount(['billTypes', 'studentScholarships'])
            ->with('billTypes:bill_types.id,bill_types.name')
            ->orderBy('name')
            ->orderBy('id'))
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Scholarship $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (Scholarship $record): string => $record->hasRelatedRecords()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus beasiswa')
                    ->visible(fn (Scholarship $record): bool => static::canManageDelete($record))
                    ->disabled(fn (Scholarship $record): bool => ! static::canDelete($record))
                    ->before(function (Scholarship $record, DeleteAction $action): void {
                        if (static::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Beasiswa tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteScholarships')
                        ->label('Hapus beasiswa terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            abort_unless(static::allows('scholarship.manage'), 403);

                            $totalRecords = $records
                                ->filter(fn (mixed $record): bool => $record instanceof Scholarship)
                                ->count();
                            $deletableRecords = $records->filter(
                                fn (mixed $record): bool => $record instanceof Scholarship && static::canDelete($record),
                            );
                            $blockedRecords = $deletableRecords->filter(
                                fn (Scholarship $record): bool => $record->hasRelatedRecords(),
                            );
                            $deletedRecords = $deletableRecords->reject(
                                fn (Scholarship $record): bool => $record->hasRelatedRecords(),
                            );

                            $deletedRecords->each(fn (Scholarship $record): mixed => $record->delete());

                            $deletedCount = $deletedRecords->count();
                            $blockedCount = $blockedRecords->count();
                            $notification = Notification::make()
                                ->title("Menghapus {$deletedCount} dari {$totalRecords} beasiswa")
                                ->body($blockedCount > 0 ? "{$blockedCount} beasiswa tidak dapat dihapus." : null);

                            if ($deletedCount > 0) {
                                $notification->success()->send();

                                return;
                            }

                            $notification->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::allows('scholarship.manage')),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ScholarshipBillTypesRelationManager::class];
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Scholarship
            && static::canManageDelete($record)
            && ! $record->hasRelatedRecords();
    }

    public static function canManageDelete(Model $record): bool
    {
        return $record instanceof Scholarship && parent::canDelete($record);
    }

    private static function currentTenantId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    /** The stored decimal ("50.00") without trailing zeros, so the form never reads its decimal point as a thousands separator. */
    private static function discountValueForForm(?string $discountType, mixed $state): ?string
    {
        if (! is_numeric($state)) {
            return null;
        }

        if ($discountType === 'fixed') {
            return number_format((float) $state, 0, '', '');
        }

        return rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageScholarships::route('/'),
        ];
    }
}
