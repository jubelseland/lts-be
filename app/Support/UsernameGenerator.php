<?php

namespace App\Support;

use App\Models\User;
use Closure;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UsernameGenerator
{
    private const MAX_ATTEMPTS = 20;

    public function __construct(private TenantCodePrefix $tenantCodePrefix) {}

    public function generate(string $tenantId, string $name, ?Closure $suffixGenerator = null): string
    {
        return $this->generateFromBase($tenantId, $this->baseFromName($name), $suffixGenerator);
    }

    public function generateFromBirthDate(string $tenantId, DateTimeInterface $birthDate, ?Closure $suffixGenerator = null): string
    {
        return $this->generateFromBase($tenantId, $birthDate->format('dmy'), $suffixGenerator);
    }

    private function generateFromBase(string $tenantId, string $base, ?Closure $suffixGenerator = null): string
    {
        $tenantPrefix = $this->tenantCodePrefix->forTenant($tenantId);

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $suffix = $suffixGenerator instanceof Closure
                ? ($suffixGenerator)()
                : random_int(0, 999);
            $suffix = max(0, min(999, (int) $suffix));
            $candidate = $base . $tenantPrefix . str_pad((string) $suffix, 3, '0', STR_PAD_LEFT);

            if (! User::query()
                ->where('tenant_id', $tenantId)
                ->where('username', $candidate)
                ->exists()) {
                return $candidate;
            }
        }

        throw ValidationException::withMessages([
            'name' => 'Username otomatis tidak dapat dibuat. Silakan coba lagi.',
        ]);
    }

    public function isCollision(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $message = Str::lower($exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            && (str_contains($message, 'username') || str_contains($message, 'users_tenant_username_unique'));
    }

    private function baseFromName(string $name): string
    {
        $asciiName = Str::ascii(trim($name));
        $cleanName = preg_replace('/[^A-Za-z0-9]+/', ' ', $asciiName) ?? '';
        $parts = preg_split('/\s+/', trim($cleanName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = array_map(fn (string $part): string => Str::lower($part), $parts);

        if ($parts === []) {
            return 'siswa';
        }

        $base = count($parts) === 1
            ? $parts[0]
            : $parts[0] . '_' . $parts[array_key_last($parts)];

        return Str::substr($base, 0, 145);
    }
}
