<?php

namespace App\Imports;

use App\Enums\ImportKind;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Menyimpan sementara baris import yang bermasalah supaya pengguna dapat
 * mengunduhnya, memperbaikinya, lalu mengimpor ulang.
 */
class ImportErrorReport
{
    /**
     * @param  array<int, array{row_number: int, source: array<string, mixed>, errors: array<int, string>}>  $rows
     */
    public function store(ImportKind $kind, User $user, array $rows): ?string
    {
        if ($rows === []) {
            return null;
        }

        $token = (string) Str::uuid();

        Cache::put(
            $this->cacheKey($user, $token),
            ['kind' => $kind->value, 'rows' => $rows],
            now()->addMinutes((int) config('imports.error_report_ttl_minutes', 120)),
        );

        return $token;
    }

    /**
     * @return array{kind: ImportKind, rows: array<int, array{row_number: int, source: array<string, mixed>, errors: array<int, string>}>}|null
     */
    public function retrieve(User $user, string $token): ?array
    {
        $payload = Cache::get($this->cacheKey($user, $token));

        if (! is_array($payload)) {
            return null;
        }

        $kind = ImportKind::tryFrom((string) ($payload['kind'] ?? ''));

        if (! $kind instanceof ImportKind) {
            return null;
        }

        return ['kind' => $kind, 'rows' => $payload['rows'] ?? []];
    }

    private function cacheKey(User $user, string $token): string
    {
        return 'import-error-report:' . $user->getKey() . ':' . $token;
    }
}
