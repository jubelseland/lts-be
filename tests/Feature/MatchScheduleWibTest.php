<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function wibLeagueCategory(): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);

    return CompetitionCategory::factory()->for($competition->fresh())->create();
}

function wibApprovedEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->create(['competition_category_id' => $category->getKey(), 'display_name' => $name]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->fresh();
}

function wibMatchManager(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', ['matches.manage', 'competitions.manage', 'matches.view'])->pluck('lts_permissions.id')->all());
    $user->roles()->attach($role->getKey());

    return $user;
}

function wibDraftMatch(?LtsUser $actor = null): CompetitionMatch
{
    $actor ??= wibMatchManager();
    $category = wibLeagueCategory();

    return app(CompetitionMatchService::class)->createDraft(
        $category,
        1,
        null,
        null,
        ['source_type' => 'direct', 'entry_id' => wibApprovedEntry($category, 'Tuan Rumah')->getKey()],
        ['source_type' => 'direct', 'entry_id' => wibApprovedEntry($category, 'Tamu')->getKey()],
        $actor,
    );
}

function storedKickoff(CompetitionMatch $match): string
{
    return CarbonImmutable::parse(DB::table('matches')->where('id', $match->getKey())->value('kickoff_at'), 'UTC')->utc()->format('Y-m-d H:i');
}

describe('helpers', function (): void {
    it('turns a wall-clock time typed in WIB into the UTC moment to store', function (): void {
        expect(TenantTimezone::fromLocal('2026-12-20 15:30')->utc()->format('Y-m-d H:i'))->toBe('2026-12-20 08:30')
            ->and(TenantTimezone::fromLocal('2026-12-20 03:00')->utc()->format('Y-m-d H:i'))->toBe('2026-12-19 20:00');
    });

    it('shows a stored UTC moment as WIB and keeps null as null', function (): void {
        $moment = CarbonImmutable::parse('2026-12-20 08:30', 'UTC');

        expect(TenantTimezone::local($moment)->format('Y-m-d H:i'))->toBe('2026-12-20 15:30')
            ->and(TenantTimezone::local(null))->toBeNull();
    });
});

describe('scheduling', function (): void {
    it('stores a Carbon time given in WIB as the matching UTC moment', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);

        app(CompetitionMatchService::class)->schedule($match, CarbonImmutable::parse('2026-12-20 15:30', 'Asia/Jakarta'), null, null, $actor);

        expect(storedKickoff($match))->toBe('2026-12-20 08:30');
    });

    it('stores the time chosen in the operations form as WIB', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        test()->actingAs($actor, 'lts');
        Filament::setCurrentPanel(Filament::getPanel('lts'));

        Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
            ->callAction('scheduleMatch', ['kickoff_at' => '2026-12-20 15:30:00'])
            ->assertHasNoActionErrors();

        expect(storedKickoff($match))->toBe('2026-12-20 08:30')
            ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
    });

    it('shows the kickoff to the editor in WIB', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        app(CompetitionMatchService::class)->schedule($match, CarbonImmutable::parse('2026-12-20 08:30', 'UTC'), null, null, $actor);
        test()->actingAs($actor, 'lts');
        Filament::setCurrentPanel(Filament::getPanel('lts'));

        Livewire::test(ViewCompetitionMatchOperations::class, ['record' => $match->getKey()])
            ->assertSee('Jadwal (WIB)')
            ->assertSee('20 Des 2026 15:30');
    });
});

describe('league page', function (): void {
    it('reads the date and hour typed there as WIB', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        test()->actingAs($actor, 'lts');
        Filament::setCurrentPanel(Filament::getPanel('lts'));

        Livewire::test(CompetitionLeague::class)
            ->set('categoryId', $match->competition_category_id)
            ->callAction('matchInput', ['kickoff_date' => '2026-12-20', 'kickoff_time' => '03:15'], ['matchId' => $match->getKey()])
            ->assertHasNoActionErrors();

        expect(storedKickoff($match))->toBe('2026-12-19 20:15')
            ->and($match->fresh()->status)->toBe(CompetitionMatchStatus::Scheduled);
    });

    it('offers the stored kickoff back as WIB date and hour', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        DB::table('matches')->where('id', $match->getKey())->update(['kickoff_at' => '2026-12-19 20:15:00']);
        test()->actingAs($actor, 'lts');
        Filament::setCurrentPanel(Filament::getPanel('lts'));

        Livewire::test(CompetitionLeague::class)
            ->set('categoryId', $match->competition_category_id)
            ->mountAction('matchInput', ['matchId' => $match->getKey()])
            ->assertActionDataSet(['kickoff_date' => '2026-12-20', 'kickoff_time' => '03:15']);
    });
});

describe('public pages', function (): void {
    it('shows the kickoff on the public match page in WIB', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        app(CompetitionMatchService::class)->schedule($match, CarbonImmutable::parse('2026-12-20 08:30', 'UTC'), null, null, $actor);

        test()->get('/matches/' . $match->getKey())->assertOk()->assertSee('20 Des 2026, 15:30 WIB');
    });

    it('filters public matches by the WIB day, not the UTC day', function (): void {
        $actor = wibMatchManager();
        $early = wibDraftMatch($actor);
        app(CompetitionMatchService::class)->schedule($early, CarbonImmutable::parse('2026-12-19 20:00', 'UTC'), null, null, $actor);

        $other = wibDraftMatch($actor);
        $service = app(CompetitionMatchService::class);
        $service->schedule($other, CarbonImmutable::parse('2026-12-20 18:00', 'UTC'), null, null, $actor);

        $response = test()->get('/matches?date_from=2026-12-20&date_to=2026-12-20');

        $response->assertOk()
            ->assertSee('20 Des 2026, 03:00 WIB')
            ->assertDontSee('21 Des 2026, 01:00 WIB');
    });

    it('explains a reversed date range and keeps what was typed', function (): void {
        $actor = wibMatchManager();
        $match = wibDraftMatch($actor);
        app(CompetitionMatchService::class)->schedule($match, CarbonImmutable::parse('2026-12-20 08:30', 'UTC'), null, null, $actor);

        test()->get('/matches?status=scheduled&date_from=2026-12-20&date_to=2026-12-01')
            ->assertOk()
            ->assertSee('Tanggal selesai tidak boleh sebelum tanggal mulai.')
            ->assertSee('value="2026-12-01"', false)
            ->assertSee('value="2026-12-20"', false)
            ->assertSee('20 Des 2026, 15:30 WIB');

        test()->get('/matches?date_from=2026-12-01&date_to=2026-12-20')->assertOk()->assertDontSee('matches-filter-error');
        test()->get('/matches?status=ngawur&date_to[]=1')->assertOk();
    });
});

describe('data migration', function (): void {
    it('moves existing WIB-as-UTC kickoff values back by seven hours and restores them on rollback', function (): void {
        $match = wibDraftMatch();
        DB::table('matches')->where('id', $match->getKey())->update(['kickoff_at' => '2026-12-20 15:30:00']);
        $migration = require database_path('migrations/2026_12_15_085722_shift_match_kickoff_times_to_utc.php');

        $migration->up();
        expect(storedKickoff($match))->toBe('2026-12-20 08:30');

        $migration->down();
        expect(storedKickoff($match))->toBe('2026-12-20 15:30');
    });

    it('leaves matches without a kickoff untouched', function (): void {
        $match = wibDraftMatch();
        $migration = require database_path('migrations/2026_12_15_085722_shift_match_kickoff_times_to_utc.php');

        $migration->up();

        expect(DB::table('matches')->where('id', $match->getKey())->value('kickoff_at'))->toBeNull();
    });
});
