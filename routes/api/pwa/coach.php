<?php

use App\Http\Controllers\Api\V1\CoachProfileController;
use App\Http\Controllers\Api\V1\Pwa\CoachController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::middleware(['tenant', 'api-access', 'subscription'])->prefix('pwa')->group(function (): void {
        Route::middleware('role:pelatih')->group(function (): void {
            Route::get('/coach/me', [CoachProfileController::class, 'me']);
            Route::patch('/coach/me', [CoachProfileController::class, 'updateMe']);
            Route::post('/coach/me/photo', [CoachProfileController::class, 'updatePhoto']);
            Route::patch('/coach/me/password', [CoachController::class, 'updateCoachPassword']);
            Route::get('/coach/sessions', [CoachController::class, 'coachSessions'])->middleware('feature:training');
            Route::get('/coach/sessions/{session}', [CoachController::class, 'coachSession'])->middleware('feature:training');
            Route::patch('/coach/sessions/{session}', [CoachController::class, 'updateCoachSession'])->middleware('feature:training');
            Route::post('/coach/sessions/{session}/check-in', [CoachController::class, 'coachCheckIn'])->middleware('feature:training');
            Route::post('/coach/sessions/{session}/check-out', [CoachController::class, 'coachCheckOut'])->middleware('feature:training');
            Route::get('/coach/attendance', [CoachController::class, 'coachAttendance'])->middleware('feature:personnel_attendance');
            Route::get('/coach/attendance/summary', [CoachController::class, 'coachAttendanceSummary'])->middleware('feature:personnel_attendance');
            Route::post('/coach/sessions/{session}/attendance/open', [CoachController::class, 'openStudentAttendance'])->middleware('feature:training');
            Route::get('/coach/sessions/{session}/attendance/qr', [CoachController::class, 'studentAttendanceQr'])->middleware('feature:training');
            Route::get('/coach/sessions/{session}/attendance/qr/download', [CoachController::class, 'downloadStudentAttendanceQr'])->middleware('feature:training');
            Route::get('/coach/sessions/{session}/attendance', [CoachController::class, 'coachStudentAttendance'])->middleware('feature:training');
            Route::patch('/coach/sessions/{session}/attendance/{student}', [CoachController::class, 'updateCoachStudentAttendance'])->middleware('feature:training');
            Route::post('/coach/sessions/{session}/attendance/close', [CoachController::class, 'closeStudentAttendance'])->middleware('feature:training');
            Route::post('/coach/sessions/{session}/complete', [CoachController::class, 'completeCoachSession'])->middleware('feature:training');
            Route::get('/coach/squads', [CoachController::class, 'coachSquads']);
            Route::get('/coach/squads/{squad}', [CoachController::class, 'coachSquad']);
            Route::get('/coach/squads/{squad}/students', [CoachController::class, 'coachSquadStudents']);
            Route::get('/coach/squads/{squad}/attendance/summary', [CoachController::class, 'coachSquadAttendanceSummary'])->middleware('feature:training');
            Route::get('/coach/injuries', [CoachController::class, 'coachInjuries'])->middleware('feature:health');
            Route::get('/coach/injuries/{injury}', [CoachController::class, 'coachInjury'])->middleware('feature:health');
            Route::post('/coach/injuries/{injury}/approve', [CoachController::class, 'approveCoachInjury'])->middleware('feature:health');
            Route::post('/coach/injuries/{injury}/reject', [CoachController::class, 'rejectCoachInjury'])->middleware('feature:health');
            Route::get('/coach/student-leaves', [CoachController::class, 'coachStudentLeaves'])->middleware('feature:personnel_attendance');
            Route::get('/coach/student-leaves/{leave}', [CoachController::class, 'coachStudentLeave'])->middleware('feature:personnel_attendance');
            Route::post('/coach/student-leaves/{leave}/approve', [CoachController::class, 'approveStudentLeave'])->middleware('feature:personnel_attendance');
            Route::post('/coach/student-leaves/{leave}/reject', [CoachController::class, 'rejectStudentLeave'])->middleware('feature:personnel_attendance');
            Route::get('/coach/tournaments', [CoachController::class, 'coachTournaments'])->middleware('feature:tournament');
            Route::get('/coach/tournaments/{tournament}', [CoachController::class, 'coachTournament'])->middleware('feature:tournament');
            Route::get('/coach/tournaments/{tournament}/teams', [CoachController::class, 'coachTournamentTeams'])->middleware('feature:tournament');
            Route::get('/coach/tournaments/{tournament}/matches', [CoachController::class, 'coachTournamentMatches'])->middleware('feature:tournament');
        });
    });
});
