<?php

use App\Http\Controllers\Api\V1\Pwa\EmployeeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::middleware(['tenant', 'api-access', 'subscription'])->prefix('pwa')->group(function (): void {
        Route::prefix('employee')->group(function (): void {
            Route::get('/me', [EmployeeController::class, 'employeeMe']);
            Route::patch('/me', [EmployeeController::class, 'updateEmployeeMe']);
            Route::post('/me/photo', [EmployeeController::class, 'updateEmployeePhoto']);
            Route::patch('/me/password', [EmployeeController::class, 'updateEmployeePassword']);
            Route::get('/attendance/today', [EmployeeController::class, 'employeeAttendanceToday']);
            Route::get('/attendance', [EmployeeController::class, 'employeeAttendance']);
            Route::get('/attendance/summary', [EmployeeController::class, 'employeeAttendanceSummary']);
            Route::post('/attendance/check-in', [EmployeeController::class, 'employeeCheckIn']);
            Route::post('/attendance/check-out', [EmployeeController::class, 'employeeCheckOut']);
            Route::post('/sessions', [EmployeeController::class, 'createAdminSession']);
            Route::get('/sessions', [EmployeeController::class, 'employeeSessions']);
            Route::get('/sessions/filters', [EmployeeController::class, 'employeeSessionFilters']);
            Route::get('/squads/{squad}/students', [EmployeeController::class, 'employeeSquadStudents']);
            Route::get('/sessions/{session}', [EmployeeController::class, 'employeeSession']);
            Route::patch('/sessions/{session}', [EmployeeController::class, 'updateAdminSession']);
            Route::patch('/sessions/{session}/reschedule', [EmployeeController::class, 'rescheduleAdminSession']);
            Route::post('/sessions/{session}/attendance/open', [EmployeeController::class, 'openAdminAttendance']);
            Route::get('/sessions/{session}/attendance/qr', [EmployeeController::class, 'adminAttendanceQr']);
            Route::get('/sessions/{session}/attendance/qr/download', [EmployeeController::class, 'downloadAdminAttendanceQr']);
            Route::get('/sessions/{session}/attendance', [EmployeeController::class, 'adminStudentAttendance']);
            Route::patch('/sessions/{session}/attendance/{student}', [EmployeeController::class, 'updateAdminStudentAttendance']);
            Route::post('/sessions/{session}/attendance/close', [EmployeeController::class, 'closeAdminAttendance']);
            Route::post('/sessions/{session}/complete', [EmployeeController::class, 'completeAdminSession']);
            Route::post('/sessions/{session}/cancel', [EmployeeController::class, 'cancelAdminSession']);
            Route::get('/injuries', [EmployeeController::class, 'adminInjuries']);
            Route::get('/injuries/{injury}', [EmployeeController::class, 'adminInjury']);
            Route::post('/injuries/{injury}/approve', [EmployeeController::class, 'approveAdminInjury']);
            Route::post('/injuries/{injury}/reject', [EmployeeController::class, 'rejectAdminInjury']);
            Route::get('/leaves/types', [EmployeeController::class, 'employeeLeaveTypes']);
            Route::get('/leaves', [EmployeeController::class, 'employeeLeaves']);
            Route::post('/leaves', [EmployeeController::class, 'storeEmployeeLeave']);
            Route::get('/leaves/{leave}', [EmployeeController::class, 'employeeLeave']);
            Route::get('/leave-requests', [EmployeeController::class, 'adminEmployeeLeaves']);
            Route::get('/leave-requests/{leave}', [EmployeeController::class, 'adminEmployeeLeave']);
            Route::post('/leave-requests/{leave}/approve', [EmployeeController::class, 'approveAdminEmployeeLeave']);
            Route::post('/leave-requests/{leave}/reject', [EmployeeController::class, 'rejectAdminEmployeeLeave']);
            Route::get('/student-leaves', [EmployeeController::class, 'employeeStudentLeaves']);
            Route::get('/student-leaves/{leave}', [EmployeeController::class, 'employeeStudentLeave']);
            Route::post('/student-leaves/{leave}/approve', [EmployeeController::class, 'approveEmployeeStudentLeave']);
            Route::post('/student-leaves/{leave}/reject', [EmployeeController::class, 'rejectEmployeeStudentLeave']);
        });
    });
});
