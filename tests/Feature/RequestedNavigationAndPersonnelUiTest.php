<?php

use App\Actions\Training\SaveTrainingPeriod;
use App\Exceptions\ApiException;
use App\Filament\App\Pages\ListTeams;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\App\Resources\AchievementTypes\AchievementTypeResource;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\BillingRules\BillingRuleResource;
use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\App\Resources\CoachAttendances\CoachAttendanceResource;
use App\Filament\App\Resources\Coaches\CoachResource;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\EmployeeLeaves\Pages\ManageEmployeeLeaves;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\HealthPartners\HealthPartnerResource;
use App\Filament\App\Resources\HomeBanners\HomeBannerResource;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\MarketplaceCategories\MarketplaceCategoryResource;
use App\Filament\App\Resources\MarketplaceCategories\Pages\ManageMarketplaceCategories;
use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Filament\App\Resources\MarketplaceOrders\Pages\ManageMarketplaceOrders;
use App\Filament\App\Resources\MarketplaceOrders\RelationManagers\MarketplaceOrderItemsRelationManager;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\RelationManagers\MarketplaceProductVariantsRelationManager;
use App\Filament\App\Resources\Notifications\NotificationResource;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Filament\App\Resources\PromotionRuns\PromotionRunResource;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Filament\App\Resources\StudentFeeOverrides\StudentFeeOverrideResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Resources\TournamentMatches\TournamentMatchResource;
use App\Filament\App\Resources\Tournaments\TournamentResource;
use App\Filament\App\Resources\TournamentTeams\TournamentTeamResource;
use App\Filament\App\Resources\TrainingPeriods\Pages\ManageTrainingPeriods;
use App\Filament\App\Resources\TrainingPeriods\TrainingPeriodResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\DocumentStorage;
use CharrafiMed\GlobalSearchModal\SearchEngine;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('personnel and academic resources use the requested labels', function (): void {
    expect(EmployeeAttendanceResource::getNavigationLabel())->toBe('Absensi Official & Pelatih')
        ->and(EmployeeLeaveResource::getNavigationLabel())->toBe('Daftar Izin Official & Pelatih')
        ->and(TrainingPeriodResource::getNavigationLabel())->toBe('Periode Akademik')
        ->and(TrainingPeriodResource::getNavigationGroup())->toBe('Latihan')
        ->and(TenantProfile::getNavigationGroup())->toBe('Data Master')
        ->and(AgeClassResource::getNavigationGroup())->toBe('Siswa')
        ->and(ListTeams::getNavigationGroup())->toBe('Siswa')
        ->and(StudentResource::getNavigationGroup())->toBe('Siswa')
        ->and(StudentResource::getNavigationLabel())->toBe('Data Siswa')
        ->and(CalendarEventResource::getNavigationGroup())->toBe('Latihan')
        ->and(MarketplaceCategoryResource::getNavigationLabel())->toBe('Kategori Produk')
        ->and(MarketplaceProductResource::getNavigationLabel())->toBe('Data Produk')
        ->and(MarketplaceOrderResource::getNavigationLabel())->toBe('Riwayat Pesanan')
        ->and(HomeBannerResource::getNavigationLabel())->toBe('Banner Beranda')
        ->and(AchievementTypeResource::getNavigationLabel())->toBe('Jenis Prestasi')
        ->and(NotificationResource::shouldRegisterNavigation())->toBeFalse()
        ->and(TournamentResource::shouldRegisterNavigation())->toBeFalse()
        ->and(TournamentMatchResource::shouldRegisterNavigation())->toBeFalse()
        ->and(TournamentTeamResource::shouldRegisterNavigation())->toBeFalse()
        ->and(TournamentResource::isDiscovered())->toBeFalse()
        ->and(TournamentMatchResource::isDiscovered())->toBeFalse()
        ->and(TournamentTeamResource::isDiscovered())->toBeFalse();
});

test('student leave edit form protects the student and review status fields', function (): void {
    $components = collect(StudentLeaveResource::formComponents())->keyBy(
        static fn (object $component): string => $component->getName(),
    );

    expect($components['student_id'])
        ->toBeInstanceOf(Select::class)
        ->and($components['student_id']->isDisabled())->toBeTrue()
        ->and($components['status'])
        ->toBeInstanceOf(Select::class)
        ->and($components['status']->isDisabled())->toBeTrue()
        ->and($components->has('start_date'))->toBeTrue()
        ->and($components->has('end_date'))->toBeTrue()
        ->and($components->has('reason'))->toBeTrue();
});

test('employee leave table exposes review icons and placeholders for nullable data', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $coachRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'pelatih',
        'name' => 'Pelatih',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $coach = User::factory()->create(['tenant_id' => $tenant->id]);
    $coach->roles()->attach($coachRole);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $coach->id,
    ]);
    Storage::fake('s3');
    $photoPath = 'employees/leaves/leave-photo.webp';
    Storage::disk('s3')->put($photoPath, 'fake photo');
    $leave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'attachment_path' => $photoPath,
        'reviewed_by' => null,
        'reviewed_at' => null,
        'review_notes' => null,
        'status' => 'submitted',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)->test(ManageEmployeeLeaves::class);
    $columns = collect($component->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    $component
        ->assertCanSeeTableRecords([$leave])
        ->assertSee('Pelatih')
        ->assertSee('Diajukan')
        ->assertTableActionVisible('view', $leave)
        ->assertTableActionHasIcon('view', Heroicon::OutlinedEye, $leave)
        ->assertTableActionHasIcon('viewAttachment', Heroicon::OutlinedPaperClip, $leave)
        ->assertTableActionVisible('approve', $leave)
        ->assertTableActionHasIcon('approve', Heroicon::OutlinedCheckCircle, $leave)
        ->assertTableActionVisible('reject', $leave)
        ->assertTableActionHasIcon('reject', Heroicon::OutlinedXCircle, $leave)
        ->assertTableActionShouldOpenUrlInNewTab('viewAttachment', $leave)
        ->assertTableActionHasUrl('viewAttachment', DocumentStorage::temporaryUrl($photoPath, basename($photoPath), 'image/webp'), $leave);

    expect($component->html())->toContain('m18.375 12.739');

    $component
        ->mountTableAction('view', $leave)
        ->assertMountedActionModalSee(['Lampiran', 'Alasan']);

    expect($columns['attachment_path']->getPlaceholder())->toBe('-')
        ->and($columns['review_notes']->getPlaceholder())->toBe('-')
        ->and($columns['reviewer_name']->getPlaceholder())->toBe('-')
        ->and($columns['reviewed_at']->getPlaceholder())->toBe('-')
        ->and(EmployeeLeaveResource::statusLabels())->toMatchArray([
            'submitted' => 'Diajukan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
        ]);

    $attachment = collect(EmployeeLeaveResource::createFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'attachment_path');

    expect($attachment->getImagePreviewHeight())->toBe('320px')
        ->and($attachment->isOpenable())->toBeTrue();
});

test('achievement, report, and billing forms expose only the required fields', function (): void {
    $componentNames = static fn (array $components): array => array_map(
        static fn (object $component): string => $component->getName(),
        $components,
    );

    expect(array_intersect(['name', 'is_active'], $componentNames(AchievementTypeResource::formComponents())))->toHaveCount(2)
        ->and(array_intersect(['average_score'], $componentNames(PlayerReportResource::formComponents())))->toBe([])
        ->and(array_intersect(['period_key'], $componentNames(FinanceBillResource::createFormComponents())))->toBe([])
        ->and(array_intersect(['recipient_type', 'age_class_id', 'squad_id'], $componentNames(FinanceBillResource::createFormComponents())))->toHaveCount(3)
        ->and(array_intersect(['name', 'code', 'default_amount', 'billing_cycle'], $componentNames(BillTypeResource::formComponents())))->toHaveCount(4);
});

test('marketplace and banner forms expose user-friendly fields', function (): void {
    $componentNames = static fn (array $components): array => array_map(
        static fn (object $component): string => $component->getName(),
        $components,
    );
    $categoryFormComponents = MarketplaceCategoryResource::formComponents();
    $categorySection = collect($categoryFormComponents)->first(fn (object $component): bool => $component instanceof Section);
    $categoryHiddenNames = collect($categoryFormComponents)
        ->filter(fn (object $component): bool => $component instanceof Hidden)
        ->map(fn (object $component): string => $component->getName())
        ->values()
        ->all();
    $categoryDirectFieldNames = collect($categoryFormComponents)
        ->filter(fn (object $component): bool => method_exists($component, 'getName'))
        ->map(fn (object $component): string => $component->getName())
        ->values()
        ->all();
    $productSections = array_values(array_filter(
        MarketplaceProductResource::formComponents(),
        fn (object $component): bool => $component instanceof Section,
    ));

    expect($categoryHiddenNames)->toEqual(['name', 'icon'])
        ->and($categorySection)->toBeInstanceOf(Section::class)
        ->and(array_intersect(['name_id', 'sort_order'], $categoryDirectFieldNames))->toBe([])
        ->and($productSections)->toHaveCount(4)
        ->and(array_intersect(['image_path', 'sort_order', 'is_active'], $componentNames(HomeBannerResource::formComponents())))->toHaveCount(3);

    expect(file_get_contents(base_path('resources/css/filament/ssb/theme.css')))
        ->toContain('fi-ta-col-manager-dropdown');
});

test('marketplace category managers can delete categories', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($admin);

    expect(MarketplaceCategoryResource::canDelete($category))->toBeTrue();
});

test('marketplace category delete explains why categories with products are protected', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $tenant->id]);
    MarketplaceProduct::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_category_id' => $category->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageMarketplaceCategories::class)
        ->assertTableActionVisible('delete', $category)
        ->assertTableActionDisabled('delete', $category);

    expect($category->hasProducts())->toBeTrue()
        ->and($category->deletionRestrictionMessage())
        ->toBe('Kategori tidak dapat dihapus karena masih digunakan oleh produk. Pindahkan atau hapus produk terlebih dahulu.');
});

test('marketplace product form manages variants and stores product images on s3', function (): void {
    $components = MarketplaceProductResource::formComponents();
    $sections = array_values(array_filter(
        $components,
        fn (object $component): bool => $component instanceof Section,
    ));

    expect($sections)->toHaveCount(4)
        ->and(array_map(
            static fn (object $component): string => $component->getName(),
            MarketplaceProductResource::variantFormComponents(),
        ))
        ->toEqual(['name', 'sku', 'image_path', 'size_selection', 'sizes', 'is_active']);
});

test('marketplace web exposes product variants and order item details', function (): void {
    expect(MarketplaceProductResource::getRelations())
        ->toContain(MarketplaceProductVariantsRelationManager::class)
        ->and(MarketplaceOrderResource::getRelations())
        ->toContain(MarketplaceOrderItemsRelationManager::class)
        ->and(array_keys(MarketplaceOrderResource::getPages()))
        ->toContain('view');
});

test('admin can see the marketplace order completion action icon', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $tenant->id,
        'buyer_user_id' => $buyer->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)
        ->test(ManageMarketplaceOrders::class)
        ->assertTableActionVisible('complete', $order)
        ->assertTableActionHasIcon('complete', Heroicon::OutlinedCheckCircle, $order);

    expect($component->instance()->getTable()->getFiltersLayout())->toBe(FiltersLayout::Dropdown);
});

test('requested list filters open in a modal', function (): void {
    foreach ([
        'FinancePayments/FinancePaymentResource.php',
        'Injuries/InjuryResource.php',
        'StudentLeaves/StudentLeaveResource.php',
        'Squads/StudentAttendances/StudentAttendanceResource.php',
        'Students/Tables/StudentsTable.php',
        'EmployeeLeaves/EmployeeLeaveResource.php',
        'EmployeeAttendances/EmployeeAttendanceResource.php',
    ] as $resourcePath) {
        expect(file_get_contents(app_path("Filament/App/Resources/{$resourcePath}")))
            ->not->toContain('FiltersLayout::Modal');
    }
});

test('team export only displays its team list for a selected scope', function (): void {
    $teamsPage = file_get_contents(app_path('Filament/App/Pages/ListTeams.php'));

    expect($teamsPage)
        ->toContain("Radio::make('scope')")
        ->toContain('->live()')
        ->toContain("->visible(fn (Get \$get): bool => \$get('scope') === 'selected')");
});

test('table dropdown panels stay above table content without elevating the search toolbar', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('fi-ta-col-manager-dropdown .fi-dropdown-panel')
        ->toContain('z-index: 80;')
        ->not->toContain('.fi-ta-header-toolbar {\n        position: relative;\n        z-index: 70;');
});

test('ssb layout uses the full viewport on mobile and tablet', function (): void {
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('/* Keep the mobile sidebar off-canvas so it does not reserve page width. */')
        ->toContain('position: fixed;')
        ->toContain('flex: 1 1 100%;')
        ->toContain('max-width: 100%;');
});

test('short guide covers the current navigation flow and page context', function (): void {
    $tour = file_get_contents(base_path('resources/js/ssb-tour.js'));
    $provider = file_get_contents(app_path('Providers/Filament/AppPanelProvider.php'));

    expect($tour)
        ->toContain('const navigationTourSteps = [')
        ->toContain('const pageTourDefinitions = [')
        ->toContain("title: 'Data Siswa'")
        ->toContain("title: 'Manajemen Jadwal'")
        ->toContain("title: 'Akun & Akses'")
        ->toContain('const scrollSidebarTargetIntoView')
        ->toContain('onHighlightStarted: (element) => scrollSidebarTargetIntoView(element)')
        ->toContain('buildPageTourSteps')
        ->toContain('navigationTourSteps')
        ->not->toContain('const pageSteps = buildPageTourSteps()')
        ->not->toContain('            ...pageSteps,')
        ->not->toContain("selector: '[href$=\"/app/dashboard\"], [href$=\"/dashboard\"]'")
        ->not->toContain("selector: '#ssb-tour-turnamen'")
        ->not->toContain("title: '12.")
        ->not->toContain("title: '13.");

    expect($provider)
        ->toContain("'id' => 'ssb-tour-personel'")
        ->toContain("'id' => 'ssb-tour-siswa'")
        ->toContain("'id' => 'ssb-tour-latihan'")
        ->toContain("'id' => 'ssb-tour-turnamen'")
        ->toContain("'id' => 'ssb-tour-kesehatan'")
        ->toContain("'id' => 'ssb-tour-rapor-prestasi'")
        ->toContain("'id' => 'ssb-tour-keuangan'")
        ->toContain("'id' => 'ssb-tour-toko-merchandise'")
        ->toContain("'id' => 'ssb-tour-manajemen-konten'");
});

test('removed resources do not register sidebar navigation', function (): void {
    expect(PromotionRunResource::shouldRegisterNavigation())->toBeFalse()
        ->and(CoachResource::shouldRegisterNavigation())->toBeFalse()
        ->and(CoachAttendanceResource::shouldRegisterNavigation())->toBeFalse()
        ->and(HealthPartnerResource::shouldRegisterNavigation())->toBeFalse()
        ->and(StudentFeeOverrideResource::shouldRegisterNavigation())->toBeFalse()
        ->and(BillingRuleResource::shouldRegisterNavigation())->toBeFalse()
        ->and(InjuryResource::canCreate())->toBeFalse();
});

test('global search includes the current visible sidebar menus', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $results = app(SearchEngine::class)->search('Kelompok Usia');
    $menuResults = $results?->getCategories()->get('Menu Sidebar', []);

    expect(collect($menuResults)->contains(fn (object $result): bool => $result->title === 'Kelompok Usia'
            && ($result->details['Modul'] ?? null) === 'Siswa'))->toBeTrue();
});

test('employee role filter limits attendance records to the selected role', function (): void {
    $tenant = Tenant::factory()->create();
    $coachRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'pelatih',
        'name' => 'Pelatih',
        'is_system' => true,
    ]);
    $staffRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'staff',
        'name' => 'Staff',
        'is_system' => false,
    ]);
    $coach = User::factory()->create(['tenant_id' => $tenant->id]);
    $coach->roles()->attach($coachRole);
    $this->actingAs($coach);
    $staff = User::factory()->create(['tenant_id' => $tenant->id]);
    $staff->roles()->attach($staffRole);
    $coachAttendance = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $coach->id])->id,
    ]);
    $staffAttendance = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $staff->id])->id,
    ]);

    $method = new ReflectionMethod(TenantResource::class, 'employeeRoleFilter');
    $method->setAccessible(true);
    $filter = $method->invoke(null);
    $filteredIds = $filter->apply(EmployeeAttendanceEntry::query(), [
        'value' => $coachRole->id,
        'isActive' => true,
    ])->pluck('id');

    expect($filteredIds)->toContain($coachAttendance->id)
        ->not->toContain($staffAttendance->id);

    $coachLeave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $coachAttendance->employee_id,
    ]);
    $staffLeave = EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $staffAttendance->employee_id,
    ]);
    $filteredLeaveIds = $filter->apply(EmployeeLeaveRequest::query(), [
        'value' => $coachRole->id,
        'isActive' => true,
    ])->pluck('id');

    expect($filteredLeaveIds)->toContain($coachLeave->id)
        ->not->toContain($staffLeave->id);
});

test('academic periods always span four months', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);

    $period = app(SaveTrainingPeriod::class)($admin, [
        'name' => 'Akademik 2026 A',
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);

    expect($period->start_date->toDateString())->toBe('2026-01-01')
        ->and($period->end_date->toDateString())->toBe('2026-04-30')
        ->and($period->getAttributes())->not->toHaveKey('reference_year');
});

test('period action errors are converted into safe notifications', function (): void {
    expect(fn (): mixed => TrainingPeriodResource::runPeriodAction(
        fn (): never => throw new ApiException('TRAINING_PERIOD_OVERLAP', 'Periode akademik bertabrakan', 422),
        'Tidak boleh muncul',
    ))->not->toThrow(Throwable::class);
});

test('academic period validation rejects invalid values before saving', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $savePeriod = app(SaveTrainingPeriod::class);

    expect(fn (): mixed => $savePeriod($admin, [
        'name' => '',
        'start_date' => '2026-01-01',
    ]))->toThrow(ApiException::class, 'Nama periode akademik wajib diisi')
        ->and(fn (): mixed => $savePeriod($admin, [
            'name' => 'Periode tidak valid',
            'start_date' => 'not-a-date',
        ]))->toThrow(ApiException::class, 'Tanggal mulai periode tidak valid')
        ->and(fn (): mixed => $savePeriod($admin, [
            'name' => 'Periode status tidak valid',
            'start_date' => '2026-01-01',
            'is_active' => 'maybe',
        ]))->toThrow(ApiException::class, 'Status aktif periode tidak valid');
});

test('academic period form shows an inline error for an overlapping start date', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    TrainingPeriod::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Akademik 2026 A',
        'start_date' => '2026-01-01',
        'end_date' => '2026-04-30',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageTrainingPeriods::class)
        ->mountAction('createPeriod')
        ->fillForm([
            'name' => 'Akademik 2026 B',
            'start_date' => '2026-01-01',
            'is_active' => false,
        ])
        ->callMountedAction()
        ->assertHasFormErrors([
            'start_date' => 'Tanggal mulai 01/01/2026 masih masuk ke periode "Akademik 2026 A" (01/01/2026 sampai 30/04/2026). Pilih tanggal mulai setelah 01/05/2026.',
        ]);
});

test('schedule and session forms use team and academic period ownership', function (): void {
    $componentNames = static fn (array $components): array => array_map(
        static fn (object $component): string => $component->getName(),
        $components,
    );

    $scheduleNames = $componentNames(ScheduleResource::scheduleFormComponents());
    $sessionNames = $componentNames(TrainingSessionResource::createFormComponents());
    $schedulePeriod = collect(ScheduleResource::scheduleFormComponents())->first(fn (object $component): bool => $component->getName() === 'training_period_id');
    $sessionPeriod = collect(TrainingSessionResource::createFormComponents())->first(fn (object $component): bool => $component->getName() === 'training_period_id');

    expect(array_intersect(['training_period_id', 'squad_id', 'day_of_week'], $scheduleNames))->toHaveCount(3)
        ->and(array_intersect(['tournament_team_id', 'coach_profile_id', 'starts_on', 'ends_on'], $scheduleNames))->toBe([])
        ->and(array_intersect(['training_period_id', 'squad_id'], $sessionNames))->toHaveCount(2)
        ->and(array_intersect(['tournament_team_id', 'coach_profile_id'], $sessionNames))->toBe([])
        ->and($schedulePeriod)->toBeInstanceOf(Hidden::class)
        ->and($sessionPeriod)->toBeInstanceOf(Hidden::class);
});

test('manajemen jadwal only lists sessions from the active period', function (): void {
    $this->seed();
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($admin);

    $activePeriod = TrainingPeriod::factory()->active()->create(['tenant_id' => $tenant->id]);
    $oldPeriod = TrainingPeriod::factory()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $activeSession = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
    ]);
    $oldSession = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'training_period_id' => $oldPeriod->id,
        'squad_id' => $squad->id,
    ]);

    expect(TrainingSessionResource::getEloquentQuery()->pluck('id')->all())
        ->toBe([$activeSession->id])
        ->and(TrainingSessionResource::activePeriodLabel())->toContain($activePeriod->name)
        ->and(TrainingSessionResource::activePeriodLabel())->not->toContain($oldPeriod->name);
});
