<?php

use App\Http\Controllers\Api\V1\Pwa\CoachController;
use App\Http\Controllers\Api\V1\Pwa\EmployeeController;
use App\Http\Controllers\Api\V1\Pwa\MarketplaceController;
use App\Http\Controllers\Api\V1\Pwa\StudentController;

test('phase 9c keeps protected presentation and bounded api controllers', function (): void {
    foreach ([
        'resources/views/filament/auth/layout/login.blade.php',
        'resources/views/landing.blade.php',
        'resources/css/filament/login.css',
        'resources/css/filament/ssb/theme.css',
        'app/Filament/Pages/Auth/SsbLogin.php',
        'app/Filament/Pages/Dashboard.php',
        'app/Filament/App/Widgets/SsbOperationsSnapshot.php',
    ] as $path) {
        expect(file_exists(base_path($path)))->toBeTrue();
    }

    $routes = collect(app('router')->getRoutes());
    $controllerFor = static function (string $uri) use ($routes): string {
        $route = $routes->first(fn ($route): bool => $route->uri() === $uri);

        return $route?->getActionName() ?? '';
    };

    expect($controllerFor('api/v1/public/students/register'))->toBe('')
        ->and($controllerFor('api/v1/platform/auth/login'))->toBe('')
        ->and($controllerFor('api/v1/admin/training-periods'))->toBe('')
        ->and($controllerFor('api/v1/pwa/home'))->toBe('')
        ->and($controllerFor('api/v1/pwa/student/sessions'))->toContain(StudentController::class)
        ->and($controllerFor('api/v1/pwa/coach/sessions'))->toContain(CoachController::class)
        ->and($controllerFor('api/v1/pwa/employee/me'))->toContain(EmployeeController::class)
        ->and($controllerFor('api/v1/pwa/marketplace/orders'))->toContain(MarketplaceController::class);
});
