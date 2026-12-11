<?php

use App\Http\Controllers\Api\V1\Pwa\StudentController;
use App\Http\Controllers\Api\V1\StudentGuardianController;
use App\Http\Controllers\Api\V1\StudentProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::middleware(['tenant', 'api-access', 'subscription'])->prefix('pwa')->group(function (): void {
        Route::middleware('role:siswa')->group(function (): void {
            Route::get('/student/me', [StudentProfileController::class, 'show']);
            Route::patch('/student/me', [StudentProfileController::class, 'update']);
            Route::post('/student/me/photo', [StudentProfileController::class, 'updatePhoto']);
            Route::patch('/student/me/password', [StudentProfileController::class, 'updatePassword']);
            Route::get('/student/guardians', [StudentGuardianController::class, 'index']);
            Route::patch('/student/guardians/{guardian}', [StudentGuardianController::class, 'update']);
            Route::get('/student/ssb-profile', [StudentController::class, 'studentSsbProfile']);
            Route::get('/student/documents', [StudentController::class, 'studentDocuments']);
            Route::get('/student/documents/types', [StudentController::class, 'studentDocumentTypes']);
            Route::post('/student/documents', [StudentController::class, 'storeStudentDocument']);
            Route::patch('/student/documents/{document}', [StudentController::class, 'updateStudentDocument']);
            Route::get('/student/documents/{document}/download', [StudentController::class, 'downloadStudentDocument']);
            Route::get('/student/documents/{document}', [StudentController::class, 'studentDocument']);
            Route::get('/student/team', [StudentController::class, 'studentTeam']);
            Route::get('/student/team/students', [StudentController::class, 'studentTeamStudents']);
            Route::get('/student/sessions', [StudentController::class, 'studentSessions']);
            Route::get('/student/sessions/{session}', [StudentController::class, 'studentSession']);
            Route::post('/student/attendance/scan', [StudentController::class, 'studentAttendanceScan']);
            Route::post('/student/sessions/{session}/attendance/check-in', [StudentController::class, 'studentAttendanceCheckIn']);
            Route::get('/student/attendance', [StudentController::class, 'studentAttendance']);
            Route::get('/student/attendance/summary', [StudentController::class, 'studentAttendanceSummary']);
            Route::get('/student/leaves', [StudentController::class, 'studentLeaves']);
            Route::post('/student/leaves', [StudentController::class, 'storeStudentLeave']);
            Route::get('/student/leaves/{leave}', [StudentController::class, 'studentLeave']);
            Route::get('/student/reports', [StudentController::class, 'studentReports']);
            Route::get('/student/reports/{report}', [StudentController::class, 'studentReport']);
            Route::get('/student/reports/{report}/download', [StudentController::class, 'downloadStudentReport']);
            Route::get('/student/achievements', [StudentController::class, 'studentAchievements']);
            Route::get('/student/achievements/{achievement}', [StudentController::class, 'studentAchievement']);
            Route::get('/student/tournaments', [StudentController::class, 'studentTournaments']);
            Route::get('/student/tournaments/{tournament}', [StudentController::class, 'studentTournament']);
            Route::get('/student/tournaments/{tournament}/sessions', [StudentController::class, 'studentTournamentSessions']);
            Route::get('/student/tournaments/{tournament}/matches', [StudentController::class, 'studentTournamentMatches']);
            Route::get('/student/injuries', [StudentController::class, 'studentInjuries']);
            Route::get('/student/injuries/{injury}', [StudentController::class, 'studentInjury']);
            Route::post('/student/injuries', [StudentController::class, 'storeStudentInjury']);
            Route::get('/student/bills/summary', [StudentController::class, 'studentBillsSummary'])->name('api.student.bills.summary');
            Route::get('/student/bills', [StudentController::class, 'studentBills']);
            Route::get('/student/payment-methods', [StudentController::class, 'studentPaymentMethods']);
            Route::get('/student/bills/{bill}', [StudentController::class, 'studentBill']);
            Route::post('/student/bills/{bill}/payment', [StudentController::class, 'startStudentBillPayment'])->name('api.student.bills.pay');
            Route::get('/student/bills/{bill}/payment-status', [StudentController::class, 'studentBillPaymentStatus'])->name('api.student.bills.payment-status');
            Route::get('/student/bills/{bill}/payments', [StudentController::class, 'studentBillPayments']);
            Route::get('/student/bills/{bill}/receipt', [StudentController::class, 'studentBillReceipt'])->name('api.student.bills.receipt');
            Route::get('/student/bills/{bill}/receipt.pdf', [StudentController::class, 'downloadStudentBillReceipt'])->name('api.student.bills.receipt.pdf');
            Route::get('/student/bills/{bill}/receipt/download', [StudentController::class, 'downloadStudentBillReceipt'])->name('api.student.bills.receipt.download');
            Route::get('/student/bills/{bill}/payment-quote', [StudentController::class, 'studentBillQrisQuote'])->name('api.student.bills.payment-quote');
            Route::get('/student/bills/{bill}/payment-proofs', [StudentController::class, 'studentBillPaymentProofs'])->name('api.student.bills.payment-proofs.index');
            Route::post('/student/bills/{bill}/payment-proofs', [StudentController::class, 'storeStudentBillPaymentProof'])->name('api.student.bills.payment-proofs.store');
            Route::post('/student/bills/{bill}/payment-attempts', [StudentController::class, 'storeBillPaymentAttempt']);
            Route::get('/student/payment-history', [StudentController::class, 'studentPaymentHistory']);
        });
    });
});
