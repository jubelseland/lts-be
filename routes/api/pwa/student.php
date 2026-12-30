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
            Route::post('/student/guardians', [StudentGuardianController::class, 'store']);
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
            Route::get('/student/sessions', [StudentController::class, 'studentSessions'])->middleware('feature:training');
            Route::get('/student/sessions/{session}', [StudentController::class, 'studentSession'])->middleware('feature:training');
            Route::post('/student/attendance/scan', [StudentController::class, 'studentAttendanceScan'])->middleware('feature:training');
            Route::post('/student/sessions/{session}/attendance/check-in', [StudentController::class, 'studentAttendanceCheckIn'])->middleware('feature:training');
            Route::get('/student/attendance', [StudentController::class, 'studentAttendance'])->middleware('feature:training');
            Route::get('/student/attendance/summary', [StudentController::class, 'studentAttendanceSummary'])->middleware('feature:training');
            Route::get('/student/leaves', [StudentController::class, 'studentLeaves'])->middleware('feature:personnel_attendance');
            Route::post('/student/leaves', [StudentController::class, 'storeStudentLeave'])->middleware('feature:personnel_attendance');
            Route::get('/student/leaves/{leave}', [StudentController::class, 'studentLeave'])->middleware('feature:personnel_attendance');
            Route::get('/student/reports', [StudentController::class, 'studentReports'])->middleware('feature:achievement');
            Route::get('/student/reports/{report}', [StudentController::class, 'studentReport'])->middleware('feature:achievement');
            Route::get('/student/reports/{report}/download', [StudentController::class, 'downloadStudentReport'])->middleware('feature:achievement');
            Route::get('/student/achievements', [StudentController::class, 'studentAchievements'])->middleware('feature:achievement');
            Route::get('/student/achievements/{achievement}', [StudentController::class, 'studentAchievement'])->middleware('feature:achievement');
            Route::get('/student/tournaments', [StudentController::class, 'studentTournaments'])->middleware('feature:tournament');
            Route::get('/student/tournaments/{tournament}', [StudentController::class, 'studentTournament'])->middleware('feature:tournament');
            Route::get('/student/tournaments/{tournament}/sessions', [StudentController::class, 'studentTournamentSessions'])->middleware('feature:tournament');
            Route::get('/student/tournaments/{tournament}/matches', [StudentController::class, 'studentTournamentMatches'])->middleware('feature:tournament');
            Route::get('/student/injuries', [StudentController::class, 'studentInjuries'])->middleware('feature:health');
            Route::get('/student/injuries/{injury}', [StudentController::class, 'studentInjury'])->middleware('feature:health');
            Route::post('/student/injuries', [StudentController::class, 'storeStudentInjury'])->middleware('feature:health');
            Route::get('/student/bills/summary', [StudentController::class, 'studentBillsSummary'])->name('api.student.bills.summary')->middleware('feature:student_billing');
            Route::get('/student/bills', [StudentController::class, 'studentBills'])->middleware('feature:student_billing');
            Route::get('/student/payment-methods', [StudentController::class, 'studentPaymentMethods'])->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}', [StudentController::class, 'studentBill'])->middleware('feature:student_billing');
            Route::post('/student/bills/{bill}/payment', [StudentController::class, 'startStudentBillPayment'])->name('api.student.bills.pay')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/payment-status', [StudentController::class, 'studentBillPaymentStatus'])->name('api.student.bills.payment-status')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/payments', [StudentController::class, 'studentBillPayments'])->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/receipt', [StudentController::class, 'studentBillReceipt'])->name('api.student.bills.receipt')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/receipt.pdf', [StudentController::class, 'downloadStudentBillReceipt'])->name('api.student.bills.receipt.pdf')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/receipt/download', [StudentController::class, 'downloadStudentBillReceipt'])->name('api.student.bills.receipt.download')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/payment-quote', [StudentController::class, 'studentBillQrisQuote'])->name('api.student.bills.payment-quote')->middleware('feature:student_billing');
            Route::get('/student/bills/{bill}/payment-proofs', [StudentController::class, 'studentBillPaymentProofs'])->name('api.student.bills.payment-proofs.index')->middleware('feature:student_billing');
            Route::post('/student/bills/{bill}/payment-proofs', [StudentController::class, 'storeStudentBillPaymentProof'])->name('api.student.bills.payment-proofs.store')->middleware('feature:student_billing');
            Route::post('/student/bills/{bill}/payment-attempts', [StudentController::class, 'storeBillPaymentAttempt'])->middleware('feature:student_billing');
            Route::get('/student/payment-history', [StudentController::class, 'studentPaymentHistory'])->middleware('feature:student_billing');
        });
    });
});
