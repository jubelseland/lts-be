<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

afterEach(function (): void {
    Carbon::setTestNow();
});

test('prune command deletes old expired tokens and old non-employee tokens without expiry', function (): void {
    Carbon::setTestNow('2026-09-10 12:00:00');
    config(['sanctum.expiration' => 60]);

    $expiredOwner = User::factory()->create();
    $recentOwner = User::factory()->create();
    $nonEmployeeOwner = User::factory()->create();
    $employeeOwner = User::factory()->create();

    Employee::factory()->create([
        'tenant_id' => $employeeOwner->tenant_id,
        'user_id' => $employeeOwner->id,
    ]);

    $makeToken = static fn (User $user, ?Carbon $expiresAt, Carbon $createdAt): PersonalAccessToken => PersonalAccessToken::query()->create([
        'tokenable_type' => User::class,
        'tokenable_id' => $user->id,
        'name' => 'test token',
        'token' => hash('sha256', Str::random(64)),
        'abilities' => ['*'],
        'expires_at' => $expiresAt,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    $oldExpiredToken = $makeToken($expiredOwner, now()->subHours(25), now()->subDays(3));
    $recentlyExpiredToken = $makeToken($recentOwner, now()->subHours(23), now()->subDays(2));
    $oldNonEmployeeToken = $makeToken($nonEmployeeOwner, null, now()->subHours(26));
    $oldEmployeeToken = $makeToken($employeeOwner, null, now()->subHours(26));

    $this->artisan('sanctum:prune-expired-preserving-employees')
        ->assertExitCode(0);

    expect(PersonalAccessToken::query()->whereKey($oldExpiredToken->id)->exists())->toBeFalse()
        ->and(PersonalAccessToken::query()->whereKey($recentlyExpiredToken->id)->exists())->toBeTrue()
        ->and(PersonalAccessToken::query()->whereKey($oldNonEmployeeToken->id)->exists())->toBeFalse()
        ->and(PersonalAccessToken::query()->whereKey($oldEmployeeToken->id)->exists())->toBeTrue();
});
