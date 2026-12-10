<?php

namespace App\Http\Controllers;

use App\Exports\ScholarshipStudentExport;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Models\StudentScholarship;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ScholarshipStudentExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && ScholarshipResource::canViewAny(), 403);

        $validated = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.scholarship_id.value' => ['nullable', 'uuid'],
            'filters.is_active.value' => ['nullable', 'in:0,1'],
            'filters.age_class_id.value' => ['nullable', 'uuid'],
            'filters.squad_id.value' => ['nullable', 'uuid'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $query = StudentScholarship::query()->where('tenant_id', $user->tenant_id);
        $dateRange = data_get($validated, 'filters.date_range', [
            'date_from' => $validated['date_from'] ?? null,
            'date_until' => $validated['date_until'] ?? null,
        ]);
        ScholarshipStudents::applyDateRangeFilter($query, $dateRange);

        $scholarshipId = data_get($validated, 'filters.scholarship_id.value');
        if (is_string($scholarshipId)) {
            $query->where('scholarship_id', $scholarshipId);
        }

        $activeStatus = data_get($validated, 'filters.is_active.value');
        if (is_string($activeStatus)) {
            $query->where('is_active', $activeStatus === '1');
        }

        ScholarshipStudents::applyAgeClassFilter($query, data_get($validated, 'filters.age_class_id.value'));
        ScholarshipStudents::applySquadFilter($query, data_get($validated, 'filters.squad_id.value'));

        return Excel::download(new ScholarshipStudentExport($query), 'penerima-beasiswa.xlsx');
    }
}
