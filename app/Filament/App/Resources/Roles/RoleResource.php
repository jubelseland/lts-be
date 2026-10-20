<?php

namespace App\Filament\App\Resources\Roles;

use App\Filament\App\Resources\TenantResource;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Database\Seeders\PermissionCatalog;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class RoleResource extends TenantResource
{
    /** @var array<string, string> */
    private const PERMISSION_GROUP_LABELS = [
        'dashboard' => 'Dashboard',
        'tenant' => 'Data Master',
        'employee' => 'Personel',
        'coach' => 'Personel',
        'employee_attendance' => 'Personel',
        'coach_attendance' => 'Personel',
        'employee_leave' => 'Personel',
        'student' => 'Siswa',
        'age_class' => 'Siswa',
        'squad' => 'Siswa',
        'student_attendance' => 'Siswa',
        'student_leave' => 'Siswa',
        'training_period' => 'Latihan',
        'promotion' => 'Latihan',
        'schedule' => 'Latihan',
        'session' => 'Latihan',
        'calendar' => 'Latihan',
        'report' => 'Rapor & Prestasi',
        'achievement_type' => 'Rapor & Prestasi',
        'achievement' => 'Rapor & Prestasi',
        'tournament' => 'Turnamen',
        'injury' => 'Kesehatan',
        'health_partner' => 'Kesehatan',
        'referral' => 'Kesehatan',
        'bill_type' => 'Keuangan',
        'billing_rule' => 'Keuangan',
        'fee_override' => 'Keuangan',
        'finance_bill' => 'Keuangan',
        'scholarship' => 'Keuangan',
        'finance_payment' => 'Keuangan',
        'marketplace' => 'Toko Merchandise',
        'announcement' => 'Manajemen Konten',
        'home_banner' => 'Manajemen Konten',
        'notification' => 'Manajemen Konten',
        'user' => 'Akun & Akses',
        'role' => 'Akun & Akses',
    ];

    /** @var array<string, string> */
    private const PERMISSION_FEATURE_LABELS = [
        'dashboard.dashboard' => 'Dashboard',
        'tenant.profile' => 'Profil Akademi & Pengaturan',
        'tenant.settings' => 'Pengaturan Umum',
        'tenant.attendance_settings' => 'Pengaturan Absensi',
        'employee.employee' => 'Data Official & Pelatih',
        'coach.coach' => 'List Pelatih',
        'employee_attendance.employee_attendance' => 'Absensi Official & Pelatih',
        'coach_attendance.coach_attendance' => 'Absensi Coach',
        'employee_leave.employee_leave' => 'Izin Official & Pelatih',
        'student.student' => 'Data Siswa',
        'student.registration' => 'Pendaftaran Siswa',
        'student.account' => 'Akun Siswa',
        'student.guardian' => 'Wali Siswa',
        'student.document' => 'Dokumen Siswa',
        'age_class.age_class' => 'Kelompok Usia',
        'squad.squad' => 'Data Tim',
        'training_period.training_period' => 'Periode Akademik',
        'promotion.promotion' => 'Kenaikan Tahunan',
        'schedule.schedule' => 'Buat Jadwal',
        'session.session' => 'Manajemen Jadwal',
        'session.attendance' => 'Absensi Sesi',
        'calendar.calendar' => 'Kalender',
        'student_attendance.student_attendance' => 'Absensi Siswa',
        'student_leave.student_leave' => 'Izin Siswa',
        'report.report' => 'Data Rapor',
        'achievement_type.achievement_type' => 'Jenis Prestasi',
        'achievement.achievement' => 'Data Prestasi',
        'tournament.tournament' => 'Turnamen',
        'tournament.team' => 'Tournament Team',
        'tournament.roster' => 'Roster Tournament',
        'tournament.match' => 'Pertandingan',
        'injury.injury' => 'Cedera',
        'health_partner.health_partner' => 'Mitra Kesehatan',
        'referral.referral' => 'Rujukan Cedera',
        'bill_type.bill_type' => 'Jenis Tagihan',
        'billing_rule.billing_rule' => 'Aturan Tagihan',
        'fee_override.fee_override' => 'Override Tagihan Siswa',
        'finance_bill.finance_bill' => 'Tagihan Siswa',
        'scholarship.scholarship' => 'Data Beasiswa',
        'finance_payment.finance_payment' => 'Riwayat Pembayaran',
        'marketplace.category' => 'Kategori Produk',
        'marketplace.product' => 'Data Produk',
        'marketplace.order' => 'Riwayat Pesanan',
        'marketplace.qris' => 'QRIS Marketplace',
        'announcement.announcement' => 'Data Pengumuman',
        'home_banner.home_banner' => 'Banner Beranda',
        'notification.notification' => 'Notifikasi',
        'user.user' => 'Data Pengguna',
        'role.role' => 'Peran & Izin',
    ];

    protected static ?string $model = Role::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Akun & Akses';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Peran & Izin';

    protected static ?string $modelLabel = 'Peran';

    protected static ?string $pluralModelLabel = 'Peran';

    protected static string $viewPermission = 'role.view';

    protected static ?string $createPermission = 'role.create';

    protected static ?string $updatePermission = 'role.update';

    protected static ?string $deletePermission = 'role.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Peran')
                ->description('Buat peran khusus untuk mengatur akses pengguna di Akademi. Role baru otomatis mendapat seluruh pilihan akses pada modul utama Pelatih. Akses tersebut dapat disesuaikan setelah role dibuat.')
                ->extraAttributes(['class' => 'ssb-role-form'])
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')
                            ->label('Nama Peran')
                            ->placeholder('Contoh: Operator Keuangan')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $set('code', static::codeFromName($state));
                            })
                            ->columnSpan(1),
                        TextInput::make('code')
                            ->label('Role')
                            ->placeholder('Terisi otomatis dari Nama Peran')
                            ->helperText('Kode role dibuat otomatis dalam lowercase dengan spasi diganti underscore.')
                            ->required()
                            ->alphaDash()
                            ->maxLength(100)
                            ->readOnly()
                            ->unique(
                                Role::class,
                                'code',
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('tenant_id', auth()->user()?->tenant_id),
                            )
                            ->validationMessages(['unique' => 'Role tersebut sudah tersedia. Gunakan nama role lain.'])
                            ->columnSpan(1),
                    ]),
                ]),
        ]);
    }

    public static function codeFromName(?string $name): string
    {
        return Str::slug($name ?? '', '_');
    }

    /** @return list<string> */
    public static function defaultPermissionIds(): array
    {
        return Permission::query()
            ->whereIn('module', PermissionCatalog::coachDashboardModules())
            ->pluck('id')
            ->map(fn (mixed $permissionId): string => (string) $permissionId)
            ->all();
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Role
            && ! $record->is_system
            && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Role
            && ! $record->is_system
            && parent::canDelete($record);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('Role')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label('Pengguna')
                    ->counts('users')
                    ->badge()
                    ->color('info')
                    ->alignCenter()
                    ->placeholder('0')
                    ->sortable(),
                TextColumn::make('permissions_count')
                    ->label('Akses Fitur Dashboard & API')
                    ->counts('permissions')
                    ->badge()
                    ->color('success')
                    ->alignCenter()
                    ->placeholder('0')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('is_system')
                    ->label('Jenis peran')
                    ->options([
                        '1' => 'Bawaan sistem',
                        '0' => 'Khusus',
                    ]),
                SelectFilter::make('usage')
                    ->label('Penggunaan')
                    ->options([
                        'used' => 'Sudah digunakan',
                        'unused' => 'Belum digunakan',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'used' => $query->whereHas('users'),
                        'unused' => $query->whereDoesntHave('users'),
                        default => $query,
                    }),
            ])
            ->description('Kelola role dan akses fitur dashboard dan API pengguna dalam satu tempat.')
            ->emptyStateHeading('Belum ada role')
            ->emptyStateDescription('Tambahkan role custom untuk mengatur akses fitur dashboard dan API.')
            ->recordActions([
                EditAction::make()
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit peran')
                    ->visible(fn (Model $record): bool => static::canEdit($record)),
                Action::make('assignPermissions')
                    ->label('Atur Akses Fitur')
                    ->icon(Heroicon::OutlinedKey)
                    ->iconButton()
                    ->tooltip('Atur izin peran')
                    ->modalHeading('Atur Akses Modul')
                    ->modalDescription('Daftar modul dashboard dan API beserta jenis akses yang tersedia. Permission bawaan role tetap tercentang dan dapat disesuaikan.')
                    ->modalWidth('7xl')
                    ->modalAlignment(Alignment::Center)
                    ->extraModalWindowAttributes([
                        'class' => 'ssb-role-permissions-modal',
                    ])
                    ->modalSubmitActionLabel('Simpan Akses')
                    ->schema([
                        ViewField::make('permissions')
                            ->label('Akses Modul')
                            ->view('filament.forms.components.role-permissions-table')
                            ->columnSpanFull(),
                    ])
                    ->fillForm(fn (Role $record): array => ['permissions' => static::permissionFormRows($record)])
                    ->visible(fn (Role $record): bool => ! $record->is_system
                        && ($user = auth()->user()) instanceof User
                        && ($user->hasRole('admin') || $user->hasPermission('role.assign_permission')))
                    ->action(function (Role $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && ($user->hasRole('admin') || $user->hasPermission('role.assign_permission')), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id && ! $record->is_system, 403);
                        $permissionIds = collect($data['permissions'] ?? [])
                            ->flatMap(fn (array $module): array => collect($module['features'] ?? [])
                                ->flatMap(fn (array $feature): array => $feature['access'] ?? [])
                                ->all())
                            ->filter(fn (mixed $permissionId): bool => filled($permissionId))
                            ->values()
                            ->all();

                        $record->permissions()->sync(Permission::query()->whereIn('id', $permissionIds)->pluck('id')->all());
                        Notification::make()->success()->title('Akses fitur peran diperbarui')->send();
                    }),
                DeleteAction::make()
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus peran')
                    ->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    /**
     * @return list<array{module: string, features: list<array{access_options: array<string, string>, feature: string, access: list<string>}>}>
     */
    private static function permissionFormRows(Role $record): array
    {
        $assignedPermissionIds = $record->permissions()
            ->pluck('permissions.id')
            ->map(fn (mixed $permissionId): string => (string) $permissionId)
            ->all();

        return Permission::query()
            ->orderBy('module')
            ->orderBy('action')
            ->get()
            ->groupBy(fn (Permission $permission): string => static::permissionGroupLabel($permission->module))
            ->sortBy(fn (Collection $permissions, string $group): int => static::permissionGroupOrder($group))
            ->map(function (Collection $modulePermissions) use ($assignedPermissionIds): array {
                /** @var Permission $firstPermission */
                $firstPermission = $modulePermissions->first();

                return [
                    'module' => static::permissionGroupLabel($firstPermission->module),
                    'features' => $modulePermissions
                        ->groupBy(fn (Permission $permission): string => $permission->module . '.' . static::permissionFeature($permission))
                        ->map(function (Collection $permissions) use ($assignedPermissionIds): array {
                            /** @var Permission $firstPermission */
                            $firstPermission = $permissions->first();
                            $accessOptions = $permissions->mapWithKeys(fn (Permission $permission): array => [
                                (string) $permission->getKey() => static::permissionAccessLabel($permission->action),
                            ])->all();

                            return [
                                'access_options' => $accessOptions,
                                'feature' => static::permissionFeatureLabel($firstPermission),
                                'access' => array_values(array_intersect(array_keys($accessOptions), $assignedPermissionIds)),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    private static function permissionGroupLabel(string $module): string
    {
        return self::PERMISSION_GROUP_LABELS[$module] ?? static::humanizePermissionPart($module);
    }

    private static function permissionGroupOrder(string $group): int
    {
        $order = array_values(array_unique(array_values(self::PERMISSION_GROUP_LABELS)));
        $position = array_search($group, $order, true);

        return $position === false ? count($order) : $position;
    }

    private static function permissionFeatureLabel(Permission $permission): string
    {
        $key = $permission->module . '.' . static::permissionFeature($permission);

        return self::PERMISSION_FEATURE_LABELS[$key] ?? static::humanizePermissionPart(static::permissionFeature($permission));
    }

    private static function permissionFeature(Permission $permission): string
    {
        $actionParts = explode('.', $permission->action);

        return count($actionParts) > 1
            ? implode('_', array_slice($actionParts, 0, -1))
            : $permission->module;
    }

    private static function humanizePermissionPart(string $value): string
    {
        return str($value)->replace('_', ' ')->headline()->toString();
    }

    private static function permissionAccessLabel(string $action): string
    {
        return match (str($action)->afterLast('.')->toString()) {
            'view' => 'Lihat',
            'create' => 'Tambah',
            'update' => 'Ubah',
            'delete', 'delete_draft' => 'Hapus',
            'manage' => 'Kelola',
            'activate' => 'Aktifkan',
            'deactivate', 'set_inactive' => 'Nonaktifkan',
            'set_alumni' => 'Jadikan Alumni',
            'reset_password' => 'Reset Password',
            'assign_role' => 'Atur Role',
            'duplicate' => 'Duplikat',
            'review' => 'Tinjau',
            'accept' => 'Setujui',
            'reject' => 'Tolak',
            'assign' => 'Tetapkan',
            'transfer' => 'Transfer',
            'end_membership', 'end_assignment' => 'Akhiri',
            'preview' => 'Pratinjau',
            'execute' => 'Jalankan',
            'generate' => 'Generate',
            'override_destination', 'override' => 'Override',
            'reschedule' => 'Jadwalkan Ulang',
            'change_coach' => 'Ganti Pelatih',
            'cancel' => 'Batalkan',
            'complete' => 'Selesaikan',
            'open' => 'Buka',
            'close' => 'Tutup',
            'export' => 'Ekspor',
            'admin_approve' => 'Setujui Admin',
            'admin_reject' => 'Tolak Admin',
            'record' => 'Catat',
            'reconcile' => 'Rekonsiliasi',
            'stock_update' => 'Perbarui Stok',
            'publish' => 'Publikasikan',
            'archive' => 'Arsipkan',
            'reorder' => 'Urutkan Ulang',
            default => static::humanizePermissionPart(str($action)->afterLast('.')->toString()),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageRoles::route('/'),
        ];
    }
}
