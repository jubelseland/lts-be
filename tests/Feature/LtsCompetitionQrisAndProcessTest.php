<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\App\Pages\AvailableCompetitions;
use App\Filament\App\Resources\CompetitionRegistrations\Pages\ManageCompetitionRegistrations;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Pages\CompetitionStandings;
use App\Filament\Lts\Resources\CompetitionAgeGroups\CompetitionAgeGroupResource;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Filament\Lts\Resources\Competitions\Qris\CompetitionQrisResource;
use App\Filament\Lts\Resources\Competitions\Qris\Pages\ManageCompetitionQris;
use App\Filament\Lts\Resources\CompetitionTemplates\CompetitionTemplateResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource;
use App\Livewire\Lts\CompetitionEntryReviewRoster;
use App\Models\AgeClass;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\CompetitionQris;
use App\Models\CompetitionRoster;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\User;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionPaymentProofService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\TenantCompetitionRegistrationService;
use App\Support\ImageStorage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function setupSsbAdminWithTeam(string $name, int $age): array
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $role = Role::query()->updateOrCreate(
        ['tenant_id' => $tenant->getKey(), 'code' => 'admin'],
        ['name' => 'Administrator', 'is_system' => true],
    );
    $user = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'is_active' => true,
    ]);
    $user->roles()->attach($role->getKey());

    $ageClass = AgeClass::factory()->for($tenant)->create([
        'age' => $age,
        'code' => 'U' . $age,
        'name' => 'Kelompok Usia U' . $age,
        'is_active' => true,
    ]);
    $squad = Squad::factory()->for($tenant)->create([
        'age_class_id' => $ageClass->getKey(),
        'is_active' => true,
    ]);
    $tournament = Tournament::factory()->for($tenant)->create([
        'age_class_id' => $ageClass->getKey(),
    ]);
    $team = TournamentTeam::factory()->for($tenant)->create([
        'tournament_id' => $tournament->getKey(),
        'squad_id' => $squad->getKey(),
        'name' => $name . ' U' . $age,
    ]);
    $student = Student::factory()->create([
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
        'jersey_number' => '10',
        'position' => 'forward',
        'assigned_by' => $user->getKey(),
        'assigned_at' => now(),
    ]);

    return [$tenant, $user, $team];
}

test('lts superadmin manages a single automatically active static qris without nmid field', function (): void {
    Storage::fake('s3');
    app(LtsAuthorizationSynchronizer::class)->sync();

    $ltsAdmin = LtsUser::factory()->create(['is_active' => true]);
    $ltsAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $this->actingAs($ltsAdmin, 'lts')->get('/lts/competition-qris')->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ManageCompetitionQris::class)
        ->assertActionVisible('create')
        ->mountAction('create')
        ->assertFormFieldDoesNotExist('nmid')
        ->assertFormFieldDoesNotExist('is_active')
        ->fillForm([
            'name' => 'QRIS Kompetisi Resmi',
            'merchant_name' => 'Liga TopSkor Official',
            'photo_qris' => UploadedFile::fake()->image('qris-official.png', 300, 300),
            'instructions' => 'Scan QRIS lalu upload bukti.',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertActionHidden('create');

    $active = CompetitionQris::active();

    expect($active)->not->toBeNull()
        ->and($active->name)->toBe('QRIS Kompetisi Resmi')
        ->and($active->merchant_name)->toBe('Liga TopSkor Official')
        ->and($active->is_active)->toBeTrue()
        ->and(CompetitionQrisResource::canCreate())->toBeFalse()
        ->and(CompetitionQrisResource::canEdit($active))->toBeTrue();

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ManageCompetitionQris::class)
        ->callTableAction('edit', $active, data: [
            'name' => 'QRIS Kompetisi Terbaru',
            'merchant_name' => 'Liga TopSkor Nusantara',
        ])
        ->assertHasNoTableActionErrors();

    expect($active->fresh()->name)->toBe('QRIS Kompetisi Terbaru')
        ->and($active->fresh()->is_active)->toBeTrue();
});

test('ssb sees static qris when registering or paying and lts superadmin processes proof with direct terima and tolak', function (): void {
    Storage::fake('s3');
    app(LtsAuthorizationSynchronizer::class)->sync();

    $ltsAdmin = LtsUser::factory()->create(['is_active' => true]);
    $ltsAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $qrisPath = ImageStorage::storeWithVisibility(
        UploadedFile::fake()->image('qris-statis.png', 300, 300),
        'competition/qris',
        'public',
    );
    CompetitionQris::query()->create([
        'name' => 'QRIS TopSkor',
        'merchant_name' => 'Liga TopSkor Indonesia',
        'photo_qris' => $qrisPath,
        'instructions' => 'Bayar sesuai tagihan lalu unggah screenshot.',
    ]);

    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 14, 'name' => 'U14', 'is_active' => true]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => $ageGroup->getKey(),
        'registration_fee' => 250000,
    ]);
    $competition = app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);

    [$tenantA, $userA, $teamA] = setupSsbAdminWithTeam('SSB Rajawali', 14);
    [$tenantB, $userB, $teamB] = setupSsbAdminWithTeam('SSB Garuda', 14);

    // SSB A registers via AvailableCompetitions modal showing QRIS & uploads proof
    $this->actingAs($userA);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenantA);

    Livewire::test(AvailableCompetitions::class)
        ->mountAction(TestAction::make('register')->table($competition))
        ->fillForm([
            'competition_category_id' => $category->getKey(),
            'tournament_team_id' => $teamA->getKey(),
        ])
        ->assertMountedActionModalSee('Pembayaran QRIS')
        ->assertMountedActionModalSee('Liga TopSkor Indonesia')
        ->assertMountedActionModalSee('Rp 250.000')
        ->set('mountedActions.0.data.proof_file', UploadedFile::fake()->image('bukti-qris.png', 400, 400))
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $entryA = CompetitionEntry::query()
        ->where('competition_category_id', $category->getKey())
        ->where('tenant_id', $tenantA->getKey())
        ->with('invoice.payments')
        ->firstOrFail();

    expect($entryA->status)->toBe(CompetitionEntryStatus::Submitted)
        ->and($entryA->invoice->invoice_number)->toBe('INV/' . now()->format('Y/m') . '/001')
        ->and($entryA->invoice->payments)->toHaveCount(1)
        ->and($entryA->invoice->payments->first()->method)->toBe(CompetitionPaymentMethod::Qris)
        ->and($entryA->invoice->payments->first()->status)->toBe(CompetitionPaymentStatus::PendingVerification);

    $ltsNotification = $ltsAdmin->notifications()->sole();

    expect($ltsNotification->data['title'])->toBe('Pendaftaran baru menunggu peninjauan')
        ->and($ltsNotification->data['body'])->toContain($entryA->invoice->invoice_number)
        ->and($ltsNotification->data['body'])->toContain('Bukti bayar')
        ->and($ltsNotification->data['body'])->toContain('250.000');

    // SSB B registers first without proof via service, then checks submitPaymentProof modal shows QRIS
    $entryB = app(TenantCompetitionRegistrationService::class)->register($tenantB, [
        'competition_id' => $competition->getKey(),
        'competition_category_id' => $category->getKey(),
        'tournament_team_id' => $teamB->getKey(),
    ]);

    expect($entryB->invoice()->firstOrFail()->invoice_number)->toBe('INV/' . now()->format('Y/m') . '/002');

    $this->actingAs($userB);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenantB);

    Livewire::test(ManageCompetitionRegistrations::class)
        ->mountTableAction('submitPaymentProof', $entryB)
        ->assertMountedActionModalSee('Pembayaran QRIS')
        ->assertMountedActionModalSee('Liga TopSkor Indonesia')
        ->assertMountedActionModalSee('Rp 250.000');

    app(CompetitionPaymentProofService::class)->submit(
        $entryB->invoice()->firstOrFail(),
        $userB,
        UploadedFile::fake()->image('bukti-b.png', 300, 300),
        now()->toDateTimeString(),
        method: CompetitionPaymentMethod::Qris,
    );

    expect($ltsAdmin->notifications()->get()->countBy(fn ($notification): string => $notification->data['title'])->all())->toEqual([
        'Pendaftaran baru menunggu peninjauan' => 2,
        'Bukti pembayaran menunggu verifikasi' => 1,
    ]);

    // LTS Superadmin views proof directly and processes entries directly with Terima / Tolak (no Mulai tinjau!)
    $this->actingAs($ltsAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $entriesLivewire = Livewire::actingAs($ltsAdmin, 'lts')->test(ListCompetitionEntries::class);

    $entriesLivewire
        ->assertTableActionVisible('viewPaymentProof', $entryA)
        ->assertTableActionVisible('review', $entryA)
        ->assertSee('Lihat bukti pembayaran')
        ->assertSee('Proses');

    $entriesLivewire->mountTableAction('viewPaymentProof', $entryA)
        ->assertMountedActionModalSee('QRIS')
        ->assertMountedActionModalSee('Rp250.000')
        ->assertMountedActionModalSee('Unduh lampiran');

    // Re-mount clean livewire to test Proses modal -> Terima directly from Submitted status
    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($entryA))
        ->assertMountedActionModalSee('Terima')
        ->assertMountedActionModalSee('Tolak')
        ->assertMountedActionModalDontSee('Mulai tinjau')
        ->assertMountedActionModalDontSee('Tarik pendaftaran')
        ->callAction('accept')
        ->assertHasNoActionErrors();

    $entryA->refresh();
    $paymentA = CompetitionPayment::query()->where('competition_invoice_id', $entryA->invoice->getKey())->firstOrFail();

    expect($entryA->status)->toBe(CompetitionEntryStatus::Approved)
        ->and($entryA->review_started_at)->not->toBeNull()
        ->and($entryA->reviewed_at)->not->toBeNull()
        ->and($paymentA->status)->toBe(CompetitionPaymentStatus::Verified);

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($entryA))
        ->assertMountedActionModalSee('Tarik pendaftaran');

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertTableActionHasLabel('review', 'Tinjau', $entryA)
        ->assertTableActionHasLabel('review', 'Proses', $entryB);

    // Test Tolak directly from Submitted status on Entry B
    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountAction(TestAction::make('review')->table($entryB))
        ->callAction('reject', ['reason' => 'Bukti QRIS buram.'])
        ->assertHasNoActionErrors();

    $entryB->refresh();
    $paymentB = CompetitionPayment::query()->where('competition_invoice_id', $entryB->invoice->getKey())->firstOrFail();

    expect($entryB->status)->toBe(CompetitionEntryStatus::Rejected)
        ->and($entryB->rejection_reason)->toBe('Bukti QRIS buram.')
        ->and($paymentB->status)->toBe(CompetitionPaymentStatus::Rejected)
        ->and($entryB->invoice->fresh()->cancelled_at)->not->toBeNull();
});

test('entries table shows searchable invoice numbers, renders icon-only actions with tooltips, and uses Indonesian roster pagination', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $ltsAdmin = LtsUser::factory()->create();
    $ltsAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $tenantA = Tenant::factory()->create(['name' => 'SSB Elang Biru', 'status' => 'active']);
    $teamA = TournamentTeam::factory()->create(['tenant_id' => $tenantA->getKey(), 'name' => 'Elang U12']);
    $tenantB = Tenant::factory()->create(['name' => 'SSB Rajawali', 'status' => 'active']);
    $teamB = TournamentTeam::factory()->create(['tenant_id' => $tenantB->getKey(), 'name' => 'Rajawali U12']);

    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'name' => 'Liga Invoice Test']);
    $category = CompetitionCategory::factory()->create(['competition_id' => $competition->getKey()]);

    $entryA = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenantA->getKey(),
        'tournament_team_id' => $teamA->getKey(),
    ]);
    $entryA->authorizeLifecycleTransition();
    $entryA->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()])->save();
    $invoiceA = CompetitionInvoice::create([
        'competition_entry_id' => $entryA->getKey(),
        'invoice_number' => 'INV/2026/12/777',
        'amount' => 250000,
        'issued_at' => now(),
    ]);

    $entryB = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenantB->getKey(),
        'tournament_team_id' => $teamB->getKey(),
    ]);
    $entryB->authorizeLifecycleTransition();
    $entryB->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()])->save();
    $entryB->authorizeLifecycleTransition();
    $entryB->forceFill(['status' => CompetitionEntryStatus::Approved, 'reviewed_at' => now()])->save();
    $invoiceB = CompetitionInvoice::create([
        'competition_entry_id' => $entryB->getKey(),
        'invoice_number' => 'INV/2026/12/888',
        'amount' => 250000,
        'issued_at' => now(),
    ]);

    foreach (range(1, 12) as $index) {
        CompetitionRoster::factory()->create([
            'competition_entry_id' => $entryA->getKey(),
            'jersey_number' => $index,
        ]);
    }

    $this->actingAs($ltsAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertTableColumnExists('invoice.invoice_number')
        ->assertCanSeeTableRecords([$entryA, $entryB])
        ->assertSee($invoiceA->invoice_number)
        ->assertSee($invoiceB->invoice_number)
        ->searchTable(strtolower($invoiceA->invoice_number))
        ->assertCanSeeTableRecords([$entryA])
        ->assertCanNotSeeTableRecords([$entryB])
        ->searchTable('Rajawali U12')
        ->assertCanSeeTableRecords([$entryB])
        ->assertCanNotSeeTableRecords([$entryA]);

    $table = $component->instance()->getTable();
    $proofAction = $table->getAction('viewPaymentProof')->record($entryA);

    expect($proofAction->isIconButton())->toBeTrue()
        ->and($proofAction->getTooltip())->toContain('bukti pembayaran');

    $processAction = $table->getAction('review')->record($entryA);

    expect($processAction->isIconButton())->toBeTrue()
        ->and($processAction->getTooltip())->toContain('Proses pendaftaran');

    $reviewAction = $table->getAction('review')->record($entryB);

    expect($reviewAction->isIconButton())->toBeTrue()
        ->and($reviewAction->getTooltip())->toContain('Tinjau pendaftaran');

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(CompetitionEntryReviewRoster::class, ['entryId' => $entryA->getKey()])
        ->assertSee('Total 12 siswa')
        ->assertSee('Sebelumnya')
        ->assertSee('Berikutnya')
        ->assertDontSee('pagination.previous')
        ->assertDontSee('pagination.next');
});

test('entries page merges registration and invoice workflows into a single navigation item without locking out finance admin', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $competitionAdmin = LtsUser::factory()->create();
    $competitionAdmin->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));

    $financeAdmin = LtsUser::factory()->create();
    $financeAdmin->roles()->attach(LtsRole::query()->where('key', 'finance-admin')->value('id'));

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    expect(CompetitionEntryResource::getNavigationLabel())->toBe('Pendaftaran & Tagihan')
        ->and(CompetitionEntryResource::getNavigationGroup())->toBe('Keuangan Kompetisi')
        ->and(CompetitionEntryResource::getNavigationSort())->toBe(2)
        ->and(CompetitionEntryResource::shouldRegisterNavigation())->toBeTrue()
        ->and(CompetitionInvoiceResource::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs($competitionAdmin, 'lts');
    expect(CompetitionEntryResource::shouldRegisterNavigation())->toBeTrue()
        ->and(CompetitionInvoiceResource::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs($financeAdmin, 'lts');
    expect(CompetitionEntryResource::shouldRegisterNavigation())->toBeFalse()
        ->and(CompetitionInvoiceResource::shouldRegisterNavigation())->toBeTrue();

    $tenant = Tenant::factory()->create(['name' => 'SSB Nusantara', 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => 'Nusantara U12']);
    $competition = Competition::factory()->create(['type' => CompetitionType::League, 'name' => 'Liga Gabungan']);
    $category = CompetitionCategory::factory()->create([
        'competition_id' => $competition->getKey(),
        'registration_fee' => 350000,
    ]);

    $entryWithoutInvoice = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]);
    $entryWithoutInvoice->authorizeLifecycleTransition();
    $entryWithoutInvoice->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()])->save();
    $entryWithoutInvoice->authorizeLifecycleTransition();
    $entryWithoutInvoice->forceFill(['status' => CompetitionEntryStatus::Approved, 'reviewed_at' => now()])->save();

    Livewire::actingAs($competitionAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertActionHidden('createInvoice')
        ->assertTableColumnHidden('invoice.amount');

    $this->actingAs($superAdmin, 'lts');

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertActionVisible('createInvoice')
        ->assertTableColumnVisible('invoice.amount')
        ->assertTableActionHidden('recordPayment', $entryWithoutInvoice)
        ->assertTableActionHidden('cancelInvoice', $entryWithoutInvoice)
        ->assertTableActionHidden('viewInvoice', $entryWithoutInvoice)
        ->callAction('createInvoice', [
            'competition_id' => $competition->getKey(),
            'competition_category_id' => $category->getKey(),
            'competition_entry_id' => $entryWithoutInvoice->getKey(),
            'amount' => 350000,
            'notes' => 'Tagihan dari halaman terpadu',
        ])
        ->assertHasNoActionErrors();

    $invoice = CompetitionInvoice::query()
        ->where('competition_entry_id', $entryWithoutInvoice->getKey())
        ->firstOrFail();

    $entryWithoutInvoice->refresh();

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertTableActionVisible('recordPayment', $entryWithoutInvoice)
        ->assertTableActionVisible('cancelInvoice', $entryWithoutInvoice)
        ->assertTableActionVisible('viewInvoice', $entryWithoutInvoice)
        ->callTableAction('recordPayment', $entryWithoutInvoice, [
            'amount' => 150000,
            'method' => CompetitionPaymentMethod::BankTransfer->value,
            'paid_at' => now()->toDateTimeString(),
            'reference' => 'TF-UNIFIED-01',
        ])
        ->assertHasNoTableActionErrors()
        ->assertSee('Rp350.000')
        ->assertSee('Rp150.000')
        ->assertSee('Rp200.000');

    expect($invoice->payments()->where('reference', 'TF-UNIFIED-01')->exists())->toBeTrue();

    // Pending payment proof uploaded for the remaining balance on an already-Approved entry
    $pendingProof = CompetitionPayment::create([
        'competition_invoice_id' => $invoice->getKey(),
        'amount' => 200000,
        'method' => CompetitionPaymentMethod::Qris,
        'status' => CompetitionPaymentStatus::PendingVerification,
        'paid_at' => now(),
        'proof_path' => 'competition-payment-proofs/pending.png',
        'proof_original_name' => 'pending.png',
    ]);

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertTableActionVisible('verifyPaymentProof', $entryWithoutInvoice)
        ->assertTableActionVisible('rejectPaymentProof', $entryWithoutInvoice)
        ->assertTableActionHidden('recordPayment', $entryWithoutInvoice)
        ->assertTableActionHidden('cancelInvoice', $entryWithoutInvoice)
        ->callTableAction('verifyPaymentProof', $entryWithoutInvoice)
        ->assertHasNoTableActionErrors()
        ->assertSee('Lunas');

    expect($pendingProof->fresh()->status)->toBe(CompetitionPaymentStatus::Verified);

    // Unpaid invoice without active payments can be cancelled directly from the unified table
    $teamTwo = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => 'Nusantara B U12']);
    $cancellableEntry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $teamTwo->getKey(),
    ]);
    $cancellableEntry->authorizeLifecycleTransition();
    $cancellableEntry->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()->addMinute()])->save();
    $cancellableEntry->authorizeLifecycleTransition();
    $cancellableEntry->forceFill(['status' => CompetitionEntryStatus::Approved, 'reviewed_at' => now()->addMinute()])->save();
    $cancellableInvoice = CompetitionInvoice::create([
        'competition_entry_id' => $cancellableEntry->getKey(),
        'invoice_number' => 'INV/2026/12/CANCEL1',
        'amount' => 350000,
        'issued_at' => now(),
    ]);

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertCanSeeTableRecords([$cancellableEntry, $entryWithoutInvoice], inOrder: true)
        ->assertTableActionVisible('cancelInvoice', $cancellableEntry)
        ->callTableAction('cancelInvoice', $cancellableEntry, ['reason' => 'Diterbitkan ganda'])
        ->assertHasNoTableActionErrors();

    expect($cancellableInvoice->fresh()->cancelled_at)->not->toBeNull();

    // Direct invoice route stays accessible for superadmin as well
    $this->actingAs($superAdmin, 'lts')->get('/lts/entries')->assertOk();
    $this->actingAs($superAdmin, 'lts')->get("/lts/finance/invoices/competition-invoices/{$invoice->getKey()}")->assertOk();
});

test('a manual payment above the outstanding balance is explained instead of doing nothing', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $tenant = Tenant::factory()->create(['status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey()]);
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->create(['competition_id' => $competition->getKey(), 'registration_fee' => 350000]);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
    ]);
    $entry->authorizeLifecycleTransition();
    $entry->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()])->save();
    $entry->authorizeLifecycleTransition();
    $entry->forceFill(['status' => CompetitionEntryStatus::Approved, 'reviewed_at' => now()])->save();
    $invoice = CompetitionInvoice::create([
        'competition_entry_id' => $entry->getKey(),
        'invoice_number' => 'INV/2026/12/OVER1',
        'amount' => 350000,
        'issued_at' => now(),
    ]);

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->callTableAction('recordPayment', $entry->refresh(), [
            'amount' => 500000,
            'method' => CompetitionPaymentMethod::BankTransfer->value,
            'paid_at' => now()->toDateTimeString(),
        ])
        ->assertNotified('Pembayaran tidak dapat diproses');

    expect($invoice->payments()->count())->toBe(0);
});

test('finance admin retains invoice route access while /lts/entries remains forbidden', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $financeAdmin = LtsUser::factory()->create();
    $financeAdmin->roles()->attach(LtsRole::query()->where('key', 'finance-admin')->value('id'));

    $this->actingAs($financeAdmin, 'lts')->get('/lts/entries')->assertForbidden();
    $this->actingAs($financeAdmin, 'lts')->get('/lts/finance/invoices/competition-invoices')->assertOk();
});

test('entries table places filters at the top with auto-apply, renames tenant filter to SSB, and updates summary cards with active filters', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $tenantA = Tenant::factory()->create(['name' => 'SSB Garuda Sakti', 'status' => 'active']);
    $teamA = TournamentTeam::factory()->create(['tenant_id' => $tenantA->getKey(), 'name' => 'Garuda Sakti U12']);
    $tenantB = Tenant::factory()->create(['name' => 'SSB Rajawali Merah', 'status' => 'active']);
    $teamB = TournamentTeam::factory()->create(['tenant_id' => $tenantB->getKey(), 'name' => 'Rajawali Merah U12']);

    $competitionA = Competition::factory()->create(['type' => CompetitionType::League, 'name' => 'Liga Filter A']);
    $categoryA = CompetitionCategory::factory()->create(['competition_id' => $competitionA->getKey(), 'registration_fee' => 400000]);
    $competitionB = Competition::factory()->create(['type' => CompetitionType::League, 'name' => 'Liga Filter B']);
    $categoryB = CompetitionCategory::factory()->create(['competition_id' => $competitionB->getKey(), 'registration_fee' => 700000]);

    $entryA = CompetitionEntry::factory()->create([
        'competition_category_id' => $categoryA->getKey(),
        'tenant_id' => $tenantA->getKey(),
        'tournament_team_id' => $teamA->getKey(),
    ]);
    $entryA->authorizeLifecycleTransition();
    $entryA->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()])->save();
    CompetitionInvoice::create([
        'competition_entry_id' => $entryA->getKey(),
        'invoice_number' => 'INV/2026/12/FA01',
        'amount' => 400000,
        'issued_at' => now(),
    ]);

    $entryB = CompetitionEntry::factory()->create([
        'competition_category_id' => $categoryB->getKey(),
        'tenant_id' => $tenantB->getKey(),
        'tournament_team_id' => $teamB->getKey(),
    ]);
    $entryB->authorizeLifecycleTransition();
    $entryB->forceFill(['status' => CompetitionEntryStatus::Submitted, 'submitted_at' => now()->subHour()])->save();
    $entryB->authorizeLifecycleTransition();
    $entryB->forceFill(['status' => CompetitionEntryStatus::Approved, 'reviewed_at' => now()->subHour()])->save();
    CompetitionInvoice::create([
        'competition_entry_id' => $entryB->getKey(),
        'invoice_number' => 'INV/2026/12/FB01',
        'amount' => 700000,
        'issued_at' => now(),
    ]);

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::actingAs($superAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->assertDontSee('Terapkan filter')
        ->assertSee('SSB')
        ->assertSee('Ringkasan pendaftaran')
        ->assertSee('Rp1.100.000');

    $html = $component->html();
    expect(mb_strpos($html, 'Filter'))->toBeLessThan(mb_strpos($html, 'Ringkasan pendaftaran'))
        ->and(mb_strpos($html, 'Ringkasan pendaftaran'))->toBeLessThan(mb_strpos($html, '<table'));

    $table = $component->instance()->getTable();
    expect($table->hasDeferredFilters())->toBeFalse()
        ->and($table->getFilter('tenant')?->getLabel())->toBe('SSB');

    // Filtering by tenant A updates both entry stats and invoice stats dynamically
    $component
        ->set('tableFilters.tenant.value', $tenantA->getKey())
        ->assertCanSeeTableRecords([$entryA])
        ->assertCanNotSeeTableRecords([$entryB])
        ->assertSee('Rp400.000')
        ->assertDontSee('Rp1.100.000');
});

test('LTS sidebar splits competition items across Master Data Kompetisi, Kompetisi, and Keuangan Kompetisi', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $superAdmin = LtsUser::factory()->create();
    $superAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    expect(CompetitionResource::getNavigationGroup())->toBe('Master Data Kompetisi')
        ->and(CompetitionResource::getNavigationSort())->toBe(1)
        ->and(CompetitionAgeGroupResource::getNavigationGroup())->toBe('Master Data Kompetisi')
        ->and(CompetitionAgeGroupResource::getNavigationSort())->toBe(2)
        ->and(CompetitionTemplateResource::getNavigationGroup())->toBe('Master Data Kompetisi')
        ->and(CompetitionTemplateResource::getNavigationSort())->toBe(3)
        ->and(CompetitionRosterResource::getNavigationGroup())->toBe('Master Data Kompetisi')
        ->and(CompetitionRosterResource::getNavigationSort())->toBe(4)
        ->and(CompetitionBracket::getNavigationGroup())->toBe('Kompetisi')
        ->and(CompetitionBracket::getNavigationSort())->toBe(1)
        ->and(CompetitionLeague::getNavigationGroup())->toBe('Kompetisi')
        ->and(CompetitionLeague::getNavigationSort())->toBe(2)
        ->and(CompetitionStandings::getNavigationGroup())->toBe('Kompetisi')
        ->and(CompetitionStandings::getNavigationSort())->toBe(3)
        ->and(CompetitionMatchResource::getNavigationGroup())->toBe('Kompetisi')
        ->and(CompetitionMatchResource::getNavigationSort())->toBe(4)
        ->and(CompetitionEntryResource::getNavigationGroup())->toBe('Keuangan Kompetisi')
        ->and(CompetitionQrisResource::getNavigationGroup())->toBe('Keuangan Kompetisi')
        ->and(CompetitionQrisResource::getNavigationSort())->toBe(4);

    $this->actingAs($superAdmin, 'lts')
        ->get('/lts/entries')
        ->assertOk()
        ->assertSee('Master Data Kompetisi')
        ->assertSee('Kompetisi')
        ->assertSee('Keuangan Kompetisi');
});
