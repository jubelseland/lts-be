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
            Route::get('/coach/sessions', [CoachController::class, 'coachSessions']);
            Route::get('/coach/sessions/{session}', [CoachController::class, 'coachSession']);
            Route::patch('/coach/sessions/{session}', [CoachController::class, 'updateCoachSession']);
            Route::post('/coach/sessions/{session}/check-in', [CoachController::class, 'coachCheckIn']);
            Route::post('/coach/sessions/{session}/check-out', [CoachController::class, 'coachCheckOut']);
            Route::get('/coach/attendance', [CoachController::class, 'coachAttendance']);
            Route::get('/coach/attendance/summary', [CoachController::class, 'coachAttendanceSummary']);
            Route::post('/coach/sessions/{session}/attendance/open', [CoachController::class, 'openStudentAttendance']);
            Route::get('/coach/sessions/{session}/attendance/qr', [CoachController::class, 'studentAttendanceQr']);
            Route::get('/coach/sessions/{session}/attendance/qr/download', [CoachController::class, 'downloadStudentAttendanceQr']);
            Route::get('/coach/sessions/{session}/attendance', [CoachController::class, 'coachStudentAttendance']);
            Route::patch('/coach/sessions/{session}/attendance/{student}', [CoachController::class, 'updateCoachStudentAttendance']);
            Route::post('/coach/sessions/{session}/attendance/close', [CoachController::class, 'closeStudentAttendance']);
            Route::post('/coach/sessions/{session}/complete', [CoachController::class, 'completeCoachSession']);
            Route::get('/coach/squads', [CoachController::class, 'coachSquads']);
            Route::get('/coach/squads/{squad}', [CoachController::class, 'coachSquad']);
            Route::get('/coach/squads/{squad}/students', [CoachController::class, 'coachSquadStudents']);
            Route::get('/coach/squads/{squad}/attendance/summary', [CoachController::class, 'coachSquadAttendanceSummary']);
            Route::get('/coach/injuries', [CoachController::class, 'coachInjuries']);
            Route::get('/coach/injuries/{injury}', [CoachController::class, 'coachInjury']);
            Route::post('/coach/injuries/{injury}/approve', [CoachController::class, 'approveCoachInjury']);
            Route::post('/coach/injuries/{injury}/reject', [CoachController::class, 'rejectCoachInjury']);
            Route::get('/coach/student-leaves', [CoachController::class, 'coachStudentLeaves']);
            Route::get('/coach/student-leaves/{leave}', [CoachController::class, 'coachStudentLeave']);
            Route::post('/coach/student-leaves/{leave}/approve', [CoachController::class, 'approveStudentLeave']);
            Route::post('/coach/student-leaves/{leave}/reject', [CoachController::class, 'rejectStudentLeave']);
            Route::get('/coach/tournaments', [CoachController::class, 'coachTournaments']);
            Route::get('/coach/tournaments/{tournament}', [CoachController::class, 'coachTournament']);
            Route::get('/coach/tournaments/{tournament}/teams', [CoachController::class, 'coachTournamentTeams']);
            Route::get('/coach/tournaments/{tournament}/matches', [CoachController::class, 'coachTournamentMatches']);
        });
    });
});
