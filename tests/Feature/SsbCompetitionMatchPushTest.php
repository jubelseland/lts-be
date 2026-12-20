<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionStatus;
use App\Jobs\DispatchNotificationPushes;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Models\UserPushToken;
use App\Services\CompetitionMatchService;
use App\Services\FirebaseMessagingService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Services\NotificationDestinationResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
 * LTS schedules, moves and settles matches outside the SSB dashboard, so the SSBs that field a team hear about it through a notification.
 */

beforeEach(function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    $this->homeTenant = Tenant::factory()->create();
    $this->awayTenant = Tenant::factory()->create();
    $this->homeAdmin = subscriptionAdmin((string) $this->homeTenant->getKey());
    $this->awayAdmin = subscriptionAdmin((string) $this->awayTenant->getKey());
    $this->bystanderAdmin = subscriptionAdmin((string) Tenant::factory()->create()->getKey());

    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->lts = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', ['matches.manage', 'competitions.manage', 'results.manage'])->pluck('lts_permissions.id')->all());
    $this->lts->roles()->attach($role->getKey());

    $competition = Competition::factory()->create(['name' => 'Liga Remaja']);
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);
    $this->category = CompetitionCategory::factory()->for($competition->refresh())->create();
    $this->home = ssbMatchEntry($this->category, $this->homeTenant, 'Garuda Muda');
    $this->away = ssbMatchEntry($this->category, $this->awayTenant, 'Elang Biru');
    $this->match = app(CompetitionMatchService::class)->createDraft(
        $this->category,
        1,
        null,
        null,
        ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => $this->home->getKey()],
        ['source_type' => CompetitionMatchSlotSource::Direct->value, 'entry_id' => $this->away->getKey()],
        $this->lts,
    );
});

function ssbMatchEntry(CompetitionCategory $category, Tenant $tenant, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'display_name' => $name,
    ]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
    TournamentTeam::query()->whereKey($entry->tournament_team_id)->update(['name' => $name]);

    return $entry->refresh();
}

function ssbMatchNotifications(string $type): int
{
    return Notification::query()->where('type', $type)->count();
}

test('scheduling a match tells both SSBs and nobody else', function (): void {
    app(CompetitionMatchService::class)->schedule($this->match, now()->addDay(), null, null, $this->lts);

    foreach ([$this->homeAdmin, $this->awayAdmin] as $admin) {
        $notification = Notification::query()->where('user_id', $admin->getKey())->where('type', 'competition_match_scheduled')->firstOrFail();

        expect($notification->title_id)->toBe('Pertandingan dijadwalkan')
            ->and($notification->message_id)->toContain('Garuda Muda - ')
            ->and($notification->message_id)->toContain('Liga Remaja')
            ->and($notification->source_id)->toBe($this->match->getKey());
    }

    expect(Notification::query()->where('user_id', $this->bystanderAdmin->getKey())->count())->toBe(0);
});

test('a match schedule push reaches the SSB device with a plain body and opens the competition page', function (): void {
    UserPushToken::factory()->create([
        'tenant_id' => $this->homeTenant->getKey(),
        'user_id' => $this->homeAdmin->getKey(),
        'is_active' => true,
    ]);

    app(CompetitionMatchService::class)->schedule($this->match, now()->addDay(), null, null, $this->lts);

    $notification = Notification::query()->where('user_id', $this->homeAdmin->getKey())->where('type', 'competition_match_scheduled')->firstOrFail();
    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());

    expect(app(NotificationDestinationResolver::class)->forFilament($notification))->toBe(route('filament.ssb.resources.pendaftaran-kompetisi.index'))
        ->and((new ReflectionMethod(FirebaseMessagingService::class, 'safeBody'))->invoke(app(FirebaseMessagingService::class), $notification))->toBe('Ada pembaruan jadwal atau hasil pertandingan.');
});

test('moving, postponing and cancelling a match each tell the SSBs', function (): void {
    $matches = app(CompetitionMatchService::class);
    $matches->schedule($this->match, now()->addDay(), null, null, $this->lts);

    $matches->reschedule($this->match->refresh(), now()->addDays(2), null, null, $this->lts);
    expect(ssbMatchNotifications('competition_match_rescheduled'))->toBe(2);

    $matches->postpone($this->match->refresh(), 'Lapangan tergenang', $this->lts);
    expect(ssbMatchNotifications('competition_match_postponed'))->toBe(2)
        ->and(Notification::query()->where('type', 'competition_match_postponed')->firstOrFail()->message_id)->toContain('Lapangan tergenang');

    $matches->reschedule($this->match->refresh(), now()->addDays(3), null, null, $this->lts);
    expect(ssbMatchNotifications('competition_match_rescheduled'))->toBe(4);

    $matches->cancel($this->match->refresh(), 'Kompetisi dihentikan', $this->lts);
    expect(ssbMatchNotifications('competition_match_cancelled'))->toBe(2);
});

test('an official walkover result tells the winning SSB the score and not the SSB that forfeited', function (): void {
    $matches = app(CompetitionMatchService::class);
    $matches->schedule($this->match, now()->addDay(), null, null, $this->lts);

    app(MatchResultService::class)->confirmWalkover($this->match->refresh(), $this->home, 'Lawan tidak hadir', $this->lts);

    $notification = Notification::query()->where('user_id', $this->homeAdmin->getKey())->where('type', 'competition_match_completed')->firstOrFail();

    expect(ssbMatchNotifications('competition_match_completed'))->toBe(1)
        ->and(Notification::query()->where('user_id', $this->awayAdmin->getKey())->where('type', 'competition_match_completed')->count())->toBe(0)
        ->and($notification->message_id)->toContain('skor 3-0');
});
