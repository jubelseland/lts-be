<?php

namespace App\Filament\Lts\Resources\Tenants\Widgets;

use App\Filament\Lts\Resources\Tenants\Pages\ListTenants;
use App\Models\User;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class TenantSummaryStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Ringkasan SSB';

    protected ?string $description = 'Total SSB dan akun Super Admin aktif sesuai filter.';

    protected int | string | array $columnSpan = 'full';

    protected int | array | null $columns = ['default' => 1, 'sm' => 2, 'xl' => 4];

    protected function getTablePage(): string
    {
        return ListTenants::class;
    }

    #[On('tenant-summary-updated')]
    public function refreshSummary(): void {}

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $filteredTenantIds = (clone $this->getPageTableQuery())
            ->setEagerLoads([])
            ->reorder()
            ->select('tenants.id')
            ->toBase();

        $counts = (clone $this->getPageTableQuery())
            ->setEagerLoads([])
            ->reorder()
            ->select([])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN tenants.status = 'active' THEN 1 ELSE 0 END), 0) as active_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN tenants.status IN ('inactive', 'suspended') THEN 1 ELSE 0 END), 0) as paused_count")
            ->toBase()
            ->first();

        $superAdminsQuery = User::query()
            ->whereIn('tenant_id', clone $filteredTenantIds)
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query): Builder => $query
                ->whereColumn('roles.tenant_id', 'users.tenant_id')
                ->where('roles.code', 'admin'));

        $activeSuperAdminsCount = (clone $superAdminsQuery)->count();
        $ssbWithAdminCount = (clone $superAdminsQuery)->distinct('tenant_id')->count('tenant_id');

        $total = (int) ($counts->total ?? 0);
        $activeCount = (int) ($counts->active_count ?? 0);
        $pausedCount = (int) ($counts->paused_count ?? 0);

        return [
            Stat::make('Total SSB', number_format($total, 0, ',', '.'))
                ->description('Semua SSB terdaftar')
                ->icon('heroicon-o-building-office-2')
                ->color('primary'),
            Stat::make('SSB Aktif', number_format($activeCount, 0, ',', '.'))
                ->description('Siap beroperasi & ikut kompetisi')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Nonaktif / Ditangguhkan', number_format($pausedCount, 0, ',', '.'))
                ->description('Akses operasional dihentikan')
                ->icon('heroicon-o-pause-circle')
                ->color($pausedCount > 0 ? 'warning' : 'gray'),
            Stat::make('Super Admin SSB Aktif', number_format($activeSuperAdminsCount, 0, ',', '.'))
                ->description("Tersebar di {$ssbWithAdminCount} SSB")
                ->icon('heroicon-o-shield-check')
                ->color('info'),
        ];
    }
}
