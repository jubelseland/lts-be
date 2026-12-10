<?php

namespace App\Filament\Platform\Pages;

use App\Enums\DeploymentMode;
use App\Models\FinanceBill;
use App\Services\DeploymentModeSwitcher;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

class DeploymentModePreflight extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Preflight mode';

    protected static ?string $title = 'Preflight Mode dan Tagihan';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.platform.pages.deployment-mode-preflight';

    public static function canAccess(): bool
    {
        return DeploymentModeSettings::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (): array {
                $switcher = app(DeploymentModeSwitcher::class);
                $modes = [
                    DeploymentMode::DedicatedTenant->value => 'Binna Banua (Dedicated)',
                    DeploymentMode::SaaSMultiTenant->value => 'Liga TopSkor (SaaS Multi Tenant)',
                ];
                $records = [];

                foreach ($modes as $modeValue => $label) {
                    $mode = DeploymentMode::from($modeValue);
                    $result = $switcher->preflight($mode);
                    $records[$modeValue] = [
                        'mode' => $label,
                        'status' => $result->allowed ? 'Lulus' : 'Perlu tindakan',
                        'version' => $result->currentVersion,
                        'blockers' => $result->blockers === [] ? 'Tidak ada' : implode(' ', $result->blockers),
                    ];
                }

                return $records;
            })
            ->columns([
                TextColumn::make('mode')
                    ->label('Mode target'),
                TextColumn::make('status')
                    ->label('Preflight')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Lulus' ? 'success' : 'warning'),
                TextColumn::make('version')
                    ->label('Versi konfigurasi')
                    ->numeric(),
                TextColumn::make('blockers')
                    ->label('Blocker')
                    ->wrap(),
            ])
            ->paginated(false)
            ->emptyStateHeading('Preflight belum tersedia');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'financeBillCount' => FinanceBill::query()->count(),
            'latestFinanceBill' => FinanceBill::query()->latest()->value('invoice_number'),
        ];
    }
}
