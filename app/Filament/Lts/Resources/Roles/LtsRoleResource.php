<?php

namespace App\Filament\Lts\Resources\Roles;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Roles\Pages\CreateLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\EditLtsRole;
use App\Filament\Lts\Resources\Roles\Pages\ListLtsRoles;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Support\LtsPermissionCatalog;
use App\Support\LtsPermissionPresenter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3])->columnSpanFull()->schema([
                Group::make([
                    Section::make('Informasi peran')->schema([
                        TextInput::make('name')
                            ->label('Nama peran')
                            ->placeholder('Contoh: Editor Konten')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state, ?string $old, string $operation): void {
                                if ($operation === 'create' && ($get('key') === null || $get('key') === '' || $get('key') === Str::slug($old ?? ''))) {
                                    $set('key', Str::slug($state ?? ''));
                                }
                            }),
                        TextInput::make('key')
                            ->label('Kunci peran')
                            ->placeholder('terisi otomatis dari nama')
                            ->helperText('Kunci dibuat satu kali dan tidak dapat diubah setelah peran disimpan.')
                            ->required()
                            ->maxLength(80)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->unique(LtsRole::class, 'key', ignoreRecord: true)
                            ->dehydrated(fn (?string $state, string $operation): bool => $operation === 'create' && filled($state)),
                        Select::make('copy_from_role_id')
                            ->label('Salin izin dari peran lain')
                            ->placeholder('Mulai dari kosong')
                            ->helperText('Pilih peran yang mirip, lalu sesuaikan izinnya di kanan.')
                            ->options(fn (): array => LtsRole::query()->where('key', '!=', 'superadmin')->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->live()
                            ->dehydrated(false)
                            ->visible(fn (string $operation): bool => $operation === 'create')
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $role = filled($state) ? LtsRole::query()->find($state) : null;
                                $set('permission_groups', $role === null ? [] : static::permissionStateForRole($role));
                            }),
                    ]),
                    Section::make('Ringkasan akses')->schema([static::permissionSummary()]),
                ])->columnSpan(['default' => 1, 'xl' => 1])->extraAttributes(['class' => 'xl:sticky xl:top-24 xl:self-start']),
                static::permissionsSection()->columnSpan(['default' => 1, 'xl' => 2]),
            ]),
        ]);
    }

    /** @return array{permissions: Collection<int, LtsPermission>, groups: Collection<string, Collection<int, LtsPermission>>, byId: Collection<string, LtsPermission>} */
    private static function permissionCatalog(): array
    {
        $permissionKeys = array_column(LtsPermissionCatalog::permissions(), 'key');
        $permissions = LtsPermission::query()->whereIn('key', $permissionKeys)->get()
            ->sortBy(fn (LtsPermission $permission): int => LtsPermissionPresenter::position($permission->key))->values();

        return [
            'permissions' => $permissions,
            'groups' => $permissions->groupBy('permission_group'),
            'byId' => $permissions->keyBy(fn (LtsPermission $permission): string => (string) $permission->getKey()),
        ];
    }

    /**
     * @param  Collection<array-key, mixed>  $selectedIds  Koleksi yang kuncinya adalah id izin terpilih.
     * @return array<string, list<string>>
     */
    private static function permissionStateFor(Collection $selectedIds): array
    {
        return static::permissionCatalog()['groups']->mapWithKeys(fn (Collection $groupPermissions, string $group): array => [
            Str::slug($group) => $groupPermissions
                ->filter(fn (LtsPermission $permission): bool => $selectedIds->has((string) $permission->getKey()))
                ->map(fn (LtsPermission $permission): string => (string) $permission->getKey())
                ->values()->all(),
        ])->all();
    }

    /** @return array<string, list<string>> */
    public static function permissionStateForRole(LtsRole $role): array
    {
        $ids = $role->key === 'superadmin'
            ? static::permissionCatalog()['byId']->keys()
            : $role->permissions()->pluck('lts_permissions.id')->map('strval');

        return static::permissionStateFor($ids->flip());
    }

    private static function permissionSummary(): View
    {
        $catalog = static::permissionCatalog();

        return View::make('filament.lts.resources.roles.permission-summary')
            ->viewData(function (Get $get) use ($catalog): array {
                $selectedByGroup = collect((array) $get('permission_groups'))
                    ->map(fn (mixed $ids): array => array_map('strval', (array) $ids));
                $selectedKeys = $selectedByGroup->flatten()->map(fn (string $id): ?string => $catalog['byId']->get($id)?->key)->filter();

                return [
                    'selectedCount' => $selectedKeys->count(),
                    'totalCount' => $catalog['byId']->count(),
                    'isReadOnly' => $selectedKeys->isNotEmpty() && $selectedKeys->every(fn (string $key): bool => ! LtsPermissionPresenter::isManagement($key)),
                    'groupRows' => $catalog['groups']->map(fn (Collection $groupPermissions, string $group): array => [
                        'title' => LtsPermissionPresenter::groupTitle($group),
                        'selected' => count($selectedByGroup->get(Str::slug($group), [])),
                        'total' => $groupPermissions->count(),
                    ])->values()->all(),
                ];
            });
    }

    private static function permissionsSection(bool $withPresets = true): Section
    {
        $catalog = static::permissionCatalog();
        $permissionSections = [];

        foreach ($catalog['groups'] as $group => $groupPermissions) {
            $statePath = 'permission_groups.' . Str::slug($group);
            $total = $groupPermissions->count();

            $permissionSections[] = Section::make(fn (Get $get): string => LtsPermissionPresenter::groupTitle($group)
                . ' · ' . count((array) $get($statePath)) . '/' . $total)
                ->description(LtsPermissionPresenter::groupDescription($group))
                ->icon(LtsPermissionPresenter::groupIcon($group))
                ->compact()
                ->schema([
                    CheckboxList::make($statePath)
                        ->hiddenLabel()
                        ->options($groupPermissions->mapWithKeys(fn (LtsPermission $permission): array => [
                            $permission->getKey() => LtsPermissionPresenter::label($permission->key, $permission->label),
                        ])->all())
                        ->descriptions($groupPermissions->mapWithKeys(fn (LtsPermission $permission): array => [
                            $permission->getKey() => LtsPermissionPresenter::description($permission->key),
                        ])->filter()->all())
                        ->bulkToggleable()
                        ->live()
                        ->columns(1),
                ]);
        }

        $allIds = fn (Collection $permissions): Collection => $permissions
            ->map(fn (LtsPermission $permission): string => (string) $permission->getKey())->flip();

        return Section::make('Hak akses')
            ->key('permissions')
            ->description('Izin "Lihat" membuka halaman dan datanya. Izin "Kelola" memungkinkan mengubah data, jadi berikan seperlunya.')
            ->afterHeader($withPresets ? [
                Action::make('selectViewOnly')
                    ->label('Hanya lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->size('sm')
                    ->action(fn (Set $schemaSet) => $schemaSet('permission_groups', static::permissionStateFor(
                        $allIds($catalog['permissions']->filter(fn (LtsPermission $permission): bool => ! LtsPermissionPresenter::isManagement($permission->key))),
                    ))),
                Action::make('selectAllPermissions')
                    ->label('Pilih semua')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('gray')
                    ->size('sm')
                    ->action(fn (Set $schemaSet) => $schemaSet('permission_groups', static::permissionStateFor($allIds($catalog['permissions'])))),
                Action::make('clearPermissions')
                    ->label('Kosongkan')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('gray')
                    ->size('sm')
                    ->action(fn (Set $schemaSet) => $schemaSet('permission_groups', [])),
            ] : [])
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema($permissionSections),
            ]);
    }

    public static function managePermissionsAction(): Action
    {
        return Action::make('managePermissions')
            ->label(fn (LtsRole $record): string => static::canEdit($record) ? 'Ubah izin' : 'Lihat izin')
            ->icon(fn (LtsRole $record): Heroicon => static::canEdit($record) ? Heroicon::OutlinedShieldCheck : Heroicon::OutlinedEye)
            ->color(fn (LtsRole $record): string => static::canEdit($record) ? 'primary' : 'gray')
            ->slideOver()
            ->modalWidth('4xl')
            ->modalHeading(fn (LtsRole $record): string => (static::canEdit($record) ? 'Ubah izin: ' : 'Izin: ') . $record->name)
            ->modalDescription(fn (LtsRole $record): ?string => static::canEdit($record) ? null : 'Peran sistem dilindungi sehingga izinnya hanya bisa dilihat.')
            ->modalSubmitActionLabel('Simpan izin')
            ->modalSubmitAction(fn (LtsRole $record): ?bool => static::canEdit($record) ? null : false)
            ->modalCancelActionLabel('Tutup')
            ->schema(fn (LtsRole $record): array => [
                static::permissionSummary(),
                static::permissionsSection(withPresets: static::canEdit($record)),
            ])
            ->fillForm(fn (LtsRole $record): array => ['permission_groups' => static::permissionStateForRole($record)])
            ->action(function (array $data, LtsRole $record): void {
                abort_unless(static::canEdit($record), 403);

                $record->permissions()->sync(static::permissionIdsFromFormData($data));

                Notification::make()->title('Izin peran diperbarui')->success()->send();
            });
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
                static::managePermissionsAction(),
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
