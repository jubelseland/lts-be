<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionStatus;
use App\Enums\SubscriptionFeature;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Jobs\AnnounceOpenCompetitionRegistration;
use App\Jobs\DispatchNotificationPushes;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsRegion;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Models\Notification;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\CompetitionFinanceService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionRosterService;
use App\Services\FirebaseMessagingService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Services\NotificationDestinationResolver;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * LTS decides these things in its own dashboard. The SSBs they affect are told once each, and nobody else is.
 */

beforeEach(function (): void {
    config()->set('services.firebase.enabled', true);
    Queue::fake();

    app(LtsAuthorizationSynchronizer::class)->sync();
    $this->lts = LtsUser::factory()->create(['is_active' => true]);
    $this->lts->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $this->competition = setCompetitionStatus(Competition::factory()->create(['name' => 'Piala Remaja']), CompetitionStatus::Registration);
    $this->category = CompetitionCategory::factory()->for($this->competition)->create(['registration_fee' => 500_000]);
    $this->entry = updatesEntry($this->category, CompetitionEntryStatus::Approved);
    $this->admin = subscriptionAdmin((string) $this->entry->tenant_id);
    $this->bystander = subscriptionAdmin((string) Tenant::factory()->create(['status' => 'active'])->getKey());
});

function updatesEntry(CompetitionCategory $category, CompetitionEntryStatus $status): CompetitionEntry
{
    $entry = competitionEntryDraft($category->competition, $category);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => $status->value]);

    return $entry->refresh();
}

function updatesNotification(User $user, string $type): Notification
{
    return Notification::query()->where('user_id', $user->getKey())->where('type', $type)->sole();
}

/**
 * The one notification reaches the admin with a push, and the other SSB stays silent.
 */
function expectUpdatePushed(string $type, string $title, string ...$messageParts): void
{
    $notification = updatesNotification(test()->admin, $type);

    expect($notification->title_id)->toBe($title)
        ->and(Notification::query()->where('user_id', test()->bystander->getKey())->count())->toBe(0);

    foreach ($messageParts as $part) {
        expect($notification->message_id)->toContain($part);
    }

    Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());
}

test('a cancelled competition tells every SSB still taking part', function (): void {
    $waiting = updatesEntry($this->category, CompetitionEntryStatus::Submitted);
    $rejected = updatesEntry($this->category, CompetitionEntryStatus::Rejected);
    $waitingAdmin = subscriptionAdmin((string) $waiting->tenant_id);
    $rejectedAdmin = subscriptionAdmin((string) $rejected->tenant_id);

    app(CompetitionLifecycleService::class)->transition($this->competition, CompetitionStatus::Cancelled);

    expectUpdatePushed('competition_cancelled', 'Kompetisi dibatalkan', 'Piala Remaja');
    expect(updatesNotification($waitingAdmin, 'competition_cancelled')->title_id)->toBe('Kompetisi dibatalkan')
        ->and(Notification::query()->where('user_id', $rejectedAdmin->getKey())->count())->toBe(0);
});

test('a started competition tells an SSB once even when it fields two teams', function (): void {
    $secondCategory = CompetitionCategory::factory()->for($this->competition)->create();
    $second = updatesEntry($secondCategory, CompetitionEntryStatus::Approved);
    DB::table('competition_entries')->where('id', $second->getKey())->update(['tenant_id' => $this->entry->tenant_id]);

    app(CompetitionLifecycleService::class)->transition($this->competition, CompetitionStatus::Active);

    expectUpdatePushed('competition_started', 'Kompetisi dimulai', 'Piala Remaja');
});

test('a refused status change tells nobody', function (): void {
    updatesEntry($this->category, CompetitionEntryStatus::Submitted);

    expect(fn () => app(CompetitionLifecycleService::class)->transition($this->competition, CompetitionStatus::Active))
        ->toThrow(ValidationException::class);

    expect(Notification::query()->count())->toBe(0);
});

test('opening registration queues the announcement', function (): void {
    $draft = Competition::factory()->create();
    CompetitionCategory::factory()->for($draft)->create();
    DB::table('competitions')->where('id', $draft->getKey())->update(['type' => 'league']);

    app(CompetitionLifecycleService::class)->transition($draft->refresh(), CompetitionStatus::Registration);

    Queue::assertPushed(AnnounceOpenCompetitionRegistration::class, fn (AnnounceOpenCompetitionRegistration $job): bool => $job->competitionId === $draft->getKey());
});

test('open registration is announced only to SSBs that can register', function (): void {
    $region = LtsRegion::query()->create(['name' => 'Jawa Timur', 'is_active' => true]);
    $zone = LtsZone::query()->create(['lts_region_id' => $region->getKey(), 'name' => 'Zona Surabaya', 'is_active' => true]);
    $farZone = LtsZone::query()->create(['lts_region_id' => $region->getKey(), 'name' => 'Zona Malang', 'is_active' => true]);
    DB::table('competitions')->where('id', $this->competition->getKey())->update(['lts_zone_id' => $zone->getKey()]);
    $ssb = function (array $attributes = []) use ($zone): Tenant {
        $tenant = Tenant::factory()->create(['status' => 'active', 'main_regency_code' => null]);
        $tenant->update(['lts_zone_id' => $zone->getKey(), ...$attributes]);

        return $tenant;
    };

    $eligible = subscriptionAdmin((string) $ssb()->getKey());
    $suspended = subscriptionAdmin((string) $ssb(['status' => 'suspended'])->getKey());
    $otherZone = subscriptionAdmin((string) $ssb(['lts_zone_id' => $farZone->getKey()])->getKey());
    $withoutModule = $ssb();
    $plan = SubscriptionPlan::factory()->create(['features' => [SubscriptionFeature::Students->value]]);
    TenantSubscription::factory()->for($plan, 'plan')->create(['tenant_id' => $withoutModule->getKey(), 'active_until' => now()->addMonth()]);
    enableSubscriptionBilling();
    $withoutModuleAdmin = subscriptionAdmin((string) $withoutModule->getKey());

    app()->call([new AnnounceOpenCompetitionRegistration((string) $this->competition->getKey()), 'handle']);

    $notification = updatesNotification($eligible, 'competition_registration_opened');

    expect($notification->title_id)->toBe('Pendaftaran kompetisi dibuka')
        ->and(app(NotificationDestinationResolver::class)->forFilament($notification))->toContain('/app/kompetisi-tersedia')
        ->and(Notification::query()->whereIn('user_id', [$suspended->getKey(), $otherZone->getKey(), $withoutModuleAdmin->getKey()])->count())->toBe(0);
});

test('categories added to an open competition are announced to the SSBs in one notification', function (CompetitionStatus $status, int $announcements): void {
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $league = setCompetitionStatus(Competition::factory()->create(['name' => 'Liga Surabaya', 'type' => 'league']), $status);
    $ageGroups = collect([10, 11])->map(fn (int $age): string => CompetitionAgeGroup::factory()->create(['age' => $age, 'name' => 'U' . $age, 'is_active' => true])->getKey());

    Livewire::actingAs($this->lts, 'lts')
        ->test(CategoriesRelationManager::class, ['ownerRecord' => $league, 'pageClass' => EditCompetition::class])
        ->callTableAction('create', data: ['competition_age_group_ids' => $ageGroups->all(), 'match_format' => 'league_single_round'])
        ->assertHasNoTableActionErrors();

    expect($league->categories()->count())->toBe(2);
    Queue::assertPushed(AnnounceOpenCompetitionRegistration::class, $announcements);

    Queue::pushed(AnnounceOpenCompetitionRegistration::class)->each(fn (AnnounceOpenCompetitionRegistration $job) => app()->call([$job, 'handle']));

    expect(Notification::query()->count())->toBe($announcements * 2);

    if ($announcements === 0) {
        return;
    }

    foreach ([$this->admin, $this->bystander] as $ssbAdmin) {
        $notification = updatesNotification($ssbAdmin, 'competition_category_opened');

        expect($notification->title_id)->toBe('Ada kompetisi yang bisa diikuti')
            ->and($notification->message_id)->toContain('Liga Surabaya · U10, U11')
            ->and(app(NotificationDestinationResolver::class)->forFilament($notification))->toContain('/app/kompetisi-tersedia');
        Queue::assertPushed(DispatchNotificationPushes::class, fn (DispatchNotificationPushes $job): bool => $job->notificationId === $notification->getKey());
    }
})->with([
    'registration is open' => [CompetitionStatus::Registration, 1],
    'still a draft' => [CompetitionStatus::Draft, 0],
    'already running' => [CompetitionStatus::Active, 0],
]);

test('a competition without an open category is not announced', function (): void {
    $this->category->update(['is_active' => false]);

    app()->call([new AnnounceOpenCompetitionRegistration((string) $this->competition->getKey()), 'handle']);

    expect(Notification::query()->count())->toBe(0);
});

test('the announcement is dropped when registration closed before the queue ran', function (): void {
    setCompetitionStatus($this->competition, CompetitionStatus::Cancelled);

    app()->call([new AnnounceOpenCompetitionRegistration((string) $this->competition->getKey()), 'handle']);

    expect(Notification::query()->count())->toBe(0);
});

test('a rejected or withdrawn player is reported with the reason', function (): void {
    $rosters = app(CompetitionRosterService::class);
    $rejected = $rosters->add($this->entry, competitionEligibleStudent($this->entry, ['name' => 'Budi Santoso']), $this->lts);
    $withdrawn = $rosters->add($this->entry, competitionEligibleStudent($this->entry, ['name' => 'Andi Wijaya']), $this->lts);

    $rosters->reject($rejected, $this->lts, 'Tanggal lahir tidak cocok.');
    $rosters->withdraw($withdrawn, $this->lts, 'Terdaftar dua kali.');

    expectUpdatePushed('competition_roster_rejected', 'Pemain ditolak dari roster', 'Budi Santoso', 'Tanggal lahir tidak cocok.');
    expectUpdatePushed('competition_roster_withdrawn', 'Pemain ditarik dari roster', 'Andi Wijaya', 'Terdaftar dua kali.');
});

test('an issued invoice, a recorded payment and its cancellation are each reported', function (): void {
    $finance = app(CompetitionFinanceService::class);
    $invoice = $finance->issueInvoice($this->entry, $this->lts);
    expectUpdatePushed('competition_invoice_issued', 'Tagihan kompetisi baru', $invoice->invoice_number, '500.000');

    $payment = $finance->recordPayment($invoice, 500_000, CompetitionPaymentMethod::Cash, now(), $this->lts);
    expectUpdatePushed('competition_payment_recorded', 'Pembayaran kompetisi dicatat', $invoice->invoice_number);

    $finance->voidPayment($payment, 'Uang tidak masuk.', $this->lts);
    expectUpdatePushed('competition_payment_voided', 'Pembayaran kompetisi dibatalkan', 'Uang tidak masuk.', 'belum lunas');

    $finance->cancelInvoice($invoice->refresh(), 'Salah kategori.', $this->lts);
    expectUpdatePushed('competition_invoice_cancelled', 'Tagihan kompetisi dibatalkan', 'Salah kategori.');
});

test('a reopened result tells both SSBs why the score is not final', function (): void {
    $opponent = updatesEntry($this->category, CompetitionEntryStatus::Approved);
    $opponentAdmin = subscriptionAdmin((string) $opponent->tenant_id);
    setCompetitionStatus($this->competition, CompetitionStatus::Active);
    $match = CompetitionMatch::factory()->create([
        'competition_category_id' => $this->category->getKey(),
        'home_entry_id' => $this->entry->getKey(),
        'away_entry_id' => $opponent->getKey(),
    ]);
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $results = app(MatchResultService::class);
    $result = $results->confirm($results->saveDraft($match->refresh(), [
        'home_score' => 2,
        'away_score' => 1,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Sesuai berita acara.',
    ], $this->lts), $this->lts);

    $results->reopen($result, 'Salah input skor.', $this->lts);

    expectUpdatePushed('competition_match_reopened', 'Hasil pertandingan dibuka kembali', 'Salah input skor.');
    expect(updatesNotification($opponentAdmin, 'competition_match_reopened')->message_id)->toContain('belum final');
});

test('push text names no player, SSB, reason or amount', function (string $type, string $body): void {
    $notification = Notification::factory()->create([
        'tenant_id' => $this->admin->tenant_id,
        'user_id' => $this->admin->getKey(),
        'type' => $type,
        'message' => ['id' => 'Budi Santoso · Rp 500.000 · alasan', 'en' => 'x'],
    ]);

    expect((new ReflectionMethod(FirebaseMessagingService::class, 'safeBody'))->invoke(app(FirebaseMessagingService::class), $notification))->toBe($body)
        ->and(app(NotificationDestinationResolver::class)->forFilament($notification))->not->toBeNull();
})->with([
    ['competition_registration_opened', 'Ada kabar terbaru tentang kompetisi.'],
    ['competition_started', 'Ada kabar terbaru tentang kompetisi.'],
    ['competition_cancelled', 'Ada kabar terbaru tentang kompetisi.'],
    ['competition_entry_qualified', 'Ada kabar terbaru tentang kompetisi.'],
    ['competition_entry_podium', 'Ada kabar terbaru tentang kompetisi.'],
    ['competition_roster_rejected', 'Ada perubahan pada daftar pemain kompetisi.'],
    ['competition_invoice_issued', 'Ada pembaruan terkait tagihan kompetisi.'],
    ['competition_payment_voided', 'Ada pembaruan terkait tagihan kompetisi.'],
    ['competition_match_reopened', 'Ada pembaruan jadwal atau hasil pertandingan.'],
]);
