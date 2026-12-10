<?php

namespace App\Filament\App\Resources\Injuries\RelationManagers;

use App\Filament\App\Resources\InjuryReferrals\InjuryReferralResource;
use App\Models\HealthPartner;
use App\Models\Injury;
use App\Models\InjuryReferral;
use App\Models\User;
use App\Services\InjuryReferralService;
use App\Support\DocumentStorage;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class InjuryReferralsRelationManager extends RelationManager
{
    protected static string $relationship = 'referrals';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Injury
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('referral.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('healthPartner.name')->label('Mitra kesehatan')->searchable(),
                TextColumn::make('referral_date')->label('Tanggal rujuk')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => InjuryReferralResource::statusLabels()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => InjuryReferralResource::statusColor($state)),
                TextColumn::make('follow_up_notes')->label('Tindak lanjut')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->orderByDesc('injury_referrals.referral_date')
                ->orderByDesc('injury_referrals.id'))
            ->headerActions([
                Action::make('createReferral')
                    ->label('Buat Rujukan')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canPermission('referral.create'))
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $injury = $this->getOwnerRecord();
                        abort_unless($user instanceof User && $injury instanceof Injury, 403);
                        app(InjuryReferralService::class)->create($user, $injury, $data);
                        Notification::make()->success()->title('Rujukan dibuat')->send();
                    }),
            ])
            ->recordActions([
                Action::make('viewDocument')
                    ->label('Lihat dokumen')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (InjuryReferral $record): ?string => DocumentStorage::temporaryUrl($record->document_path))
                    ->openUrlInNewTab()
                    ->visible(fn (InjuryReferral $record): bool => static::canPermission('referral.view') && filled($record->document_path)),
                Action::make('updateReferral')
                    ->label('Edit')
                    ->schema($this->formComponents())
                    ->fillForm(fn (InjuryReferral $record): array => $record->only(['health_partner_id', 'referral_date', 'status', 'document_path', 'follow_up_notes']))
                    ->visible(fn (): bool => static::canPermission('referral.update'))
                    ->action(function (InjuryReferral $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryReferralService::class)->update($user, $record, $data);
                    }),
                Action::make('completeReferral')
                    ->label('Selesaikan')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (InjuryReferral $record): bool => $record->status !== 'completed' && static::canPermission('referral.complete'))
                    ->action(function (InjuryReferral $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(InjuryReferralService::class)->complete($user, $record);
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('health_partner_id')->label('Mitra kesehatan')->options(fn (): array => HealthPartner::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            DatePicker::make('referral_date')->label('Tanggal rujuk')->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())->required(),
            Select::make('status')->label('Status')->options(['referred' => 'Dirujuk', 'in_treatment' => 'Dalam perawatan', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'])->default('referred')->required(),
            FileUpload::make('document_path')
                ->label('Dokumen')
                ->disk('s3')
                ->visibility('private')
                ->previewable(false)
                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                ->helperText(DocumentStorage::uploadHelperText())
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, 'injuries/referrals'))
                ->dehydrateStateUsing(fn (mixed $state): mixed => DocumentStorage::guardPath($state, 'injuries/referrals')),
            Textarea::make('follow_up_notes')->label('Catatan tindak lanjut')->rows(3),
        ];
    }

    private static function canPermission(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }
}
