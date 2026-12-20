<?php

namespace App\Filament\App\Resources;

use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\Role;
use App\Models\User;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Shared permission and tenant-scope adapter for canonical Tenant Web resources.
 *
 * @template TModel of Model
 *
 * @extends resource<TModel>
 */
abstract class TenantResource extends Resource
{
    use RequiresSubscriptionFeature;

    protected static string $viewPermission = 'dashboard.view';

    protected static ?string $createPermission = null;

    protected static ?string $updatePermission = null;

    protected static ?string $deletePermission = null;

    /** @var array<string, string|array<string, mixed>> */
    protected static array $formFields = [];

    /** @var array<string, string> */
    protected static array $tableFields = [];

    /** @var array<int, string> */
    protected static array $mobileHiddenTableFields = [];

    /** @var array<string, array<string, string>> */
    protected static array $filters = [];

    public static function getBreadcrumb(): string
    {
        return 'Data ' . static::getTitleCasePluralModelLabel();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(array_map(
            fn (string | array $definition, string $name): Component => static::makeFormComponent($name, $definition),
            static::$formFields,
            array_keys(static::$formFields),
        ));
    }

    public static function table(Table $table): Table
    {
        $columns = [];

        foreach (static::$tableFields as $name => $type) {
            $column = TextColumn::make($name)
                ->label(static::tableColumnLabel($name))
                ->searchable(! static::isVirtualTranslatedField($name))
                ->sortable(! static::isVirtualTranslatedField($name));

            if (static::isVirtualTranslatedField($name)) {
                $column->state(fn (Model $record): mixed => data_get($record, $name));
            }

            if ($type === 'date') {
                $column->date();
            }

            if ($type === 'datetime') {
                $column
                    ->dateTime()
                    ->timezone(fn (): string => TenantTimezone::forUser(auth()->user()));
            }

            if ($type === 'badge') {
                $column->badge();
            }

            if ($name === 'is_active') {
                $column
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray');
            }

            if ($name === 'status') {
                $column
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->color(fn (?string $state): string => static::statusColor($state));
            }

            if ($name === 'result') {
                $column
                    ->formatStateUsing(fn (?string $state): string => static::resultLabel($state))
                    ->color(fn (?string $state): string => static::resultColor($state));
            }

            if (in_array($name, static::$mobileHiddenTableFields, true)) {
                $column->toggleable(isToggledHiddenByDefault: true);
            }

            $columns[] = $column;
        }

        $filters = [];

        foreach (static::$filters as $name => $options) {
            $filters[] = SelectFilter::make($name)->options($options);
        }

        return $table
            ->columns($columns)
            ->filters($filters)
            ->modifyUngroupedRecordActionsUsing(function (Action $action): void {
                $action->iconButton();
            })
            ->recordActions([
                EditAction::make()->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    /** @return Builder<TModel> */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            return parent::getEloquentQuery()->whereKey('__no_tenant__');
        }

        if (! static::allows(static::$viewPermission)) {
            return parent::getEloquentQuery()->whereKey('__no_resource_permission__');
        }

        return parent::getEloquentQuery()->where('tenant_id', $user->tenant_id);
    }

    protected static function tableColumnLabel(string $name): string
    {
        return match ($name) {
            'name' => 'Nama',
            'name_id' => 'Nama',
            'title_id' => 'Judul',
            'description_id' => 'Deskripsi',
            'is_active' => 'Status',
            'status' => 'Status',
            'student.name' => 'Siswa',
            'user.email' => 'Pengguna',
            'employee.full_name' => 'Nama',
            'ageClass.name' => 'Kelompok usia',
            'billType.name' => 'Jenis tagihan',
            'squad.name' => 'Tim',
            'tournament.name' => 'Turnamen',
            'tournamentTeam.name' => 'Tim turnamen',
            'facility_type' => 'Jenis fasilitas',
            'starts_on' => 'Mulai berlaku',
            'ends_on' => 'Berakhir',
            'start_date' => 'Mulai',
            'end_date' => 'Selesai',
            'match_date' => 'Tanggal pertandingan',
            'effective_date' => 'Tanggal efektif',
            'read_at' => 'Dibaca pada',
            'type' => 'Jenis',
            'result' => 'Hasil',
            'amount' => 'Nominal',
            'due_day' => 'Tanggal jatuh tempo khusus',
            'payment_method' => 'Metode pembayaran',
            'order_number' => 'Nomor pesanan',
            default => str($name)->replace('.', ' ')->headline()->toString(),
        };
    }

    protected static function statusColor(?string $status): string
    {
        return StudentValueLabel::statusColor($status);
    }

    protected static function resultLabel(?string $result): string
    {
        return match (strtolower(trim((string) $result))) {
            'win', 'won', 'menang' => 'Menang',
            'draw', 'tie', 'seri' => 'Seri',
            'loss', 'lost', 'kalah' => 'Kalah',
            default => filled($result) ? (string) $result : '-',
        };
    }

    protected static function resultColor(?string $result): string
    {
        return match (strtolower(trim((string) $result))) {
            'win', 'won', 'menang' => 'success',
            'draw', 'tie', 'seri' => 'warning',
            'loss', 'lost', 'kalah' => 'danger',
            default => 'gray',
        };
    }

    public static function canViewAny(): bool
    {
        return static::allows(static::$viewPermission);
    }

    protected static function tenantTimezone(): string
    {
        return TenantTimezone::forUser(auth()->user());
    }

    /**
     * @return array{from: Carbon|null, until: Carbon|null}
     */
    protected static function tenantUtcDateBounds(?string $from, ?string $until): array
    {
        return TenantTimezone::utcBounds($from, $until, static::tenantTimezone());
    }

    public static function canView(Model $record): bool
    {
        return static::belongsToCurrentTenant($record)
            && static::allows(static::$viewPermission)
            && static::recordIsAccessible($record);
    }

    public static function canCreate(): bool
    {
        return static::$createPermission !== null && static::allows(static::$createPermission);
    }

    public static function canEdit(Model $record): bool
    {
        return static::belongsToCurrentTenant($record)
            && static::recordIsAccessible($record)
            && static::$updatePermission !== null
            && static::allows(static::$updatePermission);
    }

    public static function canDelete(Model $record): bool
    {
        return static::belongsToCurrentTenant($record)
            && static::recordIsAccessible($record)
            && static::$deletePermission !== null
            && static::allows(static::$deletePermission);
    }

    public static function canDeleteAny(): bool
    {
        return static::$deletePermission !== null && static::allows(static::$deletePermission);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    protected static function allows(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && static::includedInPlan()
            && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    protected static function isCoachScoped(User $user): bool
    {
        return $user->hasRole('pelatih') && ! $user->hasRole('admin');
    }

    protected static function employeeRoleFilter(): SelectFilter
    {
        return SelectFilter::make('employee_role')
            ->label('Peran')
            ->options(fn (): array => Role::query()
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->whereNotIn('code', ['admin', 'siswa'])
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->query(function (Builder $query, array $data): Builder {
                $roleId = $data['value'] ?? null;

                if (blank($roleId)) {
                    return $query;
                }

                return $query->whereHas('employee.user', function (Builder $userQuery) use ($roleId): void {
                    $userQuery->whereExists(function (QueryBuilder $roleQuery) use ($roleId): void {
                        $roleQuery
                            ->selectRaw('1')
                            ->from('user_roles')
                            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                            ->whereColumn('user_roles.user_id', 'users.id')
                            ->where('user_roles.role_id', $roleId)
                            ->where('roles.tenant_id', auth()->user()?->tenant_id);
                    });
                });
            });
    }

    protected static function belongsToCurrentTenant(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->tenant_id !== null
            && (string) $record->getAttribute('tenant_id') === (string) $user->tenant_id;
    }

    protected static function recordIsAccessible(Model $record): bool
    {
        return true;
    }

    /** @return array<int, Component> */
    protected static function makeFormComponents(): array
    {
        return array_map(
            fn (string | array $definition, string $name): Component => static::makeFormComponent($name, $definition),
            static::$formFields,
            array_keys(static::$formFields),
        );
    }

    /** @param string|array<string, mixed> $definition */
    protected static function makeFormComponent(string $name, string | array $definition): Component
    {
        $type = is_array($definition) ? ($definition['type'] ?? 'text') : $definition;
        $label = is_array($definition) && isset($definition['label'])
            ? $definition['label']
            : str($name)->replace('_', ' ')->headline()->toString();

        if ($type === 'relation') {
            $model = $definition['model'];
            $model = class_exists($model) ? $model : 'App\\Models\\' . $model;
            $display = $definition['display'] ?? 'name';

            if (($definition['display_accessor'] ?? false) === true) {
                return Select::make($name)
                    ->label($label)
                    ->options(fn (): array => $model::query()
                        ->where('tenant_id', auth()->user()?->tenant_id)
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (Model $record): array => [$record->getKey() => $record->getAttribute($display)])
                        ->all())
                    ->searchable()
                    ->preload();
            }

            return Select::make($name)
                ->label($label)
                ->options(fn (): array => $model::query()
                    ->where('tenant_id', auth()->user()?->tenant_id)
                    ->orderBy($display)
                    ->pluck($display, 'id')
                    ->all())
                ->searchable()
                ->preload();
        }

        if ($type === 'select') {
            $select = Select::make($name)
                ->label($label)
                ->options($definition['options'] ?? [])
                ->searchable();

            if (($definition['required'] ?? false) === true) {
                $select->required();
            }

            return $select;
        }

        if ($type === 'date') {
            return DatePicker::make($name)->label($label);
        }

        if ($type === 'datetime') {
            return DateTimePicker::make($name)->label($label);
        }

        if ($type === 'boolean') {
            return Toggle::make($name)->label($label);
        }

        if ($type === 'number') {
            return TextInput::make($name)->label($label)->numeric();
        }

        if ($type === 'textarea') {
            return Textarea::make($name)->label($label)->rows(3);
        }

        if ($type === 'file') {
            $type = 'document';
        }

        if ($type === 'image') {
            $directory = is_array($definition) && isset($definition['directory'])
                ? (string) $definition['directory']
                : 'images';
            $visibility = is_array($definition) && isset($definition['visibility'])
                ? (string) $definition['visibility']
                : 'public';

            $image = FileUpload::make($name)
                ->label($label)
                ->image()
                ->disk('s3')
                ->visibility($visibility)
                ->previewable(false)
                ->maxSize(ImageStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                ->helperText(ImageStorage::uploadHelperText())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, $directory, $visibility))
                ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, $directory));

            if (is_array($definition) && isset($definition['helperText'])) {
                $image->helperText(trim((string) $definition['helperText']) . ' ' . ImageStorage::uploadHelperText());
            }

            if (is_array($definition) && isset($definition['imagePreviewHeight'])) {
                $image->imagePreviewHeight((string) $definition['imagePreviewHeight']);
            }

            if (is_array($definition) && array_key_exists('previewable', $definition)) {
                $image->previewable((bool) $definition['previewable']);
            }

            if (is_array($definition) && isset($definition['panelLayout'])) {
                $image->panelLayout((string) $definition['panelLayout']);
            }

            if (is_array($definition) && ($definition['required'] ?? false) === true) {
                $image->required();
            }

            return $image;
        }

        if ($type === 'document') {
            $directory = is_array($definition) && isset($definition['directory'])
                ? (string) $definition['directory']
                : 'documents';
            $acceptedMimeTypes = is_array($definition) && isset($definition['accepted_mime_types'])
                ? (array) $definition['accepted_mime_types']
                : DocumentStorage::acceptedMimeTypes();

            $document = FileUpload::make($name)
                ->label($label)
                ->disk('s3')
                ->visibility('private')
                ->previewable(false)
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes($acceptedMimeTypes)
                ->helperText(DocumentStorage::uploadHelperText())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, $directory))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, $directory));

            if (is_array($definition) && isset($definition['file_name_field'])) {
                $document->storeFileNamesIn((string) $definition['file_name_field']);
            }

            if (is_array($definition) && isset($definition['helperText'])) {
                $document->helperText(trim((string) $definition['helperText']) . ' ' . DocumentStorage::uploadHelperText());
            }

            if (is_array($definition) && ($definition['required'] ?? false) === true) {
                $document->required();
            }

            return $document;
        }

        if ($type === 'password') {
            return TextInput::make($name)
                ->label($label)
                ->password()
                ->dehydrated(fn (?string $state): bool => filled($state));
        }

        if ($type === 'badge') {
            return TextInput::make($name)->label($label)->readOnly();
        }

        return TextInput::make($name)->label($label);
    }

    private static function isVirtualTranslatedField(string $name): bool
    {
        $field = str($name)->afterLast('.')->toString();

        return $field === 'title_id'
            || $field === 'content_id'
            || $field === 'message_id'
            || $field === 'name_id'
            || $field === 'description_id';
    }
}
