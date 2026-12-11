<?php

use App\Http\Middleware\EnsureApiAccess;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureSubscriptionFeature;
use App\Http\Middleware\EnsureTenant;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelFlare\Facades\Flare;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: static function (Application $application): void {
            require $application->basePath('routes/btn.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: [
            '172.16.9.0/24',
            '172.16.10.0/24',
        ]);
        $middleware->redirectGuestsTo(static fn (): string => route('filament.ssb.auth.login'));
        $middleware->alias([
            'tenant' => EnsureTenant::class,
            'api-access' => EnsureApiAccess::class,
            'role' => EnsureRole::class,
            'permission' => EnsurePermission::class,
            'subscription' => EnsureSubscriptionActive::class,
            'feature' => EnsureSubscriptionFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Flare::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Data yang dikirim tidak valid',
                'error_code' => 'VALIDATION_ERROR',
                'errors' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Anda belum login atau token tidak valid',
                'error_code' => 'UNAUTHENTICATED',
                'errors' => null,
            ], 401);
        });
    })->create();
