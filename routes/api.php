<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    require base_path('routes/api/auth.php');
    require base_path('routes/api/pwa/shared.php');
    require base_path('routes/api/pwa/student.php');
    require base_path('routes/api/pwa/coach.php');
    require base_path('routes/api/pwa/employee.php');
});
