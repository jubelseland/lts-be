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
            Route::get('/attendance/today', [EmployeeController::class, 'employeeAttendanceToday'])->middleware('feature:personnel_attendance');
            Route::get('/attendance', [EmployeeController::class, 'employeeAttendance'])->middleware('feature:personnel_attendance');
            Route::get('/attendance/summary', [EmployeeController::class, 'employeeAttendanceSummary'])->middleware('feature:personnel_attendance');
            Route::post('/attendance/check-in', [EmployeeController::class, 'employeeCheckIn'])->middleware('feature:personnel_attendance');
            Route::post('/attendance/check-out', [EmployeeController::class, 'employeeCheckOut'])->middleware('feature:personnel_attendance');
            Route::post('/sessions', [EmployeeController::class, 'createAdminSession'])->middleware('feature:training');
            Route::get('/sessions', [EmployeeController::class, 'employeeSessions'])->middleware('feature:training');
            Route::get('/sessions/filters', [EmployeeController::class, 'employeeSessionFilters'])->middleware('feature:training');
            Route::get('/squads/{squad}/students', [EmployeeController::class, 'employeeSquadStudents'])->middleware('feature:training');
            Route::get('/sessions/{session}', [EmployeeController::class, 'employeeSession'])->middleware('feature:training');
            Route::patch('/sessions/{session}', [EmployeeController::class, 'updateAdminSession'])->middleware('feature:training');
            Route::patch('/sessions/{session}/reschedule', [EmployeeController::class, 'rescheduleAdminSession'])->middleware('feature:training');
            Route::post('/sessions/{session}/attendance/open', [EmployeeController::class, 'openAdminAttendance'])->middleware('feature:training');
            Route::get('/sessions/{session}/attendance/qr', [EmployeeController::class, 'adminAttendanceQr'])->middleware('feature:training');
            Route::get('/sessions/{session}/attendance/qr/download', [EmployeeController::class, 'downloadAdminAttendanceQr'])->middleware('feature:training');
            Route::get('/sessions/{session}/attendance', [EmployeeController::class, 'adminStudentAttendance'])->middleware('feature:training');
            Route::patch('/sessions/{session}/attendance/{student}', [EmployeeController::class, 'updateAdminStudentAttendance'])->middleware('feature:training');
            Route::post('/sessions/{session}/attendance/close', [EmployeeController::class, 'closeAdminAttendance'])->middleware('feature:training');
            Route::post('/sessions/{session}/complete', [EmployeeController::class, 'completeAdminSession'])->middleware('feature:training');
            Route::post('/sessions/{session}/cancel', [EmployeeController::class, 'cancelAdminSession'])->middleware('feature:training');
            Route::get('/injuries', [EmployeeController::class, 'adminInjuries'])->middleware('feature:health');
            Route::get('/injuries/{injury}', [EmployeeController::class, 'adminInjury'])->middleware('feature:health');
            Route::post('/injuries/{injury}/approve', [EmployeeController::class, 'approveAdminInjury'])->middleware('feature:health');
            Route::post('/injuries/{injury}/reject', [EmployeeController::class, 'rejectAdminInjury'])->middleware('feature:health');
            Route::get('/leaves/types', [EmployeeController::class, 'employeeLeaveTypes'])->middleware('feature:personnel_attendance');
            Route::get('/leaves', [EmployeeController::class, 'employeeLeaves'])->middleware('feature:personnel_attendance');
            Route::post('/leaves', [EmployeeController::class, 'storeEmployeeLeave'])->middleware('feature:personnel_attendance');
            Route::get('/leaves/{leave}', [EmployeeController::class, 'employeeLeave'])->middleware('feature:personnel_attendance');
            Route::get('/leave-requests', [EmployeeController::class, 'adminEmployeeLeaves'])->middleware('feature:personnel_attendance');
            Route::get('/leave-requests/{leave}', [EmployeeController::class, 'adminEmployeeLeave'])->middleware('feature:personnel_attendance');
            Route::post('/leave-requests/{leave}/approve', [EmployeeController::class, 'approveAdminEmployeeLeave'])->middleware('feature:personnel_attendance');
            Route::post('/leave-requests/{leave}/reject', [EmployeeController::class, 'rejectAdminEmployeeLeave'])->middleware('feature:personnel_attendance');
            Route::get('/student-leaves', [EmployeeController::class, 'employeeStudentLeaves'])->middleware('feature:personnel_attendance');
            Route::get('/student-leaves/{leave}', [EmployeeController::class, 'employeeStudentLeave'])->middleware('feature:personnel_attendance');
            Route::post('/student-leaves/{leave}/approve', [EmployeeController::class, 'approveEmployeeStudentLeave'])->middleware('feature:personnel_attendance');
            Route::post('/student-leaves/{leave}/reject', [EmployeeController::class, 'rejectEmployeeStudentLeave'])->middleware('feature:personnel_attendance');
        });
    });
});
