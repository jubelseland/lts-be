<?php

namespace App\Livewire;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Services\LtsTenantImpersonationService;
use Illuminate\View\View;
use Livewire\Component;

class LtsTenantSwitcher extends Component
{
    /** Both the auth guard and the route prefix of the panel showing the switcher. */
    protected const string PANEL = 'lts';

    public function mount(): void
    {
        $this->operator();
    }

    public function render(): View
    {
        $this->operator();

        return view('livewire.lts-tenant-switcher', [
            'panel' => static::PANEL,
            'tenants' => Tenant::query()
                ->select(['id', 'name', 'slug', 'status'])
                ->orderBy('name')
                ->limit(10)
                ->get(),
        ]);
    }

    private function operator(): LtsUser | PlatformUser
    {
        $operator = auth(static::PANEL)->user();

        abort_unless(
            ($operator instanceof LtsUser || $operator instanceof PlatformUser)
                && LtsTenantImpersonationService::mayImpersonate($operator),
            403,
        );

        return $operator;
    }
}
