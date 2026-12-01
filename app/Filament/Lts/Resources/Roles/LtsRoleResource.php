<?php

namespace App\Filament\Lts\Resources\Roles;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Roles\Pages\CreateLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\EditLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\ListLtsRoles;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Support\LtsPermissionCatalog;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LtsRoleResource extends LtsResource
{
    protected static ?string $slug = 'roles';

    protected static ?string $model = LtsRole::class;

    protected static ?string $viewPermission = 'lts-roles.view';

    protected static ?string $managePermission = 'lts-roles.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Peran LTS';

    protected static ?string $modelLabel = 'Peran LTS';

    protected static ?string $pluralModelLabel = 'Peran LTS';

    public static function form(Schema $schema): Schema
    {
        $permissionKeys = array_column(LtsPermissionCatalog::permissions(), 'key');
        $permissionGroups = LtsPermission::query()->whereIn('key', $permissionKeys)->orderBy('permission_group')->orderBy('key')->get()->groupBy('permission_group');
        $permissionSections = [];

        foreach ($permissionGroups as $label => $permissions) {
            $permissionSections[] = Section::make($label)
                ->collapsible()
                ->schema([
                    CheckboxList::make('permission_groups.' . Str::slug($label))
                        ->label('Izin')
                        ->options($permissions->pluck('label', 'id')->all())
                        ->searchable()
                        ->bulkToggleable()
                        ->columns(1),
                ]);
        }

        return $schema->components([
            Section::make('Informasi peran')->schema([
                TextInput::make('name')->label('Nama peran')->required()->maxLength(150),
                TextInput::make('key')
                    ->label('Kunci peran')
                    ->helperText('Kunci dibuat satu kali dan tidak dapat diubah setelah peran disimpan.')
                    ->required()
                    ->maxLength(80)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->unique(LtsRole::class, 'key', ignoreRecord: true)
                    ->dehydrated(fn (?string $state, string $operation): bool => $operation === 'create' && filled($state)),
            ]),
            Section::make('Hak akses')->description('Pilih izin dari katalog sistem.')->schema($permissionSections),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama peran')->searchable()->sortable(),
                TextColumn::make('key')->label('Kunci')->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_system')->label('Jenis')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Sistem' : 'Kustom')
                    ->badge()->color(fn (bool $state): string => $state ? 'gray' : 'info'),
                TextColumn::make('permissions_count')
                    ->label('Jumlah izin')
                    ->state(fn (LtsRole $record): string => $record->key === 'superadmin' ? 'Semua izin LTS' : (string) $record->permissions_count)
                    ->sortable(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (LtsRole $record): bool => static::canEdit($record)),
                DeleteAction::make()
                    ->authorize(fn (LtsRole $record): bool => static::canDelete($record))
                    ->visible(fn (LtsRole $record): bool => static::canDelete($record)),
            ])
            ->defaultSort('name');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListLtsRoles::route('/'),
            'create' => CreateLtsRole::route('/create'),
            'edit' => EditLtsRole::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('permissions');
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof LtsRole && ! $record->is_system && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof LtsRole
            && ! $record->is_system
            && ! $record->users()->exists()
            && parent::canCreate();
    }

    /** @param array<array-key, mixed> $ids
     * @return list<string>
     */
    public static function permissionIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $permissionKeys = array_column(LtsPermissionCatalog::permissions(), 'key');
        $found = LtsPermission::query()->whereKey($ids)->whereIn('key', $permissionKeys)->pluck('id')->map('strval')->all();

        abort_if(array_diff($ids, $found) !== [], 422, 'Only registered LTS permissions may be assigned.');

        return $ids;
    }

    /** @param array<string, mixed> $data
     * @return list<string>
     */
    public static function permissionIdsFromFormData(array $data): array
    {
        $groups = $data['permission_groups'] ?? [];

        if (! is_array($groups)) {
            abort(422, 'Permission groups must be an array.');
        }

        $ids = [];

        foreach ($groups as $permissions) {
            if (! is_array($permissions)) {
                abort(422, 'Each permission group must contain an array.');
            }

            foreach ($permissions as $id) {
                if (! is_string($id) && ! is_int($id)) {
                    abort(422, 'Permission identifiers must be strings or integers.');
                }

                $ids[] = (string) $id;
            }
        }

        return self::permissionIds($ids);
    }

    /** @return array<string, list<string>> */
    public static function groupedPermissionIds(LtsRole $role): array
    {
        $permissionKeys = array_column(LtsPermissionCatalog::permissions(), 'key');

        return $role->permissions()->whereIn('key', $permissionKeys)->get()->groupBy('permission_group')->mapWithKeys(
            fn ($permissions, string $group): array => [
                Str::slug($group) => $permissions->pluck('id')->map('strval')->all(),
            ],
        )->all();
    }
}
