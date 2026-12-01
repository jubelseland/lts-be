<?php

namespace App\Livewire;

use App\Models\LtsUser;
use App\Models\Tenant;
use Illuminate\View\View;
use Livewire\Component;

class LtsTenantSwitcher extends Component
{
    public function mount(): void
    {
        $this->operator();
    }

    public function render(): View
    {
        $this->operator();

        return view('livewire.lts-tenant-switcher', [
            'tenants' => Tenant::query()
                ->select(['id', 'name', 'slug', 'status'])
                ->orderBy('name')
                ->limit(10)
                ->get(),
        ]);
    }

    private function operator(): LtsUser
    {
        $operator = auth('lts')->user();

        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

        return $operator;
    }
}
