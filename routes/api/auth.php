<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PasskeyController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:api-login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:api-login');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/auth/passkeys/login/options', [PasskeyController::class, 'loginOptions'])
    ->middleware('throttle:api-passkey');
Route::post('/auth/passkeys/login', [PasskeyController::class, 'login'])
    ->middleware('throttle:api-passkey');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::middleware(['tenant', 'api-access', 'subscription'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/passkeys/register/options', [PasskeyController::class, 'registerOptions'])
            ->middleware('throttle:api-passkey');
        Route::post('/auth/passkeys/register', [PasskeyController::class, 'register']);
        Route::get('/auth/passkeys', [PasskeyController::class, 'index']);
        Route::delete('/auth/passkeys/{id}', [PasskeyController::class, 'destroy']);
    });
});
