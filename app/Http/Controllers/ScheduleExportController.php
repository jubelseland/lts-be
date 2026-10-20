<?php

namespace App\Http\Controllers;

use App\Exports\ScheduleExport;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ScheduleExportController
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && ScheduleResource::canViewAny(), 403);

        $validated = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.squad_id.value' => ['nullable', 'string'],
            'filters.training_period_id.value' => ['nullable', 'string'],
            'filters.day_of_week.value' => ['nullable', 'integer', 'between:1,7'],
            'filters.is_active.value' => ['nullable', 'in:0,1'],
        ]);

        $query = ScheduleResource::applyFilters(
            ScheduleResource::getEloquentQuery(),
            $validated['filters'] ?? [],
        );

        return Excel::download(new ScheduleExport($query), 'data-jadwal.xlsx');
    }
}
