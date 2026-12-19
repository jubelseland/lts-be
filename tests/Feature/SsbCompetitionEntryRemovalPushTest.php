<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Jobs\DispatchNotificationPushes;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\LtsAuthorizationSynchronizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/*
 * When LTS withdraws or disqualifies a team, the SSB that owns it is told, because it did nothing itself.
 */

beforeEach(function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $this->tenant = Tenant::factory()->create();
    $this->admin = subscriptionAdmin((string) $this->tenant->getKey());
    $this->bystanderAdmin = subscriptionAdmin((string) Tenant::factory()->create()->getKey());

    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->lts = LtsUser::factory()->create(['is_active' => true]);
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', ['entries.manage', 'competitions.manage'])->pluck('lts_permissions.id')->all());
    $this->lts->roles()->attach($role->getKey());
});

function removalEntry(Tenant $tenant, CompetitionStatus $competitionStatus, CompetitionEntryStatus $entryStatus = CompetitionEntryStatus::Approved): CompetitionEntry
{
    $competition = Competition::factory()->create(['name' => 'Piala Remaja']);
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => $competitionStatus->value]);
    $category = CompetitionCategory::factory()->for($competition->refresh())->create();
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => 'Garuda Muda']);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => 'Garuda Muda',
    ]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => $entryStatus->value]);

    return $entry->refresh();
}

test('an entry LTS withdraws tells the SSB admins the reason and nobody else', function (): void {
    $entry = removalEntry($this->tenant, CompetitionStatus::Registration);

    app(CompetitionEntryLifecycleService::class)->withdraw($entry, $this->lts, 'Data tim tidak lengkap.');

    $notification = Notification::query()->where('user_id', $this->admin->getKey())->where('type', 'competition_entry_withdrawn')->firstOrFail();

    expect($notification->title_id)->toBe('Pendaftaran kompetisi ditarik')
        ->and($notification->message_id)->toContain('Piala Remaja')
        ->and($notification->message_id)->toContain('Garuda Muda')
        ->and($notification->message_id)->toContain('Data tim tidak lengkap.')
        ->and($notification->source_id)->toBe($entry->getKey())
        ->and(Notification::query()->where('user_id', $this->bystanderAdmin->getKey())->count())->toBe(0);

    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());
});

test('a disqualified team tells the SSB admins the reason', function (): void {
    $entry = removalEntry($this->tenant, CompetitionStatus::Active);

    app(CompetitionEntryLifecycleService::class)->disqualify($entry, $this->lts, 'Memalsukan data usia pemain.');

    $notification = Notification::query()->where('user_id', $this->admin->getKey())->where('type', 'competition_entry_disqualified')->firstOrFail();

    expect($notification->title_id)->toBe('Peserta didiskualifikasi')
        ->and($notification->message_id)->toContain('Memalsukan data usia pemain.')
        ->and($notification->data['status'])->toBe('disqualified');

    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());
});

test('a draft dropped without an LTS decision stays silent', function (): void {
    $entry = removalEntry($this->tenant, CompetitionStatus::Registration, CompetitionEntryStatus::Draft);

    app(CompetitionEntryLifecycleService::class)->withdraw($entry, null, 'Draf tidak dilanjutkan.');

    expect(Notification::query()->where('user_id', $this->admin->getKey())->count())->toBe(0);
});

test('a refused withdrawal sends nothing', function (): void {
    $entry = removalEntry($this->tenant, CompetitionStatus::Active);

    expect(fn () => app(CompetitionEntryLifecycleService::class)->withdraw($entry, $this->lts, 'Terlambat.'))
        ->toThrow(ValidationException::class);

    expect(Notification::query()->where('user_id', $this->admin->getKey())->count())->toBe(0);
});

test('a disqualification tells the removed SSB once and tells each opponent its walkover win', function (): void {
    $competition = Competition::factory()->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Active->value]);
    $category = CompetitionCategory::factory()->for($competition->refresh())->create();
    $tenantB = Tenant::factory()->create();
    $tenantC = Tenant::factory()->create();
    $adminB = subscriptionAdmin((string) $tenantB->getKey());
    $adminC = subscriptionAdmin((string) $tenantC->getKey());
    $removed = removalEntryIn($category, $this->tenant, 'Garuda Muda');
    $opponentB = removalEntryIn($category, $tenantB, 'Elang Biru');
    $opponentC = removalEntryIn($category, $tenantC, 'Rajawali');

    foreach ([[$removed, $opponentB], [$opponentC, $removed]] as $number => [$home, $away]) {
        $match = CompetitionMatch::factory()->create([
            'competition_category_id' => $category->getKey(),
            'home_entry_id' => $home->getKey(),
            'away_entry_id' => $away->getKey(),
            'match_number' => $number + 1,
        ]);
        CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::Scheduled->value]);
    }

    app(CompetitionEntryLifecycleService::class)->disqualify($removed, $this->lts, 'Memalsukan data usia pemain.');

    $count = fn ($user, string $type): int => Notification::query()->where('user_id', $user->getKey())->where('type', $type)->count();

    expect($count($this->admin, 'competition_entry_disqualified'))->toBe(1)
        ->and($count($this->admin, 'competition_match_completed'))->toBe(0)
        ->and($count($adminB, 'competition_match_completed'))->toBe(1)
        ->and($count($adminB, 'competition_entry_disqualified'))->toBe(0)
        ->and($count($adminC, 'competition_match_completed'))->toBe(1)
        ->and($count($adminC, 'competition_entry_disqualified'))->toBe(0);
});

function removalEntryIn(CompetitionCategory $category, Tenant $tenant, string $name): CompetitionEntry
{
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name]);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}
