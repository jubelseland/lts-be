<?php

namespace App\Filament\App\Pages;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionType;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionQris;
use App\Models\LtsZone;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionPaymentFeeQuoter;
use App\Services\CompetitionPaymentProofService;
use App\Services\TenantCompetitionRegistrationService;
use App\Support\NotificationBody;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class AvailableCompetitions extends Page implements HasTable
{
    use InteractsWithTable;
    use RequiresSubscriptionFeature;

    protected static ?string $slug = 'kompetisi-tersedia';

    protected static ?string $navigationLabel = 'Kompetisi Tersedia';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 2;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?string $title = 'Kompetisi Tersedia';

    protected string $view = 'filament.app.pages.available-competitions';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return static::includedInPlan()
            && $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('tournament.view'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $tenantId = Filament::auth()->user()?->tenant_id;
                $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
                $resolvedZone = $tenant?->resolvedZone();

                return Competition::query()
                    ->where('status', 'registration')
                    ->with(['zone.region'])
                    ->where(function (Builder $zoneQuery) use ($resolvedZone): void {
                        $zoneQuery->whereNull('lts_zone_id');

                        if ($resolvedZone instanceof LtsZone) {
                            $zoneQuery->orWhere('lts_zone_id', $resolvedZone->getKey());
                        }
                    })
                    ->withCount(['categories' => fn (Builder $query): Builder => $query
                        ->where('is_active', true)
                        ->whereHas('ageGroup', fn (Builder $ageGroupQuery): Builder => $ageGroupQuery->where('is_active', true))])
                    ->when($tenantId !== null, fn (Builder $query): Builder => $query->withCount([
                        'entries as tenant_draft_registrations_count' => fn (Builder $entries): Builder => $entries
                            ->where('tenant_id', $tenantId)
                            ->where('status', CompetitionEntryStatus::Draft->value),
                        'entries as tenant_submitted_registrations_count' => fn (Builder $entries): Builder => $entries
                            ->where('tenant_id', $tenantId)
                            ->where('status', CompetitionEntryStatus::Submitted->value),
                        'entries as tenant_review_registrations_count' => fn (Builder $entries): Builder => $entries
                            ->where('tenant_id', $tenantId)
                            ->where('status', CompetitionEntryStatus::UnderReview->value),
                        'entries as tenant_approved_registrations_count' => fn (Builder $entries): Builder => $entries
                            ->where('tenant_id', $tenantId)
                            ->where('status', CompetitionEntryStatus::Approved->value),
                    ]))
                    ->orderBy('starts_on')
                    ->orderBy('name');
            })
            ->columns([
                TextColumn::make('name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('season_label')->label('Musim')->placeholder('—')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->formatStateUsing(fn (CompetitionType $state): string => $state->getLabel())
                    ->color('info'),
                TextColumn::make('zone.name')
                    ->label('Zona wilayah')
                    ->badge()
                    ->color(fn (Competition $record): string => $record->lts_zone_id === null ? 'gray' : 'primary')
                    ->placeholder('Semua wilayah'),
                TextColumn::make('categories_count')->label('Kategori tersedia')->numeric(),
                TextColumn::make('tenant_registration_status')
                    ->label('Status SSB')
                    ->state(fn (Competition $record): string => match (true) {
                        $record->tenant_approved_registrations_count > 0 => 'Disetujui',
                        $record->tenant_review_registrations_count > 0 => 'Sedang ditinjau',
                        $record->tenant_submitted_registrations_count > 0 => 'Diajukan',
                        $record->tenant_draft_registrations_count > 0 => 'Draf · lanjutkan',
                        default => 'Belum terdaftar',
                    })
                    ->badge()
                    ->color(fn (Competition $record): string => match (true) {
                        $record->tenant_approved_registrations_count > 0 => 'success',
                        $record->tenant_review_registrations_count > 0 => 'warning',
                        $record->tenant_submitted_registrations_count > 0 => 'info',
                        $record->tenant_draft_registrations_count > 0 => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('starts_on')->label('Mulai')->date('d M Y')->placeholder('Belum ditentukan')->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date('d M Y')->placeholder('Belum ditentukan')->sortable(),
            ])
            ->recordActions([
                Action::make('register')
                    ->label(fn (Competition $record): string => $record->tenant_draft_registrations_count > 0 ? 'Lanjutkan' : 'Daftar')
                    ->button()
                    ->color('primary')
                    ->visible(function (Competition $record): bool {
                        $tenantId = Filament::auth()->user()?->tenant_id;
                        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;

                        return self::canRegister()
                            && $tenant instanceof Tenant
                            && $tenant->isEligibleForCompetition($record)
                            && self::registerableCategories($record)->exists();
                    })
                    ->modalHeading(fn (Competition $record): string => 'Daftar ke ' . $record->name)
                    ->modalDescription('Pilih kategori dan Tim Kompetisi. Untuk kategori berbiaya, lakukan pembayaran via QRIS lalu unggah foto bukti pembayaran agar dapat diverifikasi admin LTS.')
                    ->modalSubmitActionLabel('Kirim pendaftaran')
                    ->modalWidth('2xl')
                    ->schema(fn (Competition $record): array => [
                        Select::make('competition_category_id')
                            ->label('Kategori kompetisi')
                            ->options(fn (): array => self::registerableCategories($record)
                                ->orderBy('name')
                                ->with('ageGroup')
                                ->get()
                                ->mapWithKeys(fn (CompetitionCategory $category): array => [
                                    $category->getKey() => $category->ageGroup->name . ' · ' . self::categoryFeeLabel($category->registration_fee),
                                ])
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $teams = self::teamOptions($state);

                                $set(
                                    'tournament_team_id',
                                    count($teams) === 1 ? (string) array_key_first($teams) : null,
                                );
                            })
                            ->helperText('Kategori yang sudah diajukan atau disetujui tidak dapat didaftarkan ulang. Draf yang belum dikirim tetap dapat dilanjutkan.')
                            ->required(),
                        Select::make('tournament_team_id')
                            ->label('Tim Kompetisi SSB')
                            ->options(fn (Get $get): array => self::teamOptions($get('competition_category_id')))
                            ->searchable()
                            ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                            ->required()
                            ->validationMessages([
                                'required' => 'Pilih Tim Kompetisi sebelum mengirim pendaftaran.',
                            ])
                            ->noOptionsMessage('Belum ada tim yang cocok')
                            ->helperText(fn (Get $get): string => blank($get('competition_category_id'))
                                ? 'Pilih kategori kompetisi dulu, lalu pilih tim yang kelompok usianya sama.'
                                : (self::teamOptions($get('competition_category_id')) === []
                                    ? 'Belum ada tim dengan pemain untuk kelompok usia kategori ini. Buka menu Tim Kompetisi, buat tim untuk kelompok usia tersebut, lalu tambahkan pemainnya.'
                                    : 'Hanya tim yang kelompok usianya sama dan sudah punya pemain yang tampil di sini. Jika hanya ada satu tim yang cocok, tim tersebut dipilih otomatis.')),
                        Placeholder::make('static_qris_preview')
                            ->hiddenLabel()
                            ->content(fn (Get $get): HtmlString => self::qrisPreviewHtml(self::selectedCategoryFee($get('competition_category_id'))))
                            ->visible(fn (Get $get): bool => self::selectedCategoryHasRegistrationFee($get('competition_category_id'))),
                        FileUpload::make('proof_file')
                            ->label('Foto bukti pembayaran')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)
                            ->storeFiles(false)
                            ->required(fn (Get $get): bool => self::selectedCategoryHasRegistrationFee($get('competition_category_id')))
                            ->visible(fn (Get $get): bool => self::selectedCategoryHasRegistrationFee($get('competition_category_id')))
                            ->helperText('JPG, PNG, atau WebP. Maksimal 5 MB.'),
                        Textarea::make('notes')
                            ->label('Catatan (opsional)')
                            ->rows(3)
                            ->maxLength(5000)
                            ->columnSpanFull(),
                    ])
                    ->action(function (
                        Action $action,
                        Competition $record,
                        array $data,
                        TenantCompetitionRegistrationService $service,
                        CompetitionPaymentProofService $proofService,
                    ): void {
                        $user = Filament::auth()->user();

                        abort_unless($user instanceof User && $user->tenant_id !== null && self::canRegister(), 403);

                        $tenant = Tenant::query()->findOrFail($user->tenant_id);
                        $requiresProof = self::selectedCategoryHasRegistrationFee($data['competition_category_id'] ?? null);
                        $proofFile = $data['proof_file'] ?? null;

                        if ($requiresProof && ! $proofFile instanceof UploadedFile) {
                            throw ValidationException::withMessages(['proof_file' => 'Unggah foto bukti pembayaran untuk kategori berbiaya.']);
                        }

                        $payment = null;

                        try {
                            DB::transaction(function () use ($record, $data, $tenant, $service, $proofService, $user, $requiresProof, $proofFile, &$payment): void {
                                $entry = $service->register($tenant, [
                                    'competition_id' => (string) $record->getKey(),
                                    'competition_category_id' => (string) $data['competition_category_id'],
                                    'tournament_team_id' => (string) $data['tournament_team_id'],
                                    'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
                                ]);

                                if (! $requiresProof) {
                                    return;
                                }

                                $invoice = $entry->invoice()->first();

                                if (! $invoice instanceof CompetitionInvoice || ! $proofFile instanceof UploadedFile) {
                                    throw ValidationException::withMessages(['proof_file' => 'Tagihan atau foto bukti pembayaran tidak tersedia. Silakan coba kembali.']);
                                }

                                $method = CompetitionQris::active() instanceof CompetitionQris
                                    ? CompetitionPaymentMethod::Qris
                                    : CompetitionPaymentMethod::BankTransfer;

                                $payment = $proofService->submit($invoice, $user, $proofFile, now()->toDateTimeString(), method: $method, withRegistration: true);
                            });
                        } catch (Throwable $exception) {
                            if ($payment !== null && filled($payment->proof_path)) {
                                Storage::disk('s3')->delete($payment->proof_path);
                            }

                            if ($exception instanceof ValidationException) {
                                Notification::make()
                                    ->danger()
                                    ->title('Pendaftaran belum dapat dikirim')
                                    ->body(NotificationBody::fromText(collect($exception->errors())->flatten()->unique()->implode("\n")))
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }

                            throw $exception;
                        }

                        Notification::make()
                            ->success()
                            ->title($requiresProof ? 'Pendaftaran dan bukti pembayaran berhasil dikirim.' : 'Pendaftaran tim berhasil dikirim.')
                            ->body($requiresProof
                                ? 'Admin LTS akan meninjau bukti pembayaran. Status pendaftaran dapat dipantau di Riwayat Pendaftaran.'
                                : 'Status pendaftaran dapat dipantau di Riwayat Pendaftaran.')
                            ->send();
                    }),
            ])
            ->description(fn (): string => self::competitionScopeDescription())
            ->emptyStateHeading('Belum ada kompetisi yang membuka pendaftaran')
            ->emptyStateDescription(fn (): string => self::competitionScopeDescription());
    }

    private static function canRegister(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && ($user->hasRole('admin') || $user->hasPermission('tournament.team.manage'));
    }

    private static function selectedCategoryHasRegistrationFee(mixed $categoryId): bool
    {
        return self::selectedCategoryFee($categoryId) > 0;
    }

    private static function selectedCategoryFee(mixed $categoryId): int
    {
        return filled($categoryId)
            ? (int) CompetitionCategory::query()->whereKey($categoryId)->value('registration_fee')
            : 0;
    }

    private static function qrisPreviewHtml(int $amount): HtmlString
    {
        $qris = CompetitionQris::active();

        return new HtmlString(view('filament.components.competition-qris-preview', [
            'qris' => $qris,
            'photoUrl' => $qris?->photoUrl(),
            'amount' => $amount,
            'breakdown' => $qris instanceof CompetitionQris
                ? app(CompetitionPaymentFeeQuoter::class)->tryQuote($amount)?->breakdown
                : null,
        ])->render());
    }

    private static function registerableCategories(Competition $competition): HasMany
    {
        $categories = $competition->categories();
        $tenantId = Filament::auth()->user()?->tenant_id;

        if ($tenantId === null) {
            return $categories->whereRaw('1 = 0');
        }

        return $categories
            ->where('is_active', true)
            ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereDoesntHave('bracket')
            ->whereDoesntHave('entries', fn (Builder $query): Builder => $query
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [
                    CompetitionEntryStatus::Submitted->value,
                    CompetitionEntryStatus::UnderReview->value,
                    CompetitionEntryStatus::Approved->value,
                ]));
    }

    /** @return array<string, string> */
    private static function teamOptions(?string $categoryId): array
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || $user->tenant_id === null) {
            return [];
        }

        $age = filled($categoryId)
            ? CompetitionCategory::query()->whereKey($categoryId)->with('ageGroup')->first()?->ageGroup?->age
            : null;

        if ($age === null) {
            return [];
        }

        return TournamentTeam::query()
            ->with(['ageClass', 'squad.ageClass'])
            ->where('tenant_id', $user->tenant_id)
            ->where(function (Builder $query) use ($age): void {
                $query
                    ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age))
                    ->orWhereHas('squad.ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age));
            })
            ->whereHas('rosters')
            ->withCount('rosters')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (TournamentTeam $team): array => [
                $team->getKey() => $team->name . ' · ' . ($team->resolvedAgeClass()?->name ?? $team->squad?->name ?? 'Kelompok usia belum diatur') . ' · ' . $team->rosters_count . ' pemain',
            ])
            ->all();
    }

    private static function competitionScopeDescription(): string
    {
        $tenantId = Filament::auth()->user()?->tenant_id;
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;

        if (! $tenant instanceof Tenant) {
            return 'Kompetisi resmi LTS yang membuka pendaftaran akan tampil di sini.';
        }

        $zone = $tenant->resolvedZone();

        if ($zone instanceof LtsZone) {
            $regionName = $zone->region?->name;
            $zoneLabel = filled($regionName) ? "{$regionName} — {$zone->name}" : $zone->name;

            return "Zona wilayah kompetisi SSB: {$zoneLabel}. Menampilkan kompetisi pada zona Anda dan kompetisi terbuka.";
        }

        if (filled($tenant->main_regency_code)) {
            $cityLabel = $tenant->main_city ?: $tenant->main_regency_code;

            return "Wilayah {$cityLabel} belum terhubung ke zona kompetisi LTS aktif. Hanya kompetisi terbuka tanpa batas zona yang ditampilkan.";
        }

        return 'Atur Provinsi hingga Desa/Kelurahan pada Profil Akademi untuk menyinkronkan zona wilayah SSB dan mengikuti kompetisi berbasis zona.';
    }

    private static function categoryFeeLabel(?int $fee): string
    {
        return ($fee ?? 0) > 0 ? 'Biaya Rp ' . number_format((int) $fee, 0, ',', '.') : 'Tanpa biaya pendaftaran';
    }
}
