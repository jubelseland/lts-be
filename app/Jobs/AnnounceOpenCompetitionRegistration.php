<?php

namespace App\Jobs;

use App\Enums\CompetitionStatus;
use App\Enums\SubscriptionFeature;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\Tenant;
use App\Services\SsbWorkflowNotificationService;
use App\Services\SubscriptionAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Tells every SSB that may register for a competition that its registration opened, or that age categories were added
 * while it was open. A competition without an open category is not announced, because nobody can register for it yet.
 *
 * It runs on the queue because it visits every SSB, and only once, so a failure never repeats the announcement.
 */
final class AnnounceOpenCompetitionRegistration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  list<string>  $newCategoryIds  Only the categories just added, or empty when registration itself opened. */
    public function __construct(public readonly string $competitionId, public readonly array $newCategoryIds = []) {}

    public function handle(SsbWorkflowNotificationService $notifications, SubscriptionAccess $subscriptions): void
    {
        $competition = Competition::query()->find($this->competitionId);

        if ($competition?->status !== CompetitionStatus::Registration) {
            return;
        }

        $categoryNames = CompetitionCategory::query()
            ->where('competition_id', $competition->getKey())
            ->where('is_active', true)
            ->whereHas('ageGroup', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereDoesntHave('bracket')
            ->when($this->newCategoryIds !== [], fn (Builder $query): Builder => $query->whereKey($this->newCategoryIds))
            ->orderBy('sort_order')
            ->pluck('name')
            ->implode(', ');

        if ($categoryNames === '') {
            return;
        }

        Tenant::query()->where('status', 'active')->lazyById(100)
            ->each(function (Tenant $tenant) use ($competition, $categoryNames, $notifications, $subscriptions): void {
                $subscription = $subscriptions->summary($tenant);

                if ($subscription['locked']
                    || ! in_array(SubscriptionFeature::Competition->value, $subscription['features'], true)
                    || ! $tenant->isEligibleForCompetition($competition)) {
                    return;
                }

                $this->newCategoryIds === []
                    ? $notifications->competitionRegistrationOpened($competition, (string) $tenant->getKey())
                    : $notifications->competitionCategoriesAdded($competition, $categoryNames, (string) $tenant->getKey());
            });
    }
}
