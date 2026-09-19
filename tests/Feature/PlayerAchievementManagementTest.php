<?php

use App\Filament\App\Resources\PlayerAchievements\Pages\ManagePlayerAchievements;
use App\Models\PlayerAchievement;
use App\Models\Role;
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
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('prestasi dapat diedit dari tabel', function (): void {
    $achievement = PlayerAchievement::factory()->create(['tenant_id' => $this->tenant->id]);
    $achievement->student()->update(['tenant_id' => $this->tenant->id]);
    $achievement->achievementType()->update(['tenant_id' => $this->tenant->id]);
    $achievement->refresh();

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerAchievements::class)
        ->assertTableActionVisible('edit', $achievement)
        ->callAction(TestAction::make('edit')->table($achievement), [
            'type' => $achievement->type,
            'student_id' => $achievement->student_id,
            'achievement_type_id' => $achievement->achievement_type_id,
            'title' => 'Prestasi Diperbarui',
            'achievement_date' => $achievement->achievement_date->toDateString(),
        ])
        ->assertHasNoTableActionErrors();

    expect($achievement->fresh()->title)->toBe('Prestasi Diperbarui');
});

test('prestasi dapat dihapus dari tabel', function (): void {
    $achievement = PlayerAchievement::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::actingAs($this->admin)
        ->test(ManagePlayerAchievements::class)
        ->assertTableActionVisible('delete', $achievement)
        ->callAction(TestAction::make('delete')->table($achievement))
        ->assertNotified();

    expect(PlayerAchievement::query()->find($achievement->getKey()))->toBeNull();
});
