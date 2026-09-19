<?php

use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
use App\Filament\App\Resources\FinancePayments\Pages\ManageFinancePayments;
use App\Filament\App\Resources\Injuries\Pages\ManageInjuries;
use App\Filament\App\Resources\MarketplaceOrders\Pages\ManageMarketplaceOrders;
use App\Filament\App\Resources\Squads\StudentAttendances\Pages\ManageStudentAttendances;
use App\Filament\App\Resources\StudentLeaves\Pages\ManageStudentLeaves;
use App\Filament\App\Resources\TrainingSessions\Pages\ManageTrainingSessions;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('API-backed admin modules refresh their tables automatically', function (): void {
    $pages = [
        ManageEmployeeLeaves::class,
        ManageStudentAttendances::class,
        ManageStudentLeaves::class,
        ManageInjuries::class,
        ManageFinancePayments::class,
        ManageMarketplaceOrders::class,
        ManageTrainingSessions::class,
    ];

    foreach ($pages as $page) {
        $component = Livewire::actingAs($this->admin)->test($page);

        expect($component->instance()->getTable()->getPollingInterval())
            ->toBe('10s', $page);
    }
});
