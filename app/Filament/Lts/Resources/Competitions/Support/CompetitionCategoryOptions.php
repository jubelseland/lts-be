<?php

namespace App\Filament\Lts\Resources\Competitions\Support;

use App\Enums\CompetitionStatus;
use App\Models\CompetitionCategory;
use Filament\Forms\Components\Select;

class CompetitionCategoryOptions
{
    public static function searchableSelect(): Select
    {
        return Select::make('competition_category_id')
            ->label('Kelompok usia')
            ->required()
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => CompetitionCategory::query()
                ->whereHas('competition', fn ($query) => $query->whereIn('status', [CompetitionStatus::Draft, CompetitionStatus::Registration]))
                ->where(fn ($query) => $query
                    ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')
                    ->orWhereHas('competition', fn ($competitionQuery) => $competitionQuery->where('name', 'like', '%' . addcslashes($search, '%_') . '%')))
                ->with('competition')
                ->orderBy('name')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (CompetitionCategory $category): array => [
                    $category->getKey() => $category->competition->name . ' — ' . $category->name,
                ])->all())
            ->getOptionLabelUsing(fn (?string $value): ?string => $value ? self::label($value) : null);
    }

    private static function label(string $categoryId): ?string
    {
        $category = CompetitionCategory::query()->with('competition')->whereKey($categoryId)->first();

        return $category ? $category->competition->name . ' — ' . $category->name : null;
    }
}
