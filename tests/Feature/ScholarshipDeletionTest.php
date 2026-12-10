<?php

use App\Filament\App\Resources\Scholarships\Pages\ManageScholarships;
use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Models\BillType;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\ScholarshipBillType;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('scholarship delete action is disabled when related records exist', function (): void {
    $freeScholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $usedScholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    ScholarshipBillType::query()->create([
        'tenant_id' => $this->tenant->id,
        'scholarship_id' => $usedScholarship->id,
        'bill_type_id' => $billType->id,
        'created_at' => now(),
    ]);
    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'scholarship_id' => $usedScholarship->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageScholarships::class)
        ->assertTableActionEnabled('delete', $freeScholarship)
        ->assertTableActionDisabled('delete', $usedScholarship);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $usedScholarship->id);

    expect($usedScholarship->hasRelatedRecords())->toBeTrue()
        ->and(array_key_exists('bill_types_count', $record->getAttributes()))->toBeTrue()
        ->and(array_key_exists('student_scholarships_count', $record->getAttributes()))->toBeTrue()
        ->and(ScholarshipResource::canDelete($usedScholarship))->toBeFalse()
        ->and(fn (): ?bool => $usedScholarship->delete())->toThrow(LogicException::class, 'Beasiswa tidak dapat dihapus');
});

test('scholarship without related records can be deleted', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->admin)
        ->test(ManageScholarships::class)
        ->callAction(TestAction::make('delete')->table($scholarship))
        ->assertNotified();

    expect(Scholarship::query()->find($scholarship->getKey()))->toBeNull();
});

test('scholarships support bulk deletion and skip scholarships with related records', function (): void {
    $freeScholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $usedScholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    ScholarshipBillType::query()->create([
        'tenant_id' => $this->tenant->id,
        'scholarship_id' => $usedScholarship->id,
        'bill_type_id' => $billType->id,
        'created_at' => now(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageScholarships::class)
        ->assertTableBulkActionExists('deleteScholarships')
        ->callTableBulkAction('deleteScholarships', collect([$usedScholarship, $freeScholarship]))
        ->assertNotified('Menghapus 1 dari 2 beasiswa');

    expect(Scholarship::query()->whereKey($usedScholarship->id)->exists())->toBeTrue()
        ->and(Scholarship::query()->whereKey($freeScholarship->id)->exists())->toBeFalse();
});
