<?php

use App\Filament\App\Resources\PlayerReports\Pages\ManagePlayerReports;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Models\PlayerReport;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('data rapor filters reports by the selected academic period', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $selectedPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Januari - April 2030',
        'start_date' => '2030-01-01',
        'end_date' => '2030-04-30',
    ]);
    $otherPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Mei - Agustus 2030',
        'start_date' => '2030-05-01',
        'end_date' => '2030-08-31',
    ]);
    $selectedReport = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'training_period_id' => $selectedPeriod->id,
        'uploaded_by' => $this->admin->id,
    ]);
    $otherReport = PlayerReport::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'training_period_id' => $otherPeriod->id,
        'uploaded_by' => $this->admin->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $selectedPeriod->id],
        ])
        ->assertCanSeeTableRecords([$selectedReport])
        ->assertCanNotSeeTableRecords([$otherReport]);
});

test('data rapor period filter is hidden in the standard filter dropdown', function (): void {
    $component = Livewire::actingAs($this->admin)
        ->test(ManagePlayerReports::class)
        ->assertTableFilterExists('training_period_id');

    expect($component->instance()->getTable()->getFiltersLayout())
        ->toBe(FiltersLayout::Dropdown);
});

test('data rapor period filter only offers periods from the current tenant', function (): void {
    $currentTenantPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Tenant Saat Ini',
    ]);
    $otherTenant = Tenant::factory()->create();
    $otherTenantPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $otherTenant->id,
        'name' => 'Periode Tenant Lain',
    ]);

    expect(PlayerReportResource::getNavigationLabel())->toBe('Data Rapor')
        ->and(PlayerReportResource::getNavigationGroup())->toBe('Rapor & Prestasi')
        ->and(PlayerReportResource::periodFilter()->getOptions())
        ->toMatchArray([$currentTenantPeriod->id => 'Periode Tenant Saat Ini'])
        ->not->toHaveKey($otherTenantPeriod->id);
});

test('data rapor page uses the new spelling consistently', function (): void {
    $this->get('/app/player-reports')
        ->assertOk()
        ->assertSee('Data Rapor')
        ->assertSee('Upload Rapor')
        ->assertDontSee('Raport');
});
