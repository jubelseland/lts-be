<?php

use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Jobs\SendOperatorPush;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\OperatorPushToken;
use App\Services\FirebaseMessagingService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\LtsWorkflowNotificationService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

/*
 * LTS staff are told about what SSBs submit and what needs an official decision.
 * Each event reaches only the staff holding its permission, and the push names no SSB, team or amount.
 */

beforeEach(function (): void {
    config()->set('services.firebase.enabled', true);
    Bus::fake([SendOperatorPush::class]);
    app(LtsAuthorizationSynchronizer::class)->sync();

    $this->superadmin = ltsPushStaff('superadmin');
    $this->competitionAdmin = ltsPushStaff('competition-admin');
    $this->financeAdmin = ltsPushStaff('finance-admin');
    $this->outsider = LtsUser::factory()->create(['is_active' => true]);
    $this->outsiderToken = $this->outsider->pushTokens()->create(['firebase_installation_id' => 'fid-outsider']);
});

function ltsPushStaff(string $roleKey): LtsUser
{
    $user = LtsUser::factory()->create(['is_active' => true]);
    $user->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));
    $user->pushTokens()->create(['firebase_installation_id' => 'fid-' . $roleKey]);

    return $user;
}

function ltsPushPendingPayment(int $amount = 10_000): CompetitionPayment
{
    $invoice = CompetitionInvoice::factory()->create();

    return CompetitionPayment::factory()
        ->state(['competition_invoice_id' => $invoice->getKey(), 'amount' => $amount])
        ->pendingVerification()
        ->create();
}

/**
 * @return list<string> Owner ids that got a push job.
 */
function ltsPushRecipients(): array
{
    $ids = [];

    Bus::assertDispatched(SendOperatorPush::class, function (SendOperatorPush $job) use (&$ids): bool {
        $ids[] = (string) OperatorPushToken::query()->whereKey($job->tokenId)->value('owner_id');

        return true;
    });

    return $ids;
}

test('a new SSB application reaches the staff who review applications', function (): void {
    $application = makeTenantApplication(['academy_name' => 'SSB Rahasia']);

    app(LtsWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey())
        ->not->toContain((string) $this->financeAdmin->getKey())
        ->not->toContain((string) $this->outsider->getKey());
});

test('a submitted competition entry reaches entry managers but not finance staff', function (): void {
    $entry = CompetitionEntry::factory()->create();

    app(LtsWorkflowNotificationService::class)->entrySubmitted((string) $entry->getKey());

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey(), (string) $this->competitionAdmin->getKey())
        ->not->toContain((string) $this->financeAdmin->getKey())
        ->not->toContain((string) $this->outsider->getKey());
});

test('the staff member who triggered the entry event is not pushed about their own action', function (): void {
    $entry = CompetitionEntry::factory()->create();

    app(LtsWorkflowNotificationService::class)->entrySubmitted((string) $entry->getKey(), $this->competitionAdmin);

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey())
        ->not->toContain((string) $this->competitionAdmin->getKey());
});

test('a payment proof reaches finance staff and not entry managers', function (): void {
    $payment = ltsPushPendingPayment();

    app(LtsWorkflowNotificationService::class)->paymentProofSubmitted((string) $payment->getKey());

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey(), (string) $this->financeAdmin->getKey())
        ->not->toContain((string) $this->competitionAdmin->getKey())
        ->not->toContain((string) $this->outsider->getKey());
});

test('a settled invoice reaches the entry managers', function (): void {
    $invoice = CompetitionInvoice::factory()->create();

    app(LtsWorkflowNotificationService::class)->invoiceSettled((string) $invoice->getKey());

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey(), (string) $this->competitionAdmin->getKey())
        ->not->toContain((string) $this->financeAdmin->getKey());
});

test('a match waiting for its result reaches the staff who confirm results', function (): void {
    $match = CompetitionMatch::factory()->create();

    app(LtsWorkflowNotificationService::class)->matchAwaitingResult((string) $match->getKey());

    expect(ltsPushRecipients())->toContain((string) $this->superadmin->getKey())
        ->not->toContain((string) $this->financeAdmin->getKey())
        ->not->toContain((string) $this->outsider->getKey());
});

test('an LTS push names no SSB, team or amount and opens the LTS page', function (): void {
    $payment = ltsPushPendingPayment(7_654_321);
    $entry = $payment->invoice->entry;

    app(LtsWorkflowNotificationService::class)->paymentProofSubmitted((string) $payment->getKey());

    $notification = $this->financeAdmin->notifications()->sole();
    $token = $this->financeAdmin->pushTokens()->sole();
    $sent = [];
    $messaging = mock(FirebaseMessagingService::class);
    $messaging->shouldReceive('sendData')->once()->andReturnUsing(function (string $fid, array $data) use (&$sent): void {
        $sent = ['fid' => $fid, ...$data];
    });

    (new SendOperatorPush((string) $notification->getKey(), (string) $token->getKey()))->handle($messaging);

    expect($sent['panel'])->toBe('lts')
        ->and($sent['type'])->toBe('operator_payment')
        ->and($sent['destination'])->toStartWith('/lts/')
        ->and(json_encode($sent))->not->toContain($entry->display_name)
        ->and(json_encode($sent))->not->toContain('7.654.321')
        ->and(json_encode($sent))->not->toContain('7654321');
});

test('an LTS push carries the link that marks it read', function (): void {
    $application = makeTenantApplication(['academy_name' => 'SSB Rahasia']);
    app(LtsWorkflowNotificationService::class)->tenantApplicationSubmitted((string) $application->getKey());
    $notification = $this->superadmin->notifications()->sole();
    $token = $this->superadmin->pushTokens()->sole();
    $sent = [];
    $messaging = mock(FirebaseMessagingService::class);
    $messaging->shouldReceive('sendData')->once()->andReturnUsing(function (string $fid, array $data) use (&$sent): void {
        $sent = $data;
    });

    (new SendOperatorPush((string) $notification->getKey(), (string) $token->getKey()))->handle($messaging);

    expect($sent['open_url'])->toBe(route('lts.notifications.open', ['notification' => $notification->getKey()], absolute: false));

    $this->actingAs($this->superadmin, 'lts')->get($sent['open_url'])->assertRedirect('/lts/tenant-applications');

    expect($notification->refresh()->unread())->toBeFalse();
});

function ltsNotificationUrl(LtsUser $staff): string
{
    return $staff->notifications()->sole()->data['actions'][0]['url'];
}

function ltsEntriesUrl(string $search): string
{
    return route('filament.lts.resources.entries.index', ['search' => $search], absolute: false);
}

test('payment and entry notifications open the entries table searched by invoice number', function (string $event): void {
    $payment = ltsPushPendingPayment();
    $invoice = $payment->invoice;
    $service = app(LtsWorkflowNotificationService::class);

    match ($event) {
        'proof' => $service->paymentProofSubmitted((string) $payment->getKey()),
        'settled' => $service->invoiceSettled((string) $invoice->getKey()),
        'entry' => $service->entrySubmitted((string) $invoice->competition_entry_id),
    };

    expect(ltsNotificationUrl($this->superadmin))->toBe(ltsEntriesUrl($invoice->invoice_number));
})->with(['proof', 'settled', 'entry']);

test('an entry without an invoice is searched by its team name', function (): void {
    $entry = CompetitionEntry::factory()->create();

    app(LtsWorkflowNotificationService::class)->entrySubmitted((string) $entry->getKey());

    expect(ltsNotificationUrl($this->superadmin))->toBe(ltsEntriesUrl($entry->display_name));
});

test('finance staff who cannot open the entries table still land on the invoice', function (): void {
    $payment = ltsPushPendingPayment();

    app(LtsWorkflowNotificationService::class)->paymentProofSubmitted((string) $payment->getKey());

    $url = ltsNotificationUrl($this->financeAdmin);

    expect($url)->toBe(CompetitionInvoiceResource::getUrl('view', ['record' => $payment->competition_invoice_id], isAbsolute: false, panel: 'lts'));
    $this->actingAs($this->financeAdmin, 'lts')->get($url)->assertOk();
});

test('the link shows only the entry of that invoice', function (): void {
    $invoice = CompetitionInvoice::factory()->create(['invoice_number' => 'INV/2026/12/001']);
    $other = CompetitionInvoice::factory()->create(['invoice_number' => 'INV/2026/12/002']);
    Filament::setCurrentPanel('lts');
    $this->actingAs($this->superadmin, 'lts');

    Livewire::withQueryParams(['search' => $invoice->invoice_number])
        ->test(ListCompetitionEntries::class)
        ->assertCanSeeTableRecords([$invoice->entry])
        ->assertCanNotSeeTableRecords([$other->entry]);
});

test('a push is delivered by our worker before Firebase can drop it for a visible tab of another page', function (): void {
    $worker = view('firebase-messaging-sw', ['firebase' => ['enabled' => true, 'project_id' => 'test-project']])->render();

    expect(strpos($worker, "self.addEventListener('push'"))->toBeLessThan(strpos($worker, 'importScripts('))
        ->and($worker)->toContain('event.stopImmediatePropagation()')
        ->toContain('if (panelClients.some(isVisible)) {');
});

test('signing out leaves the Firebase registration of the browser alone, so the next sign-in can use it', function (): void {
    expect(file_get_contents(resource_path('js/filament-firebase-messaging.js')))
        ->not->toContain('ssb-sidebar-logout-form')
        ->not->toContain('ssbUnregisterFilamentPush');
});

test('a browser subscription made with another VAPID key is replaced before registering', function (): void {
    $client = file_get_contents(resource_path('js/filament-firebase-messaging.js'));

    expect($client)
        ->toContain('if (key === null || key === runtimeConfig.vapidKey) {')
        ->toContain("await dropOutdatedSubscription(serviceWorkerRegistration)\n    await register(");
});

test('a proof sent with the registration reaches only finance staff the registration notification missed', function (): void {
    $payment = ltsPushPendingPayment();

    app(LtsWorkflowNotificationService::class)->paymentProofSubmitted((string) $payment->getKey(), withRegistration: true);

    expect(ltsPushRecipients())->toBe([(string) $this->financeAdmin->getKey()])
        ->and($this->superadmin->notifications()->count())->toBe(0);
});
