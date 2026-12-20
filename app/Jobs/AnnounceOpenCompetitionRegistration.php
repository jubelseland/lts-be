<?php

namespace App\Jobs;

use App\Enums\CompetitionStatus;
use App\Enums\SubscriptionFeature;
use App\Models\Competition;
use App\Models\Tenant;
use App\Services\SsbWorkflowNotificationService;
use App\Services\SubscriptionAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Tells every SSB that may register for a competition that its registration opened.
 *
 * It runs on the queue because it visits every SSB, and only once, so a failure never repeats the announcement.
 */
final class AnnounceOpenCompetitionRegistration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $competitionId) {}

    public function handle(SsbWorkflowNotificationService $notifications, SubscriptionAccess $subscriptions): void
    {
        $competition = Competition::query()->find($this->competitionId);

        if ($competition?->status !== CompetitionStatus::Registration) {
            return;
        }

        Tenant::query()->where('status', 'active')->lazyById(100)
            ->each(function (Tenant $tenant) use ($competition, $notifications, $subscriptions): void {
                $subscription = $subscriptions->summary($tenant);

                if ($subscription['locked']
                    || ! in_array(SubscriptionFeature::Competition->value, $subscription['features'], true)
                    || ! $tenant->isEligibleForCompetition($competition)) {
                    return;
                }

                $notifications->competitionRegistrationOpened($competition, (string) $tenant->getKey());
            });
    }
}
