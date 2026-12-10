<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionLifecycleService;
use App\Services\TenantCompetitionRegistrationService;
use Database\Seeders\CompetitionDemoSeeder;
use Database\Seeders\CompetitionTemplateSeeder;
use Database\Seeders\LtsAuthorizationSeeder;
use Database\Seeders\LtsDevelopmentAccountSeeder;
use Database\Seeders\PermissionSeeder;

test('competition demo seeder populates 20 eligible ssbs with 12 players per age group ready to join new competitions', function (): void {
    $previousEnv = app()->environment();

    try {
        app()->detectEnvironment(static fn (): string => 'local');

        $this->seed([
            PermissionSeeder::class,
            CompetitionTemplateSeeder::class,
            LtsAuthorizationSeeder::class,
            LtsDevelopmentAccountSeeder::class,
            CompetitionDemoSeeder::class,
        ]);
    } finally {
        app()->detectEnvironment(static fn () => $previousEnv);
    }

    expect(Tenant::query()->count())->toBe(20)
        ->and(Student::query()->where('registration_status', 'accepted')->where('player_status', 'active')->count())->toBe(480);

    foreach (['liga-topskor-development-cup-2027', 'liga-topskor-nusantara-cup-2027'] as $cupSlug) {
        $cupCompetition = Competition::query()->where('slug', $cupSlug)->firstOrFail();
        expect($cupCompetition->categories()->count())->toBe(2);

        foreach ($cupCompetition->categories as $category) {
            expect($category->entries()->where('status', CompetitionEntryStatus::Approved)->count())->toBe(16)
                ->and($category->team_limit)->toBe(16);
        }
    }

    foreach (['liga-topskor-development-league-2027', 'liga-topskor-nusantara-league-2027'] as $leagueSlug) {
        $leagueCompetition = Competition::query()->where('slug', $leagueSlug)->firstOrFail();
        $leagueCategory = $leagueCompetition->categories()->firstOrFail();
        expect($leagueCategory->entries()->where('status', CompetitionEntryStatus::Approved)->count())->toBe(20);
    }

    $newLeague = Competition::factory()->create([
        'type' => CompetitionType::League,
    ]);
    $templateId = CompetitionTemplate::query()
        ->where('format', CompetitionTemplateFormat::LeagueSingleRound->value)
        ->valueOrFail('id');
    $u14 = CompetitionAgeGroup::query()->where('age', 14)->firstOrFail();
    $newCategory = CompetitionCategory::factory()->for($newLeague)->create([
        'competition_age_group_id' => $u14->getKey(),
        'competition_template_id' => $templateId,
        'max_roster_size' => 16,
        'team_limit' => null,
    ]);
    $newLeague = app(CompetitionLifecycleService::class)->transition($newLeague, CompetitionStatus::Registration);

    $registration = app(TenantCompetitionRegistrationService::class);
    $registeredCount = 0;

    foreach (Tenant::query()->orderBy('slug')->get() as $tenant) {
        $u14Team = TournamentTeam::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereHas('squad.ageClass', fn ($query) => $query->where('age', 14))
            ->firstOrFail();

        $entry = $registration->register($tenant, [
            'competition_id' => $newLeague->getKey(),
            'competition_category_id' => $newCategory->getKey(),
            'tournament_team_id' => $u14Team->getKey(),
        ]);

        expect($entry->status)->toBe(CompetitionEntryStatus::Submitted)
            ->and($entry->rosters()->count())->toBe(12);
        $registeredCount++;
    }

    expect($registeredCount)->toBe(20);
});
