<?php

namespace App\Http\Controllers;

use App\Exports\PlayerAchievementExport;
use App\Filament\App\Resources\PlayerAchievements\PlayerAchievementResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlayerAchievementExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && PlayerAchievementResource::canViewAny(), 403);

        $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.type.value' => ['nullable', 'in:individual,team'],
            'filters.squad_id.value' => ['nullable', 'string'],
            'filters.achievement_type_id.value' => ['nullable', 'string'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
        ]);

        $filters = $request->input('filters', []);
        $query = PlayerAchievementResource::applyFilters(PlayerAchievementResource::getEloquentQuery(), $filters);

        return Excel::download(
            new PlayerAchievementExport($query),
            'data-prestasi.xlsx',
        );
    }
}
