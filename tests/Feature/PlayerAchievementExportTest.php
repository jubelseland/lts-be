<?php

use App\Exports\PlayerAchievementExport;
use App\Filament\App\Resources\PlayerAchievements\Pages\ManagePlayerAchievements;
use App\Models\AchievementType;
use App\Models\AgeClass;
use App\Models\PlayerAchievement;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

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

test('data prestasi provides an export action', function (): void {
    Livewire::actingAs($this->admin)
        ->test(ManagePlayerAchievements::class);

    $this->get('/app/player-achievements')
        ->assertOk()
        ->assertSee('Export Excel');
});

test('data prestasi provides filters that are forwarded to the export', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $achievementType = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManagePlayerAchievements::class)
        ->assertTableFilterExists('type')
        ->assertTableFilterExists('squad_id')
        ->assertTableFilterExists('achievement_type_id')
        ->assertTableFilterExists('date_range')
        ->set('tableFilters', [
            'type' => ['value' => PlayerAchievement::TYPE_TEAM],
            'squad_id' => ['value' => $squad->id],
            'achievement_type_id' => ['value' => $achievementType->id],
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ]);

    $table = $component->instance()->getTable();

    expect($table->getColumn('type')->isToggledHiddenByDefault())->toBeFalse()
        ->and($table->getColumn('squad.name')->isToggledHiddenByDefault())->toBeFalse()
        ->and($table->getFiltersLayout())->toBe(FiltersLayout::Dropdown)
        ->and($table->getFiltersFormColumns())->toBe(['default' => 1, 'sm' => 2])
        ->and($table->getFiltersFormWidth())->toBe(Width::Large)
        ->and($table->getFilter('date_range')->getColumnSpan())->toBe(['default' => 'full']);

    $getExportFilters = new ReflectionMethod(ManagePlayerAchievements::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);

    expect($getExportFilters->invoke($component->instance()))->toBe([
        'type' => ['value' => PlayerAchievement::TYPE_TEAM],
        'squad_id' => ['value' => $squad->id],
        'achievement_type_id' => ['value' => $achievementType->id],
        'date_range' => [
            'date_from' => '2026-09-01',
            'date_until' => '2026-09-30',
        ],
    ]);
});

test('data prestasi export applies the selected filters', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'U-12',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Garuda',
    ]);
    $achievementType = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => PlayerAchievement::TYPE_TEAM,
        'student_id' => null,
        'squad_id' => $squad->id,
        'achievement_type_id' => $achievementType->id,
        'achievement_date' => '2026-09-10',
        'title' => 'Prestasi Dalam Filter',
    ]);
    PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'achievement_date' => '2026-10-10',
        'title' => 'Prestasi Di Luar Filter',
    ]);

    Excel::fake();

    $this->get(route('player-achievements.export', [
        'filters' => [
            'type' => ['value' => PlayerAchievement::TYPE_TEAM],
            'squad_id' => ['value' => $squad->id],
            'achievement_type_id' => ['value' => $achievementType->id],
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('data-prestasi.xlsx', function (PlayerAchievementExport $export) use ($included): bool {
        $rows = $export->collection();

        return $rows->count() === 1
            && $rows->first()[1] === 'Garuda — U-12'
            && $rows->first()[2] === 'Dikirim ke siswa yang tergabung di tim'
            && $rows->first()[4] === $included->title;
    });
});

test('data prestasi export downloads the current tenant achievements', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $achievementType = AchievementType::factory()->create(['tenant_id' => $this->tenant->id]);
    $achievement = PlayerAchievement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'achievement_type_id' => $achievementType->id,
        'title' => 'Juara Nasional',
    ]);

    Excel::fake();

    $this->get(route('player-achievements.export'))->assertOk();

    Excel::assertDownloaded('data-prestasi.xlsx', function (PlayerAchievementExport $export) use ($achievement): bool {
        $rows = $export->collection();

        return $rows instanceof Collection
            && $rows->count() === 1
            && $rows->first()[4] === $achievement->title;
    });
});
