<?php

namespace App\Http\Controllers;

use App\Exports\StudentExport;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudentExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && StudentResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.squad_id.value' => ['nullable', 'uuid'],
            'filters.age_group.value' => ['nullable', 'in:' . implode(',', array_keys(StudentResource::ageGroupOptions()))],
            'filters.registration_status.value' => ['nullable', 'in:submitted,under_review,accepted,rejected,waitlisted'],
            'filters.player_status.value' => ['nullable', 'in:pending,active,inactive,alumni'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.from' => ['nullable', 'date'],
            'filters.date_range.until' => ['nullable', 'date', 'after_or_equal:filters.date_range.from'],
        ]);

        return Excel::download(
            new StudentExport($user, $filters['filters'] ?? []),
            'data-siswa.xlsx',
        );
    }
}
