<?php

use App\Http\Controllers\CompetitionPaymentProofDownloadController;
use App\Http\Controllers\EmployeeAttendanceExportController;
use App\Http\Controllers\EmployeeExportController;
use App\Http\Controllers\EmployeeImportTemplateController;
use App\Http\Controllers\EmployeeLeaveExportController;
use App\Http\Controllers\FilamentPushTokenController;
use App\Http\Controllers\FinanceBillExportController;
use App\Http\Controllers\FinanceBillReceiptController;
use App\Http\Controllers\FinancePaymentAttemptExportController;
use App\Http\Controllers\FinancePaymentExportController;
use App\Http\Controllers\FinancePaymentProofDownloadController;
use App\Http\Controllers\FirebaseMessagingServiceWorkerController;
use App\Http\Controllers\GlobalSquadStudentImportTemplateController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportErrorReportController;
use App\Http\Controllers\InjuryExportController;
use App\Http\Controllers\LtsPlayerDocumentDownloadController;
use App\Http\Controllers\LtsTenantImpersonationExitController;
use App\Http\Controllers\LtsTenantImpersonationStartController;
use App\Http\Controllers\MarketplaceOrderExportController;
use App\Http\Controllers\MarketplaceProductExportController;
use App\Http\Controllers\MatchResultEvidenceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperatorNotificationOpenController;
use App\Http\Controllers\OperatorPushTokenController;
use App\Http\Controllers\PlayerAchievementExportController;
use App\Http\Controllers\PlayerReportExportController;
use App\Http\Controllers\PublicCmsController;
use App\Http\Controllers\PublicCompetitionController;
use App\Http\Controllers\PublicMatchController;
use App\Http\Controllers\PublicStudentRegistrationController;
use App\Http\Controllers\PublicTenantApplicationController;
use App\Http\Controllers\PublicTenantApplicationEmailVerificationController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\ScheduleExportController;
use App\Http\Controllers\ScholarshipStudentExportController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SquadsStudentExportController;
use App\Http\Controllers\SquadStudentExportController;
use App\Http\Controllers\SquadStudentImportTemplateController;
use App\Http\Controllers\SsbWithdrawalProofDownloadController;
use App\Http\Controllers\StudentAttendanceExportController;
use App\Http\Controllers\StudentExportController;
use App\Http\Controllers\StudentImportTemplateController;
use App\Http\Controllers\StudentLeaveExportController;
use App\Http\Controllers\SubscriptionInvoiceController;
use App\Http\Controllers\SubscriptionProofDownloadController;
use App\Http\Controllers\TenantReviewController;
use App\Http\Controllers\WalletReconciliationExportController;
use App\Http\Middleware\EnsureLtsTenantImpersonation;
use App\Http\Middleware\RecordLtsTenantActions;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsTxtController::class)->name('robots');
Route::get('/gabung-ssb', [PublicTenantApplicationController::class, 'create'])
    ->middleware('throttle:tenant-application-page')
    ->name('tenant-applications.create');
Route::get('/gabung-ssb/wilayah/{level}', [PublicTenantApplicationController::class, 'regions'])
    ->middleware('throttle:tenant-application-regions')
    ->name('tenant-applications.regions');
Route::post('/gabung-ssb', [PublicTenantApplicationController::class, 'store'])
    ->middleware('throttle:tenant-application-submit')
    ->name('tenant-applications.store');
Route::post('/gabung-ssb/verifikasi-email', [PublicTenantApplicationEmailVerificationController::class, 'send'])
    ->middleware('throttle:tenant-application-email-code')
    ->name('tenant-applications.email-code.send');
Route::post('/gabung-ssb/verifikasi-email/cek', [PublicTenantApplicationEmailVerificationController::class, 'verify'])
    ->middleware('throttle:tenant-application-email-verify')
    ->name('tenant-applications.email-code.verify');
Route::get('/gabung-ssb/cek-slug', [PublicTenantApplicationController::class, 'checkSlugAvailability'])
    ->middleware('throttle:tenant-application-slug-check')
    ->name('tenant-applications.slugs.available');
Route::get('/gabung-ssb/terkirim', [PublicTenantApplicationController::class, 'submitted'])->name('tenant-applications.submitted');

Route::get('/ssb/{slug}', [HomeController::class, 'showSsb'])->name('ssb.detail');
Route::post('/ssb/{slug}/reviews', [TenantReviewController::class, 'store'])->middleware('throttle:5,1')->name('ssb.reviews.store');
Route::get('/ssb/{slug}/pendaftaran', [PublicStudentRegistrationController::class, 'create'])->name('ssb.registration.create');
Route::post('/ssb/{slug}/pendaftaran', [PublicStudentRegistrationController::class, 'store'])->middleware('throttle:6,1')->name('ssb.registration.store');
Route::get('/ssb/{slug}/pendaftaran/selesai', [PublicStudentRegistrationController::class, 'success'])->name('ssb.registration.success');
Route::get('/ssb-preview/{slug}', [HomeController::class, 'previewSsb'])->middleware('auth')->name('ssb.preview');
Route::get('/competitions', [PublicCompetitionController::class, 'index'])->name('public.competitions.index');
Route::get('/competitions/{competition:slug}/matches', [PublicCompetitionController::class, 'matches'])->name('public.competitions.matches');
Route::get('/competitions/{competition:slug}/results', [PublicCompetitionController::class, 'results'])->name('public.competitions.results');
Route::get('/competitions/{competition:slug}/standings', [PublicCompetitionController::class, 'standings'])->name('public.competitions.standings');
Route::get('/competitions/{competition:slug}/bracket', [PublicCompetitionController::class, 'bracket'])->name('public.competitions.bracket');
Route::get('/competitions/{competition:slug}/top-scorers', [PublicCompetitionController::class, 'topScorers'])->name('public.competitions.top-scorers');
Route::get('/competitions/{competition:slug}/teams', [PublicCompetitionController::class, 'teams'])->name('public.competitions.teams');
Route::get('/competitions/{competition:slug}', [PublicCompetitionController::class, 'show'])->name('public.competitions.show');
Route::get('/matches', [PublicMatchController::class, 'index'])->name('public.matches.index');
Route::get('/matches/{match}/live', [PublicMatchController::class, 'live'])
    ->middleware('throttle:60,1')
    ->name('public.matches.live');
Route::get('/matches/{match}', [PublicMatchController::class, 'show'])->name('public.matches.show');
Route::get('/news', [PublicCmsController::class, 'newsIndex'])->name('news.index');
Route::get('/news/category/{slug}', [PublicCmsController::class, 'newsCategory'])->name('news.category');
Route::get('/news-preview/{slug}', [PublicCmsController::class, 'newsPreview'])->middleware('auth:lts')->name('news.preview');
Route::get('/page-preview/{slug}', [PublicCmsController::class, 'pagePreview'])->middleware('auth:lts')->name('cms.page.preview');
Route::get('/news/{slug}', [PublicCmsController::class, 'newsDetail'])->name('news.detail');
Route::get('/berita/{slug}', [PublicCmsController::class, 'legacyNews'])->name('news.legacy');
Route::get('firebase-messaging-sw.js', FirebaseMessagingServiceWorkerController::class)->name('firebase.messaging.service-worker');

Route::redirect('/login', '/app/login')->name('login');
Route::redirect('/login-redirect', '/app/login')->name('login-redirect');
Route::redirect('/lts/match-monitor', '/lts/matches');

Route::get('/lts/player-documents/{document}/download', LtsPlayerDocumentDownloadController::class)
    ->middleware('auth:lts')
    ->name('lts.player-documents.download');

Route::get('/lts/match-results/{result}/evidence', MatchResultEvidenceController::class)
    ->middleware('auth:lts')
    ->name('lts.match-results.evidence');

Route::get('/lts/competition-payment-proofs/{payment}/download', CompetitionPaymentProofDownloadController::class)
    ->middleware('auth:lts')
    ->name('lts.competition-payment-proofs.download');

Route::get('/app/competition-payment-proofs/{payment}/download', CompetitionPaymentProofDownloadController::class)
    ->middleware(['auth:web', 'subscription'])
    ->defaults('viewer', CompetitionPaymentProofDownloadController::VIEWER_SSB)
    ->middleware('feature:competition')->name('app.competition-payment-proofs.download');

Route::get('/platform/competition-payment-proofs/{payment}/download', CompetitionPaymentProofDownloadController::class)
    ->middleware('auth:platform')
    ->defaults('viewer', CompetitionPaymentProofDownloadController::VIEWER_PLATFORM)
    ->name('platform.competition-payment-proofs.download');

Route::get('/app/finance-payment-proofs/{attempt}/download', FinancePaymentProofDownloadController::class)
    ->middleware(['auth:web', 'subscription'])
    ->defaults('viewer', FinancePaymentProofDownloadController::VIEWER_SSB)
    ->middleware('feature:student_billing')->name('app.finance-payment-proofs.download');

Route::get('/platform/finance-payment-proofs/{attempt}/download', FinancePaymentProofDownloadController::class)
    ->middleware('auth:platform')
    ->defaults('viewer', FinancePaymentProofDownloadController::VIEWER_PLATFORM)
    ->name('platform.finance-payment-proofs.download');

Route::get('/app/ssb-withdrawal-proofs/{withdrawal}/download', SsbWithdrawalProofDownloadController::class)
    ->middleware(['auth:web', 'subscription'])
    ->defaults('viewer', SsbWithdrawalProofDownloadController::VIEWER_SSB)
    ->name('app.ssb-withdrawal-proofs.download');

Route::get('/platform/ssb-withdrawal-proofs/{withdrawal}/download', SsbWithdrawalProofDownloadController::class)
    ->middleware('auth:platform')
    ->defaults('viewer', SsbWithdrawalProofDownloadController::VIEWER_PLATFORM)
    ->name('platform.ssb-withdrawal-proofs.download');

Route::middleware(['auth:web', EnsureLtsTenantImpersonation::class, RecordLtsTenantActions::class])->group(function (): void {
    Route::get('/app/subscription-proofs/{proof}/download', SubscriptionProofDownloadController::class)
        ->defaults('viewer', SubscriptionProofDownloadController::VIEWER_SSB)
        ->name('app.subscription-proofs.download');
    Route::get('/app/subscription-invoices/{invoice}', SubscriptionInvoiceController::class)
        ->name('app.subscription-invoices.show');
});

Route::get('/platform/subscription-proofs/{proof}/download', SubscriptionProofDownloadController::class)
    ->middleware('auth:platform')
    ->defaults('viewer', SubscriptionProofDownloadController::VIEWER_PLATFORM)
    ->name('platform.subscription-proofs.download');

Route::get('/platform/wallet-reconciliation/export', WalletReconciliationExportController::class)
    ->middleware('auth:platform')
    ->name('platform.wallet-reconciliation.export');

Route::post('/app/impersonation/exit', LtsTenantImpersonationExitController::class)
    ->middleware(['auth:lts,platform', 'auth:web'])
    ->name('lts.impersonation.exit');

foreach (['lts', 'platform'] as $operatorGuard) {
    Route::middleware(['auth:' . $operatorGuard, 'throttle:30,1'])->group(function () use ($operatorGuard): void {
        Route::post($operatorGuard . '/push-tokens', [OperatorPushTokenController::class, 'store'])->name($operatorGuard . '.push-tokens.store');
        Route::delete($operatorGuard . '/push-tokens/{registration}', [OperatorPushTokenController::class, 'destroy'])->name($operatorGuard . '.push-tokens.destroy');
        Route::get($operatorGuard . '/notifications/{notification}/open', OperatorNotificationOpenController::class)->name($operatorGuard . '.notifications.open');
    });
}

Route::post('/lts/tenants/{tenant}/switch', LtsTenantImpersonationStartController::class)
    ->middleware('auth:lts')
    ->name('lts.tenant.switch');
Route::get('/lts/tenant-switch/csrf', [LtsTenantImpersonationStartController::class, 'csrfToken'])
    ->middleware('auth:lts')
    ->name('lts.tenant.switch-token');
Route::get('/lts/tenant-switch/search', [LtsTenantImpersonationStartController::class, 'searchTenants'])
    ->middleware('auth:lts')
    ->name('lts.tenant.switch-search');

Route::post('/platform/tenants/{tenant}/switch', LtsTenantImpersonationStartController::class)
    ->middleware('auth:platform')
    ->defaults('operator_guard', 'platform')
    ->name('platform.tenant.switch');
Route::get('/platform/tenant-switch/csrf', [LtsTenantImpersonationStartController::class, 'csrfToken'])
    ->middleware('auth:platform')
    ->defaults('operator_guard', 'platform')
    ->name('platform.tenant.switch-token');
Route::get('/platform/tenant-switch/search', [LtsTenantImpersonationStartController::class, 'searchTenants'])
    ->middleware('auth:platform')
    ->defaults('operator_guard', 'platform')
    ->name('platform.tenant.switch-search');

Route::middleware('auth')
    ->get('app/students/import-template', StudentImportTemplateController::class)
    ->middleware(EnsureLtsTenantImpersonation::class)
    ->middleware(RecordLtsTenantActions::class)
    ->middleware('subscription')
    ->middleware('feature:students')->name('students.import-template');

Route::middleware(['auth', EnsureLtsTenantImpersonation::class, RecordLtsTenantActions::class, 'subscription'])->group(function (): void {
    Route::post('app/push-tokens', [FilamentPushTokenController::class, 'store'])->middleware('throttle:30,1')->name('filament.push-tokens.store');
    Route::delete('app/push-tokens/{registration}', [FilamentPushTokenController::class, 'destroy'])->middleware('throttle:30,1')->name('filament.push-tokens.destroy');
    Route::get('app/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::patch('app/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::delete('app/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('app/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('app/students/export', StudentExportController::class)->middleware('feature:students')->name('students.export');
    Route::get('app/import-error-reports/{token}', ImportErrorReportController::class)->name('imports.error-report');
    Route::get('app/employees/import-template', EmployeeImportTemplateController::class)->middleware('feature:personnel')->name('employees.import-template');
    Route::get('app/employees/export', EmployeeExportController::class)->middleware('feature:personnel')->name('employees.export');
    Route::get('app/employee-attendances/export', EmployeeAttendanceExportController::class)->middleware('feature:personnel_attendance')->name('employee-attendances.export');
    Route::get('app/employee-leaves/export', EmployeeLeaveExportController::class)->middleware('feature:personnel_attendance')->name('employee-leaves.export');
    Route::get('app/finance-bills-export', FinanceBillExportController::class)->middleware('feature:student_billing')->name('finance-bills.export');
    Route::get('app/finance-payment-attempts/export', FinancePaymentAttemptExportController::class)->middleware('feature:student_billing')->name('finance-payment-attempts.export');
    Route::get('app/finance-payments/export', FinancePaymentExportController::class)->middleware('feature:student_billing')->name('finance-payments.export');
    Route::get('app/finance-bills/{bill}/receipt.pdf', [FinanceBillReceiptController::class, 'pdf'])->middleware('feature:student_billing')->name('finance-bills.receipt.pdf');
    Route::get('app/student-attendances/export', StudentAttendanceExportController::class)->middleware('feature:training')->name('student-attendances.export');
    Route::get('app/student-leaves/export', StudentLeaveExportController::class)->middleware('feature:personnel_attendance')->name('student-leaves.export');
    Route::get('app/injuries/export', InjuryExportController::class)->middleware('feature:health')->name('injuries.export');
    Route::get('app/scholarship-students/export', ScholarshipStudentExportController::class)->middleware('feature:advanced_finance')->name('scholarship-students.export');
    Route::get('app/marketplace-orders-export', MarketplaceOrderExportController::class)->middleware('feature:marketplace')->name('marketplace-orders.export');
    Route::get('app/marketplace-products/export', MarketplaceProductExportController::class)->middleware('feature:marketplace')->name('marketplace-products.export');
    Route::get('app/player-reports/export', PlayerReportExportController::class)->middleware('feature:achievement')->name('player-reports.export');
    Route::get('app/player-achievements/export', PlayerAchievementExportController::class)->middleware('feature:achievement')->name('player-achievements.export');
    Route::get('app/schedules/export', ScheduleExportController::class)->middleware('feature:training')->name('schedules.export');
    Route::get('app/teams/students/import-template', GlobalSquadStudentImportTemplateController::class)->middleware('feature:students')->name('teams.students.global-import-template');
    Route::get('app/teams/students/export', SquadsStudentExportController::class)->middleware('feature:students')->name('teams.students.export-all');
    Route::get('app/teams/{squad}/students/import-template', SquadStudentImportTemplateController::class)->middleware('feature:students')->name('teams.students.import-template');
    Route::get('app/teams/{squad}/students/export', SquadStudentExportController::class)->middleware('feature:students')->name('teams.students.export');
});

Route::get('/{slug}', [PublicCmsController::class, 'page'])->name('cms.page');
