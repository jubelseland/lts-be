<?php

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\Pages\ListCompetitions;
use App\Models\Competition;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

function statusStepperPage(): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'status' => CompetitionStatus::Draft]);

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return [$competition, Livewire::test(EditCompetition::class, ['record' => $competition->getKey()])];
}

test('status stepper moves forward immediately and notifies', function (): void {
    [$competition, $page] = statusStepperPage();

    $page->mountAction('transition')
        ->callAction('advanceStatus')
        ->assertNotified();

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Registration);
});

test('status stepper can cancel a competition', function (): void {
    [$competition, $page] = statusStepperPage();

    $page->mountAction('transition')->callAction('cancelStatus')->assertNotified();

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Cancelled);
});

function competitionsTablePage(CompetitionStatus $status = CompetitionStatus::Draft): array
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return [$competition->refresh(), Livewire::test(ListCompetitions::class)];
}

test('competition table can advance status from a row action', function (): void {
    [$competition, $table] = competitionsTablePage();

    $table->callAction(TestAction::make('advanceStatus')->table($competition))->assertNotified();

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Registration);
});

test('competition table can cancel a competition from a row action', function (): void {
    [$competition, $table] = competitionsTablePage();

    $table->callAction(TestAction::make('cancelStatus')->table($competition))->assertNotified();

    expect($competition->fresh()->status)->toBe(CompetitionStatus::Cancelled);
});

test('competition table hides status actions for finished competitions', function (): void {
    [$competition, $table] = competitionsTablePage(CompetitionStatus::Completed);

    $table->assertActionHidden(TestAction::make('advanceStatus')->table($competition))
        ->assertActionHidden(TestAction::make('cancelStatus')->table($competition));
});

test('competition table swaps the featured competition from a row action', function (): void {
    [$competition, $table] = competitionsTablePage();
    $previous = Competition::factory()->create(['is_featured' => true]);

    $table->callAction(TestAction::make('toggleFeatured')->table($competition))->assertNotified();

    expect($competition->fresh()->is_featured)->toBeTrue()
        ->and($previous->fresh()->is_featured)->toBeFalse();

    $table->callAction(TestAction::make('toggleFeatured')->table($competition));

    expect($competition->fresh()->is_featured)->toBeFalse();
});
