<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeExport;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeExportController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeResource::canViewAny(), 403);

        return Excel::download(new EmployeeExport($user), 'data-employee.xlsx');
    }
}
