<?php

namespace App\Filament\App\Widgets;

use App\Models\Employee;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Livewire\Attributes\On;

class EmployeeSummaryStats extends ModuleSummaryStats
{
    #[On('employee-summary-updated')]
    public function refreshSummary(): void {}

    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $counts = Employee::query()
            ->where('tenant_id', $tenantId)
            ->selectRaw(
                'COUNT(*) AS total, '
                . 'COALESCE(SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END), 0) AS active, '
                . 'COALESCE(SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END), 0) AS without_account',
                [true],
            )
            ->first();
        $coaches = Employee::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('user', function (Builder $userQuery) use ($tenantId): void {
                $userQuery->where('users.tenant_id', $tenantId)
                    ->whereExists(function (QueryBuilder $roleQuery) use ($tenantId): void {
                        $roleQuery
                            ->selectRaw('1')
                            ->from('user_roles')
                            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                            ->whereColumn('user_roles.user_id', 'users.id')
                            ->where('roles.tenant_id', $tenantId)
                            ->where('roles.code', 'pelatih');
                    });
            })
            ->count();
        $total = (int) ($counts?->total ?? 0);
        $active = (int) ($counts?->active ?? 0);
        $withoutAccount = (int) ($counts?->without_account ?? 0);

        return [
            $this->stat('Total personel', $this->countValue($total), 'Official dan pelatih', Heroicon::OutlinedUsers, 'primary'),
            $this->stat('Personel aktif', $this->countValue($active), 'Sedang bertugas', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Pelatih', $this->countValue($coaches), 'Memiliki peran pelatih', Heroicon::OutlinedAcademicCap, 'info'),
            $this->stat('Belum terhubung akun', $this->countValue($withoutAccount), 'Perlu dilengkapi', Heroicon::OutlinedExclamationTriangle, $withoutAccount > 0 ? 'warning' : 'success'),
        ];
    }
}
