<?php

namespace App\Jobs;

use App\Models\TrainingSession;
use App\Services\NotificationService;
use App\Support\TenantTimezone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AutoCompleteOpenedTrainingSessions implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(?NotificationService $notifications = null): void
    {
        $notifications ??= app(NotificationService::class);
        $now = now();

        TrainingSession::query()
            ->with('tenant.settings')
            ->where('status', TrainingSession::STATUS_SCHEDULED)
            ->whereNotNull('attendance_opened_at')
            ->get()
            ->each(function (TrainingSession $session) use ($now, $notifications): void {
                $timezone = TenantTimezone::forTenant($session->tenant);
                $localNow = $now->copy()->setTimezone($timezone);
                $openedAt = $session->attendance_opened_at?->copy()->setTimezone($timezone);

                if ($openedAt === null || ! $localNow->isSameDay($openedAt) || $localNow->lt($localNow->copy()->setTime(18, 0))) {
                    return;
                }

                $closed = TrainingSession::query()
                    ->whereKey($session->id)
                    ->where('status', TrainingSession::STATUS_SCHEDULED)
                    ->whereNotNull('attendance_opened_at')
                    ->whereNull('attendance_closed_at')
                    ->update(['attendance_closed_at' => $now]);

                $completed = TrainingSession::query()
                    ->whereKey($session->id)
                    ->where('status', TrainingSession::STATUS_SCHEDULED)
                    ->whereNotNull('attendance_opened_at')
                    ->update(['status' => TrainingSession::STATUS_COMPLETED]);

                if ($closed > 0 || $completed > 0) {
                    $notifications->notifyTrainingSessionChange($session->refresh(), 'completed', push: false);
                }
            });
    }
}
