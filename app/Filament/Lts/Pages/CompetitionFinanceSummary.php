<?php

namespace App\Filament\Lts\Pages;

use App\Models\Competition;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use App\Support\RupiahFormatter;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use UnitEnum;

/** @property-read Schema $form */
class CompetitionFinanceSummary extends Page
{
    protected static ?string $slug = 'competition-finance';

    protected static ?string $navigationLabel = 'Ringkasan';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan Kompetisi';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Ringkasan Keuangan Kompetisi';

    protected string $view = 'filament.lts.pages.competition-finance-summary';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active
            && $user->hasAnyPermission('competition-finance.view', 'competition-finance.manage');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')->label('Kompetisi')->searchable()->live()->required()
                ->options(fn (): array => Competition::query()
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Competition::query()->whereKey($value)->value('name') : null),
        ])->statePath('data');
    }

    /** @return array{total_invoiced: int, total_received: int, outstanding: int, total_expenses: int, net_cash: int}|null */
    public function summary(): ?array
    {
        $user = Filament::auth()->user();
        $competitionId = $this->data['competition_id'] ?? null;

        if (! $user instanceof LtsUser || ! $user->hasAnyPermission('competition-finance.view', 'competition-finance.manage') || blank($competitionId)) {
            return null;
        }

        $competition = Competition::query()->whereKey($competitionId)->first();

        return $competition ? app(CompetitionFinanceService::class)->summary($competition) : null;
    }

    public function money(int $amount): string
    {
        return RupiahFormatter::format($amount);
    }
}
