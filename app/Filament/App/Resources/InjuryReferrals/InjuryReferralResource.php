<?php

namespace App\Filament\App\Resources\InjuryReferrals;

use App\Filament\App\Resources\TenantResource;
use App\Models\InjuryReferral;
use App\Support\DocumentStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class InjuryReferralResource extends TenantResource
{
    protected static bool $isDiscovered = false;

    protected static ?string $model = InjuryReferral::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Kesehatan';

    protected static ?string $navigationLabel = 'Rujukan Cedera';

    protected static ?string $modelLabel = 'Rujukan Cedera';

    protected static ?string $pluralModelLabel = 'Rujukan Cedera';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static string $viewPermission = 'referral.view';

    protected static ?string $createPermission = null;

    protected static ?string $updatePermission = 'referral.update';

    protected static array $formFields = ['injury_id' => ['type' => 'relation', 'model' => 'App\Models\Injury', 'display' => 'injury_type'], 'health_partner_id' => ['type' => 'relation', 'model' => 'App\Models\HealthPartner', 'display' => 'name'], 'referral_date' => 'date', 'status' => 'text', 'document_path' => ['type' => 'document', 'directory' => 'injuries/referrals'], 'follow_up_notes' => 'textarea'];

    protected static array $tableFields = ['injury.student.name' => 'text', 'healthPartner.name' => 'text', 'referral_date' => 'date', 'status' => 'badge'];

    protected static array $filters = [];

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('injury.student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('healthPartner.name')->label('Mitra kesehatan')->searchable()->sortable(),
                TextColumn::make('referral_date')->label('Tanggal rujuk')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => static::statusLabels()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
                TextColumn::make('follow_up_notes')
                    ->label('Tindak lanjut')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('viewDocument')
                    ->label('Lihat dokumen')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (InjuryReferral $record): ?string => DocumentStorage::temporaryUrl($record->document_path))
                    ->openUrlInNewTab()
                    ->visible(fn (InjuryReferral $record): bool => static::canView($record) && filled($record->document_path)),
                EditAction::make()->visible(fn (Model $record): bool => static::canEdit($record)),
                DeleteAction::make()->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['injury.student', 'healthPartner'])
            ->orderByDesc('injury_referrals.referral_date')
            ->orderByDesc('injury_referrals.id');
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            'referred' => 'Dirujuk',
            'in_treatment' => 'Dalam perawatan',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ];
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'referred' => 'info',
            'in_treatment' => 'warning',
            'completed' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageInjuryReferrals::route('/'),
        ];
    }
}
