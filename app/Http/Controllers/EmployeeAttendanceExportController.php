<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeAttendanceExport;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeAttendanceExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeAttendanceResource::canViewAny(), 403);

        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        return Excel::download(
            new EmployeeAttendanceExport($user, $validated['date_from'] ?? null, $validated['date_until'] ?? null),
            'absensi-official-pelatih.xlsx',
        );
    }
}
