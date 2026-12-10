<?php

use App\Actions\Promotion\PreviewPromotion;
use App\Filament\App\Resources\PromotionRuns\PromotionRunResource;
use App\Models\AgeClass;
use App\Models\Role;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
});

test('promotion preview includes team and age class labels', function (): void {
    $fromAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12]);
    $toAge = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13]);
    $fromSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Garuda', 'age_class_id' => $fromAge->id]);
    $toSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Elang', 'age_class_id' => $toAge->id]);
    $student = Student::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $fromSquad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    SquadProgressionRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'from_squad_id' => $fromSquad->id,
        'to_squad_id' => $toSquad->id,
        'is_active' => true,
    ]);

    $row = collect(app(PreviewPromotion::class)($this->admin, []))->firstWhere('student_id', $student->id);

    expect($row)
        ->toMatchArray([
            'from_squad_name' => 'Garuda',
            'from_age_class' => 'U-12',
            'to_squad_name' => 'Elang',
            'to_age_class' => 'U-13',
            'status' => 'ready',
        ])
        ->and(PromotionRunResource::squadOptions())
        ->toMatchArray([
            $fromSquad->id => 'Garuda (U-12)',
            $toSquad->id => 'Elang (U-13)',
        ]);
});
test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
