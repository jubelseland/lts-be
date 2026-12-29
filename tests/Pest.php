<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\DeploymentMode;
use App\Enums\OneTimeCodePurpose;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionGroupEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\CompetitionStanding;
use App\Models\CompetitionTemplate;
use App\Models\FinanceBillReceipt;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PlatformQris;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\Tournament;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Notifications\OneTimeCodeNotification;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchEventService;
use App\Services\MatchLineupService;
use App\Services\MatchResultService;
use App\Services\StandingsService;
use App\Services\TenantApplicationEmailVerification;
use App\Services\TenantCompetitionRegistrationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

// An installation migrates into SaaS mode. Tests start with no mode chosen and pick the one they cover.
uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function (): void {
        PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => null, 'version' => 0]);
        Storage::fake(FinanceBillReceipt::DISK);
    })
    ->in('Feature');
uses(TestCase::class)->in('Integration');
uses(TestCase::class)->in('Unit');

/**
 * The billing cycles of a plan, written as [months => price].
 *
 * @param  array<int, int>  $prices
 * @return list<array{months: int, price: int}>
 */
function cycles(array $prices): array
{
    return array_map(fn (int $months, int $price): array => ['months' => $months, 'price' => $price], array_keys($prices), $prices);
}

function enableSubscriptionBilling(): void
{
    PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => DeploymentMode::SaaSMultiTenant->value,
    ]);
}

function tenantApplicationSuperAdmin(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $user;
}

/** A complete public SSB application, including proof that the contact email was verified. */
function validTenantApplicationPayload(array $overrides = []): array
{
    $payload = array_merge([
        'academy_name' => 'SSB Garuda Muda',
        'slug' => 'garuda-muda',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@garudamuda.example',
        'phone' => '+6281234567890',
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
        'address' => 'Jl. Lapangan Bola No. 1',
        'website' => 'https://garudamuda.example',
        'message' => 'Kami ingin bergabung dengan Liga Top Skor.',
        'privacy_consent' => '1',
    ], $overrides);

    if (! array_key_exists('email_verification_token', $overrides)) {
        $payload['email_verification_token'] = app(TenantApplicationEmailVerification::class)->proofFor((string) $payload['email']);
    }

    return $payload;
}

function makeTenantApplication(array $overrides = []): TenantApplication
{
    $data = validTenantApplicationPayload([
        'province' => 'Jawa Barat',
        'city' => 'Kota Bandung',
        'status' => TenantApplication::STATUS_PENDING,
        ...$overrides,
    ]);
    unset($data['privacy_consent'], $data['email_verification_token']);
    $data['privacy_consent_at'] = now();

    return TenantApplication::query()->create($data);
}

function seedTenantApplicationRegionData(): void
{
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
}

function subscriptionAdmin(string $tenantId, string $roleCode = 'admin'): User
{
    $role = Role::query()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => $roleCode],
        ['name' => ucfirst($roleCode), 'is_system' => true],
    );
    $user = User::factory()->create(['tenant_id' => $tenantId]);
    $user->roles()->sync([$role->getKey()]);

    return $user;
}

function subscriptionQris(): PlatformQris
{
    return PlatformQris::query()->create(['name' => 'QRIS Langganan', 'photo_qris' => 'platform-qris/langganan.webp', 'usages' => ['subscription']]);
}

function competitionTeamFor(CompetitionCategory $category, ?string $name = null, ?Tenant $tenant = null): TournamentTeam
{
    $age = (int) CompetitionAgeGroup::query()->whereKey($category->competition_age_group_id)->value('age');
    $tenant ??= Tenant::factory()->create();
    $ageClass = AgeClass::query()->firstOrCreate(
        ['tenant_id' => $tenant->getKey(), 'age' => $age],
        ['code' => 'U' . $age, 'name' => 'U' . $age, 'is_active' => true],
    );
    $squad = Squad::factory()->for($tenant)->create(['age_class_id' => $ageClass->getKey()]);

    return TournamentTeam::factory()->for($tenant)->create([
        'squad_id' => $squad->getKey(),
        'name' => $name ?? 'Tim ' . fake()->unique()->lexify('????'),
    ]);
}

function competitionEntryDraft(Competition $competition, CompetitionCategory $category, ?string $name = null, ?TournamentTeam $team = null): CompetitionEntry
{
    return app(CompetitionEntryLifecycleService::class)->createTeamDraft(
        $competition,
        $category,
        $team ?? competitionTeamFor($category, $name),
    );
}

/**
 * SQLite rebuilds the table when a migration changes a column and silently drops the WHERE clause of
 * the partial unique index, so restore it to match PostgreSQL where terminal entries may be retried.
 */
function restoreActiveEntryUniqueIndex(): void
{
    if (DB::connection()->getDriverName() !== 'sqlite') {
        return;
    }

    DB::statement('DROP INDEX IF EXISTS competition_entries_one_active_team');
    DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_team ON competition_entries (tournament_team_id, competition_category_id) WHERE tournament_team_id IS NOT NULL AND status NOT IN ('rejected', 'withdrawn')");
}

/**
 * Create an active student that satisfies every roster eligibility rule for the entry's team.
 *
 * @param  array<string, mixed>  $attributes
 */
function competitionEligibleStudent(CompetitionEntry $entry, array $attributes = []): Student
{
    $team = $entry->tournamentTeam;
    $student = Student::factory()->active()->create(array_merge(['tenant_id' => $entry->tenant_id], $attributes));

    TournamentRoster::factory()->create([
        'tenant_id' => $entry->tenant_id,
        'tournament_team_id' => $team->getKey(),
        'student_id' => $student->getKey(),
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $entry->tenant_id,
        'student_id' => $student->getKey(),
        'squad_id' => $team->squad_id,
        'starts_at' => '2020-01-01',
    ]);

    return $student;
}

function setCompetitionStatus(Competition $competition, CompetitionStatus $status): Competition
{
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $status->value]);

    return $competition->refresh();
}

/**
 * Builds a running CUP with a group stage. Team N of a group beats every team after it 1-0, unless a pair is overridden.
 *
 * @param  list<int>  $groupSizes  teams per group; the groups are named "Grup A", "Grup B" and so on
 * @param  array<string, array{int, int}>  $scores  keyed "A:1-3" (group letter, home team number, away team number) => [home goals, away goals]
 * @return array{CompetitionCategory, array<string, CompetitionEntry>} the category and its entries keyed "A1", "B3" and so on
 */
function groupCupBuild(array $groupSizes, int $qualifiers, array $scores = [], bool $played = true, CompetitionTemplateFormat $groupFormat = CompetitionTemplateFormat::LeagueSingleRound): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
        'team_limit' => max(4, array_sum($groupSizes)),
        'uses_group_stage' => true,
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => CompetitionTemplate::factory()->create(['format' => $groupFormat, 'is_active' => true])->getKey(),
        'standings_tie_breakers' => ['goal_difference', 'goals_for'],
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    $entries = [];
    $groupMatches = [];
    foreach ($groupSizes as $groupIndex => $size) {
        $letter = chr(65 + $groupIndex);
        $group = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Grup ' . $letter, 'sort_order' => $groupIndex]);

        for ($number = 1; $number <= $size; $number++) {
            $name = $letter . $number;
            $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
            $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
            $entry = CompetitionEntry::factory()->create([
                'competition_category_id' => $category->getKey(),
                'tenant_id' => $tenant->getKey(),
                'tournament_team_id' => $team->getKey(),
                'display_name' => $name,
            ]);
            CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
            $entries[$name] = $entry->refresh();

            $assignment = (new CompetitionGroupEntry)->forceFill([
                'competition_group_id' => $group->getKey(),
                'competition_entry_id' => $entry->getKey(),
                'sort_order' => $number,
            ]);
            $assignment->authorizeAssignmentMutation();
            $assignment->save();
        }

        for ($home = 1; $home <= $size; $home++) {
            for ($away = $home + 1; $away <= $size; $away++) {
                $groupMatches[] = [$group, $entries[$letter . $home], $entries[$letter . $away], $scores["{$letter}:{$home}-{$away}"] ?? [1, 0]];
            }
        }
    }

    foreach ($groupMatches as $index => [$group, $home, $away, [$homeScore, $awayScore]]) {
        $match = CompetitionMatch::factory()->forCategory($category)->inGroup($group)->withDirectEntries($home, $away)->create();

        if (! $played && $index === count($groupMatches) - 1) {
            continue;
        }

        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(),
            'competition_match_id' => $match->getKey(),
            'status' => 'confirmed',
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'decision_method' => 'regular_time',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);
    app(StandingsService::class)->rebuildCategory($category);

    return [$category->refresh(), $entries];
}

function e2eOperator(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $operator = LtsUser::factory()->create(['is_active' => true]);
    $operator->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $operator;
}

/** @return array{Tenant, TournamentTeam} */
function e2eSsbWithTeam(string $name, int $age, int $players = 3): array
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $admin = User::factory()->create(['tenant_id' => $tenant->getKey(), 'is_active' => true]);
    $admin->roles()->attach(Role::query()->updateOrCreate(
        ['tenant_id' => $tenant->getKey(), 'code' => 'admin'],
        ['name' => 'Administrator', 'is_system' => true],
    )->getKey());
    $ageClass = AgeClass::factory()->for($tenant)->create(['age' => $age, 'code' => 'U' . $age, 'name' => 'U' . $age, 'is_active' => true]);
    $squad = Squad::factory()->for($tenant)->create(['age_class_id' => $ageClass->getKey(), 'is_active' => true]);
    $tournament = Tournament::factory()->for($tenant)->create(['age_class_id' => $ageClass->getKey()]);
    $team = TournamentTeam::factory()->for($tenant)->create([
        'tournament_id' => $tournament->getKey(),
        'squad_id' => $squad->getKey(),
        'name' => $name . ' U' . $age,
    ]);

    foreach (range(1, $players) as $jersey) {
        $student = Student::factory()->active()->create([
            'tenant_id' => $tenant->getKey(),
            'registration_status' => 'accepted',
            'player_status' => 'active',
        ]);
        StudentSquadMembership::query()->create([
            'tenant_id' => $tenant->getKey(),
            'student_id' => $student->getKey(),
            'squad_id' => $squad->getKey(),
            'status' => StudentSquadMembership::STATUS_ACTIVE,
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => null,
            'source' => StudentSquadMembership::SOURCE_MANUAL,
        ]);
        TournamentRoster::query()->create([
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'student_id' => $student->getKey(),
            'jersey_number' => (string) $jersey,
            'position' => 'forward',
            'assigned_by' => $admin->getKey(),
            'assigned_at' => now(),
        ]);
    }

    return [$tenant, $team];
}

/** @return array{string, string, string} roster ids ordered by jersey number */
function e2eRosterIds(CompetitionEntry $entry): array
{
    return CompetitionRoster::query()->where('competition_entry_id', $entry->getKey())
        ->orderBy('jersey_number')->pluck('id')->map(fn ($id): string => (string) $id)->all();
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function e2eEvent(string $type, CompetitionEntry $team, string $rosterId, int $minute, array $extra = []): array
{
    return array_merge([
        'type' => $type,
        'competition_entry_id' => $team->getKey(),
        'primary_competition_roster_id' => $rosterId,
        'secondary_competition_roster_id' => null,
        'minute' => $minute,
        'stoppage_minute' => null,
        'notes' => null,
    ], $extra);
}

/**
 * Menjadwalkan, memulai, mencatat kejadian, mengakhiri, lalu mengesahkan hasil satu pertandingan.
 *
 * @param  list<array<string, mixed>>  $events
 * @param  array<string, mixed>  $result
 */
function e2ePlayMatch(CompetitionMatch $match, LtsUser $operator, array $events, array $result): CompetitionMatch
{
    $matches = app(CompetitionMatchService::class);
    $match = $matches->schedule($match->refresh(), now()->addHour(), null, null, $operator);
    app(MatchLineupService::class)->autoFill($match, $operator, 2);
    $match = $matches->start($match, $operator);

    foreach ($events as $event) {
        app(MatchEventService::class)->create($match, $event, $operator);
    }

    $match = $matches->end($match, $operator);
    $results = app(MatchResultService::class);
    $draft = $results->saveDraft($match, array_merge(['decision_method' => 'regular_time'], $result), $operator);
    $results->confirm($draft, $operator);

    return $match->refresh();
}

/**
 * Pendaftaran dan persetujuan SSB pada liga tanpa grup, lalu jadwal dibuat bila diminta dan kompetisi berjalan.
 *
 * @param  list<string>  $names
 * @return array{Competition, CompetitionCategory, LtsUser, array<string, CompetitionEntry>}
 */
function e2eLeague(array $names = ['Garuda', 'Elang', 'Rajawali', 'Kasuari'], CompetitionTemplateFormat $format = CompetitionTemplateFormat::LeagueSingleRound, bool $generate = true, ?int $qualifiers = null): array
{
    $operator = e2eOperator();
    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'status' => CompetitionStatus::Draft]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => CompetitionTemplate::factory()->create(['format' => $format, 'is_active' => true])->getKey(),
        'team_limit' => 8,
        'registration_fee' => null,
        'knockout_qualifier_count' => $qualifiers,
        'phase_template_id' => $qualifiers === null ? null : CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true])->getKey(),
    ]);
    $lifecycle = app(CompetitionLifecycleService::class);
    $lifecycle->transition($competition->refresh(), CompetitionStatus::Registration);

    $entries = [];
    foreach ($names as $name) {
        [$tenant, $team] = e2eSsbWithTeam($name, 12);
        $entry = app(TenantCompetitionRegistrationService::class)->register($tenant, [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $team->getKey(),
        ]);
        app(CompetitionEntryLifecycleService::class)->startReview($entry);
        $entries[$name] = app(CompetitionEntryLifecycleService::class)->approve($entry->refresh(), $operator);
    }

    if ($generate) {
        app(CompetitionLeagueScheduleService::class)->generate($category->refresh(), $operator);
    }
    $competition = $lifecycle->transition($competition->refresh(), CompetitionStatus::Active);

    return [$competition, $category->refresh(), $operator, $entries];
}

/** @return Collection<int, CompetitionMatch> */
function e2eLeagueMatches(CompetitionCategory $category): Collection
{
    return CompetitionMatch::query()->where('competition_category_id', $category->getKey())
        ->with(['homeEntry', 'awayEntry'])->orderBy('match_number')->get();
}

function e2eShortName(CompetitionEntry $entry): string
{
    return Str::before((string) $entry->display_name, ' ');
}

/**
 * Memainkan satu pertandingan liga; skor diberikan menurut nama tim, lengkap dengan gol di kronologi.
 *
 * @param  array<string, int>  $goals  skor menurut nama pendek tim, misalnya ['Garuda' => 2, 'Elang' => 0]
 * @param  list<string>  $cardsFor  nama pendek tim yang menerima satu kartu kuning dan satu kartu merah
 */
function e2ePlayLeagueMatch(CompetitionMatch $match, LtsUser $operator, array $goals, array $cardsFor = []): CompetitionMatch
{
    $events = [];
    foreach ([$match->homeEntry, $match->awayEntry] as $side) {
        $rosters = e2eRosterIds($side);
        for ($number = 1; $number <= $goals[e2eShortName($side)]; $number++) {
            $events[] = e2eEvent('goal', $side, $rosters[$number % 2], $number * 10);
        }
        if (in_array(e2eShortName($side), $cardsFor, true)) {
            $events[] = e2eEvent('yellow_card', $side, $rosters[1], 80);
            $events[] = e2eEvent('red_card', $side, $rosters[2], 85);
        }
    }

    return e2ePlayMatch($match, $operator, $events, [
        'home_score' => $goals[e2eShortName($match->homeEntry)],
        'away_score' => $goals[e2eShortName($match->awayEntry)],
    ]);
}

/** @return array<string, CompetitionStanding> */
function e2eStandingsByTeam(CompetitionCategory $category): array
{
    return CompetitionStanding::query()->where('competition_category_id', $category->getKey())
        ->whereNull('competition_group_id')->with('entry')->orderBy('rank')->get()
        ->keyBy(fn (CompetitionStanding $row): string => e2eShortName($row->entry))->all();
}

/**
 * Tim yang urutannya lebih awal selalu menang; tim teratas menang dengan dua gol lebih banyak atas tim terakhir.
 *
 * @param  list<string>  $strength
 */
function e2ePlayByStrength(CompetitionMatch $match, LtsUser $operator, array $strength, int $winnerGoals = 1): CompetitionMatch
{
    $home = e2eShortName($match->homeEntry);
    $away = e2eShortName($match->awayEntry);
    $homeWins = array_search($home, $strength, true) < array_search($away, $strength, true);
    [$winner, $loser] = $homeWins ? [$home, $away] : [$away, $home];
    $margin = $winner === $strength[0] && $loser === end($strength) ? $winnerGoals + 2 : $winnerGoals;

    return e2ePlayLeagueMatch($match, $operator, [$winner => $margin, $loser => 0]);
}

function e2ePlayoffTie(CompetitionCategory $category, CompetitionRoundKind $kind, int $sortOrder, int $tieNumber = 1): CompetitionBracketTie
{
    return CompetitionBracketTie::query()
        ->whereHas('bracket', fn ($query) => $query->where('competition_category_id', $category->getKey()))
        ->where('tie_number', $tieNumber)
        ->whereHas('round', fn ($query) => $query->where('kind', $kind->value)->where('sort_order', $sortOrder))
        ->firstOrFail();
}

/** @return list<string> */
function e2eTieTeams(CompetitionBracketTie $tie): array
{
    $tie->refresh()->load(['homeEntry', 'awayEntry']);

    return collect([$tie->homeEntry, $tie->awayEntry])->filter()->map(fn ($entry): string => e2eShortName($entry))->sort()->values()->all();
}

function e2eTieOnlyMatch(CompetitionBracketTie $tie): CompetitionMatch
{
    return $tie->refresh()->matches()->with(['homeEntry', 'awayEntry'])->firstOrFail();
}

/** @param list<string> $strength */
function e2eFinishLeaguePhase(CompetitionCategory $category, LtsUser $operator, array $strength): void
{
    foreach (e2eLeagueMatches($category) as $match) {
        e2ePlayByStrength($match, $operator, $strength);
    }
}

/** Returns the code emailed to the address for the purpose, failing the test when none was sent. */
function sentOneTimeCode(string $email, OneTimeCodePurpose $purpose = OneTimeCodePurpose::PasswordReset): string
{
    $code = null;

    Notification::assertSentOnDemand(
        OneTimeCodeNotification::class,
        function (OneTimeCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, $purpose, &$code): bool {
            if ($notifiable->routes['mail'] !== $email || $notification->purpose !== $purpose) {
                return false;
            }

            $code = $notification->code;

            return true;
        },
    );

    return (string) $code;
}

function sentPasswordResetCode(string $email): string
{
    return sentOneTimeCode($email);
}

/**
 * Payload adu penalti untuk form hasil: tim pertama menendang lebih dulu, lalu bergantian.
 * Skor yang dihasilkan sama dengan $firstGoals – $secondGoals untuk tim pertama dan kedua.
 *
 * @return array{penalties_played: true, penalty_first_entry_id: string, penalty_kicks: list<array{competition_roster_id: string, outcome: string}>}
 */
function penaltyShootoutPayload(CompetitionRoster $firstKicker, CompetitionRoster $secondKicker, int $firstGoals, int $secondGoals): array
{
    $rounds = max($firstGoals, $secondGoals);
    $kicks = [];

    for ($round = 0; $round < $rounds; $round++) {
        $kicks[] = ['competition_roster_id' => (string) $firstKicker->getKey(), 'outcome' => $round < $firstGoals ? 'scored' : 'missed'];
        $kicks[] = ['competition_roster_id' => (string) $secondKicker->getKey(), 'outcome' => $round < $secondGoals ? 'scored' : 'missed'];
    }

    return [
        'penalties_played' => true,
        'penalty_first_entry_id' => (string) $firstKicker->competition_entry_id,
        'penalty_kicks' => $kicks,
    ];
}
