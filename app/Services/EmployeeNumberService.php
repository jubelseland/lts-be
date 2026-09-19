<?php

namespace App\Services;

use App\Models\Employee;

final class EmployeeNumberService
{
    public function nextNumber(string $tenantId, ?string $roleCode = null): string
    {
        return app(NameCodeGenerator::class)->generate(
            Employee::class,
            $roleCode ?? 'official',
            $tenantId,
            'employee_number',
            50,
        );
    }
}
