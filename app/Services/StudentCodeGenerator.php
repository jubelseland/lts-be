<?php

namespace App\Services;

use App\Models\Tenant;
use App\Support\TenantCodePrefix;
use Illuminate\Support\Facades\DB;
use LogicException;

class StudentCodeGenerator
{
    public function __construct(private TenantCodePrefix $tenantCodePrefix) {}

    public function generate(string $tenantId, ?string $academyName = null): string
    {
        $academyName ??= Tenant::query()->whereKey($tenantId)->value('name');
        $prefix = $this->tenantCodePrefix->fromName($academyName);

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $studentCode = $prefix . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

            if (! DB::table('students')->where('student_code', $studentCode)->exists()) {
                return $studentCode;
            }
        }

        $usedSuffixes = [];

        foreach (DB::table('students')->where('student_code', 'like', $prefix . '%')->pluck('student_code') as $usedCode) {
            $usedSuffixes[(int) substr((string) $usedCode, 2)] = true;
        }

        $startingSuffix = random_int(0, 9999);

        for ($offset = 0; $offset < 10000; $offset++) {
            $suffix = ($startingSuffix + $offset) % 10000;

            if (! isset($usedSuffixes[$suffix])) {
                return $prefix . str_pad((string) $suffix, 4, '0', STR_PAD_LEFT);
            }
        }

        throw new LogicException("All student code suffixes for academy prefix {$prefix} are already in use.");
    }
}
