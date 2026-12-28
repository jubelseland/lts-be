<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages\CreateCompetitionExpense;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages\ListCompetitionExpenses;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Widgets\CompetitionExpenseSummaryStats;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionExpense;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Queries\LtsDashboardAnalyticsQuery;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionFinanceService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function financeActor(array $permissions = ['competition-finance.manage', 'competition-finance.view']): LtsUser
{
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();

    foreach ($permissions as $permissionKey) {
        $permission = LtsPermission::query()->firstOrCreate(
            ['key' => $permissionKey],
            ['label' => $permissionKey, 'permission_group' => 'test', 'description' => $permissionKey],
        );
        $role->permissions()->attach($permission);
    }

    $user->roles()->attach($role);

    return $user;
}

function approvedFinanceEntry(
    int $registrationFee = 1_000_000,
    ?Competition $competition = null,
    ?CompetitionCategory $category = null,
): CompetitionEntry {
    $competition ??= financeCompetitionInRegistration();
    $category ??= CompetitionCategory::factory()->for($competition)->create(['registration_fee' => $registrationFee]);
    $entry = competitionEntryDraft($competition, $category);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

function financeCompetitionInRegistration(): Competition
{
    $competition = Competition::factory()->create();
    DB::table('competitions')->where('id', $competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    return $competition->refresh();
}

test('only approved entries can be invoiced and invoice amount snapshots the category fee', function (): void {
    $actor = financeActor();
    $entry = approvedFinanceEntry(500_000);
    $finance = app(CompetitionFinanceService::class);

    $invoice = $finance->issueInvoice($entry, $actor);
    expect($entry->category->competition->status)->toBe(CompetitionStatus::Registration);
    $entry->category->update(['registration_fee' => 600_000]);

    expect($invoice->amount)->toBe(500_000)
        ->and($invoice->invoice_number)->toBe('INV/' . now()->format('Y/m') . '/001')
        ->and($invoice->fresh()->amount)->toBe(500_000)
        ->and(fn () => $finance->issueInvoice($entry, $actor))->toThrow(ValidationException::class);
});

test('non-approved and zero-fee entries cannot receive an invoice', function (): void {
    $actor = financeActor();
    $competition = financeCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create(['registration_fee' => 0]);
    $draft = competitionEntryDraft($competition, $category);

    expect(fn () => app(CompetitionFinanceService::class)->issueInvoice($draft, $actor))
        ->toThrow(ValidationException::class);

    $approved = approvedFinanceEntry(0);
    expect(fn () => app(CompetitionFinanceService::class)->issueInvoice($approved, $actor))
        ->toThrow(ValidationException::class);

    expect(fn () => app(CompetitionFinanceService::class)->issueInvoice($approved, $actor, 100_000))
        ->toThrow(ValidationException::class);
});

test('registration fees are integer Rupiah and become read-only after a competition starts', function (): void {
    $competition = financeCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create(['registration_fee' => 250_000]);

    expect(fn () => $category->update(['registration_fee' => 250_000.5]))
        ->toThrow(ValidationException::class);

    app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Active);

    expect(fn () => $category->fresh()->update(['registration_fee' => 300_000]))
        ->toThrow(ValidationException::class);
});

test('partial payments, settlement, overpayment prevention and payment void preserve history', function (): void {
    $actor = financeActor();
    $invoice = app(CompetitionFinanceService::class)->issueInvoice(approvedFinanceEntry(), $actor);
    $finance = app(CompetitionFinanceService::class);

    $partial = $finance->recordPayment($invoice, 400_000, 'bank_transfer', now(), $actor);
    $summary = $finance->invoiceSummary($invoice->fresh());
    expect($partial->amount)->toBe(400_000)
        ->and($summary['paid'])->toBe(400_000)
        ->and($summary['outstanding'])->toBe(600_000)
        ->and($summary['status'])->toBe('partially_paid');

    expect(fn () => $finance->recordPayment($invoice, 700_000, 'cash', now(), $actor))
        ->toThrow(ValidationException::class);
    expect(CompetitionPayment::query()->where('competition_invoice_id', $invoice->id)->count())->toBe(1);

    $settlement = $finance->recordPayment($invoice, 600_000, 'cash', now(), $actor);
    expect($finance->invoiceSummary($invoice->fresh())['status'])->toBe('paid');

    $finance->voidPayment($settlement, 'Salah catat nominal.', $actor);
    expect($finance->invoiceSummary($invoice->fresh())['paid'])->toBe(400_000)
        ->and($settlement->fresh()->void_reason)->toBe('Salah catat nominal.')
        ->and(fn () => $finance->voidPayment($settlement, 'Void kedua.', $actor))->toThrow(ValidationException::class);
});

test('unpaid invoice cancellation requires a reason while paid or partial invoices cannot be cancelled', function (): void {
    $actor = financeActor();
    $finance = app(CompetitionFinanceService::class);
    $unpaid = $finance->issueInvoice(approvedFinanceEntry(), $actor);
    $finance->cancelInvoice($unpaid, 'Pendaftaran dibatalkan.', $actor);

    $paid = $finance->issueInvoice(approvedFinanceEntry(), $actor);
    $finance->recordPayment($paid, $paid->amount, 'cash', now(), $actor);

    expect($unpaid->fresh()->cancelled_at)->not->toBeNull()
        ->and(fn () => $finance->cancelInvoice($paid, 'Tidak dapat dibatalkan.', $actor))->toThrow(ValidationException::class)
        ->and(fn () => $finance->recordPayment($unpaid, 1, 'cash', now(), $actor))->toThrow(ValidationException::class);
});

test('finance mutations reject users without the existing manage permission', function (): void {
    $actor = financeActor(['competition-finance.view']);

    expect(fn () => app(CompetitionFinanceService::class)->issueInvoice(approvedFinanceEntry(), $actor))
        ->toThrow(AuthorizationException::class);
});

test('finance screens use existing LTS view and manage permissions and stay inside the LTS panel', function (): void {
    $viewer = financeActor(['competition-finance.view']);
    $this->actingAs($viewer, 'lts');
    $this->get('/lts/finance/expenses/competition-expenses')->assertOk();
    $this->get('/lts/finance/invoices/competition-invoices')->assertOk();
    $this->get('/lts/finance/invoices/competition-invoices/create')->assertForbidden();
});

test('finance management screens exist only under the LTS panel', function (): void {
    $manager = financeActor(['competition-finance.view', 'competition-finance.manage']);
    $this->actingAs($manager, 'lts');
    $this->get('/lts/finance/invoices/competition-invoices/create')->assertOk();
    $this->get('/platform/finance/invoices/competition-invoices')->assertNotFound();
    $this->get('/app/finance/invoices/competition-invoices')->assertNotFound();
});

test('expense voiding preserves history and finance summary excludes cancelled items', function (): void {
    $actor = financeActor();
    $competition = financeCompetitionInRegistration();
    $entry = approvedFinanceEntry(2_000_000, $competition);
    $finance = app(CompetitionFinanceService::class);
    $invoice = $finance->issueInvoice($entry, $actor);
    $finance->recordPayment($invoice, 1_500_000, 'bank_transfer', now(), $actor);
    $expense = $finance->recordExpense($competition, [
        'description' => 'Sewa lapangan',
        'amount' => 500_000,
        'occurred_on' => today()->toDateString(),
    ], $actor);

    expect($finance->summary($competition))->toBe([
        'total_invoiced' => 2_000_000,
        'total_received' => 1_500_000,
        'outstanding' => 500_000,
        'total_expenses' => 500_000,
        'net_cash' => 1_000_000,
    ]);

    $finance->voidExpense($expense, 'Salah catat.', $actor);

    expect($finance->summary($competition)['total_expenses'])->toBe(0)
        ->and(CompetitionExpense::query()->whereKey($expense->id)->exists())->toBeTrue()
        ->and($expense->fresh()->void_reason)->toBe('Salah catat.');
});

test('settling an invoice sends one permission-scoped database notification and excludes the finance actor', function (): void {
    $actor = financeActor(['competition-finance.manage', 'competition-finance.view', 'entries.manage']);
    $recipient = financeActor(['entries.manage']);
    $inactive = LtsUser::factory()->inactive()->create();
    $entry = approvedFinanceEntry();
    $finance = app(CompetitionFinanceService::class);
    $invoice = $finance->issueInvoice($entry, $actor);
    $recipientCountBefore = $recipient->notifications()->count();
    $actorCountBefore = $actor->notifications()->count();

    $finance->recordPayment($invoice, $invoice->amount, 'cash', now(), $actor);

    expect($recipient->notifications()->count())->toBe($recipientCountBefore + 1)
        ->and($actor->notifications()->count())->toBe($actorCountBefore)
        ->and($inactive->notifications()->count())->toBe(0);
});

test('money amounts reject decimal and negative values', function (): void {
    $actor = financeActor();
    $invoice = app(CompetitionFinanceService::class)->issueInvoice(approvedFinanceEntry(), $actor);
    $finance = app(CompetitionFinanceService::class);

    expect(fn () => $finance->recordPayment($invoice, 500_000.5, 'cash', now(), $actor))
        ->toThrow(ValidationException::class)
        ->and(fn () => $finance->recordPayment($invoice, -1, 'cash', now(), $actor))
        ->toThrow(ValidationException::class);
});

test('entry submission notifies active entries managers but excludes the submitting actor', function (): void {
    $actor = financeActor(['entries.manage']);
    $recipient = financeActor(['entries.manage']);
    $unrelated = financeActor(['competition-finance.view']);
    $inactive = LtsUser::factory()->inactive()->create();
    $competition = financeCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create(['registration_fee' => null]);
    $entry = competitionEntryDraft($competition, $category, 'Falcons U12');
    $recipientCountBefore = $recipient->notifications()->count();
    $unrelatedCountBefore = $unrelated->notifications()->count();
    $tenantNotificationCountBefore = DB::table('notifications')->count();

    app(CompetitionEntryLifecycleService::class)->submit($entry, $actor);

    expect($recipient->notifications()->count())->toBe($recipientCountBefore + 1)
        ->and($actor->notifications()->count())->toBe(0)
        ->and($unrelated->notifications()->count())->toBe($unrelatedCountBefore)
        ->and($inactive->notifications()->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe($tenantNotificationCountBefore);
});

test('ending a live match notifies results managers after transition and excludes the actor', function (): void {
    $actor = financeActor(['matches.manage', 'match-events.manage', 'results.manage']);
    $recipient = financeActor(['results.manage']);
    $competition = financeCompetitionInRegistration();
    $category = CompetitionCategory::factory()->for($competition)->create();
    $home = approvedFinanceEntry(1_000_000, $competition, $category);
    $away = competitionEntryDraft($competition, $category, 'Away U12');
    $lifecycle = app(CompetitionEntryLifecycleService::class);
    $lifecycle->submit($away);
    $lifecycle->startReview($away);
    $away = $lifecycle->approve($away, LtsUser::factory()->create());
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    $match->forceFill(['status' => CompetitionMatchStatus::Scheduled]);
    $match->authorizeLifecycleTransition();
    $match->save();
    $match->forceFill(['status' => CompetitionMatchStatus::Live, 'actual_started_at' => now()]);
    $match->authorizeLifecycleTransition();
    $match->save();
    $recipientCountBefore = $recipient->notifications()->count();
    $actorCountBefore = $actor->notifications()->count();

    $ended = app(CompetitionMatchService::class)->end($match, $actor);

    expect($ended->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($recipient->notifications()->count())->toBe($recipientCountBefore + 1)
        ->and($actor->notifications()->count())->toBe($actorCountBefore);
});

test('a rolled back settlement does not persist an invoice settled notification', function (): void {
    $actor = financeActor();
    $recipient = financeActor(['entries.manage']);
    $invoice = app(CompetitionFinanceService::class)->issueInvoice(approvedFinanceEntry(), $actor);
    $notificationsBefore = $recipient->notifications()->count();

    try {
        DB::transaction(function () use ($invoice, $actor): void {
            app(CompetitionFinanceService::class)->recordPayment($invoice, $invoice->amount, 'cash', now(), $actor);

            throw new RuntimeException('Force rollback.');
        });
    } catch (RuntimeException) {
    }

    expect($invoice->fresh()->payments()->count())->toBe(0)
        ->and($recipient->notifications()->count())->toBe($notificationsBefore);
});

test('a dotted Rupiah nominal is stored as a whole number and counted on the dashboard', function (): void {
    $actor = financeActor();
    $competition = financeCompetitionInRegistration();
    $this->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::test(CreateCompetitionExpense::class)
        ->fillForm([
            'competition_id' => $competition->getKey(),
            'description' => 'Sewa lapangan',
            'amount' => '1.250.000',
            'occurred_on' => today()->toDateString(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $dashboard = app(LtsDashboardAnalyticsQuery::class)->financialSummaryByCompetition(null, $competition->getKey());

    expect(CompetitionExpense::query()->sole()->amount)->toBe(1_250_000)
        ->and($dashboard['totals']['expenses'])->toBe(1_250_000)
        ->and($dashboard['totals']['balance'])->toBe(-1_250_000);
});

test('expense summary cards skip voided expenses and follow the table search', function (): void {
    $this->actingAs(financeActor(), 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    CompetitionExpense::factory()->create(['description' => 'Sewa lapangan', 'amount' => 400_000, 'payee' => 'Stadion Mini']);
    CompetitionExpense::factory()->create(['description' => 'Konsumsi wasit', 'amount' => 150_000, 'occurred_on' => today()->subMonths(2)]);
    CompetitionExpense::factory()->create(['description' => 'Salah input', 'amount' => 90_000, 'voided_at' => now()]);

    Livewire::test(CompetitionExpenseSummaryStats::class)
        ->assertSee(['Rp550.000', '2 pengeluaran aktif', 'Rp400.000', 'Rp90.000']);

    Livewire::test(CompetitionExpenseSummaryStats::class, ['tableSearch' => 'wasit'])
        ->assertSee(['Rp150.000', '1 pengeluaran aktif'])
        ->assertDontSee('Rp550.000');

    Livewire::test(ListCompetitionExpenses::class)
        ->searchTable('Stadion Mini')
        ->assertCanSeeTableRecords(CompetitionExpense::query()->where('payee', 'Stadion Mini')->get())
        ->assertCountTableRecords(1);
});
