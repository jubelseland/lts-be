<?php

namespace App\Services;

use App\Events\TrainingScheduleChanged;
use App\Models\CoachSquadAssignment;
use App\Models\TenantSetting;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use App\Repositories\Contracts\TrainingScheduleTemplateRepositoryInterface;
use App\Repositories\Contracts\TrainingSessionRepositoryInterface;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class TrainingSessionGenerator
{
    public function __construct(
        private TrainingScheduleTemplateRepositoryInterface $templates,
        private TrainingSessionRepositoryInterface $sessions,
        private CalendarAvailabilityService $calendar,
        private NotificationService $notifications,
    ) {}

    public function generateForTenant(string $tenantId): int
    {
        $created = collect();

        foreach ($this->templates->activeForTenant($tenantId) as $template) {
            $created = $created->concat($this->createSessionsForTemplate($template));
        }

        $this->notifications->notifyTrainingSessionBatch($created, 'generated');

        return $created->count();
    }

    public function generateForTemplate(TrainingScheduleTemplate $template): int
    {
        $created = $this->createSessionsForTemplate($template);

        $this->notifications->notifyTrainingSessionBatch($created, 'generated');

        return $created->count();
    }

    /**
     * Creates the sessions without notifying anyone; callers send one summary for the whole batch.
     *
     * @return Collection<int, TrainingSession>
     */
    private function createSessionsForTemplate(TrainingScheduleTemplate $template): Collection
    {
        $created = collect();
        $from = $template->starts_on->toDateString();
        $to = $template->ends_on->toDateString();

        if ($template->training_period_id !== null && $template->trainingPeriod !== null) {
            $from = max($from, $template->trainingPeriod->start_date->toDateString());
            $to = min($to, $template->trainingPeriod->end_date->toDateString());
        }

        foreach ($this->dates($from, $to) as $date) {
            $session = $this->generateSlot($template, $date);

            if ($session instanceof TrainingSession) {
                $created->push($session);
            }
        }

        return $created;
    }

    public function tenantToday(string $tenantId): string
    {
        $timezone = TenantSetting::query()
            ->where('tenant_id', $tenantId)
            ->value('timezone') ?: TenantTimezone::DEFAULT;

        return CarbonImmutable::now($timezone)->toDateString();
    }

    public function notifyChange(TrainingSession $session, string $action): void
    {
        event(new TrainingScheduleChanged($session, $action));

        $this->notifications->notifyTrainingSessionChange($session, $action);
    }

    /**
     * @param  Collection<int, TrainingSession>  $sessions
     * @param  'cancelled'  $action
     */
    public function notifyBatchChange(Collection $sessions, string $action, ?string $reason = null): void
    {
        $sessions->each(fn (TrainingSession $session): mixed => event(new TrainingScheduleChanged($session, $action)));

        $this->notifications->notifyTrainingSessionBatch($sessions, $action, $reason);
    }

    private function generateSlot(TrainingScheduleTemplate $template, string $date): ?TrainingSession
    {
        $carbon = CarbonImmutable::parse($date);

        if (! $template->coversDate($carbon) || $carbon->dayOfWeekIso !== (int) $template->day_of_week) {
            return null;
        }

        if ($this->calendar->blocksTraining((string) $template->tenant_id, $date)) {
            return null;
        }

        if ($this->sessions->findCustomForOwnerAndDate(
            (string) $template->tenant_id,
            $template->squad_id,
            $template->tournament_team_id,
            $date,
        ) !== null) {
            return null;
        }

        if ($this->sessions->findByTemplateAndDate((string) $template->id, $date) !== null) {
            return null;
        }

        $session = $this->sessions->create([
            'tenant_id' => $template->tenant_id,
            'schedule_template_id' => $template->id,
            'training_period_id' => $template->training_period_id,
            'squad_id' => $template->squad_id,
            'tournament_team_id' => $template->tournament_team_id,
            'coach_profile_id' => $template->coach_profile_id ?: $this->coachForTemplate($template, $date),
            'session_date' => $date,
            'start_time' => $template->start_time,
            'end_time' => $template->end_time,
            'location' => $template->location,
            'training_focus' => $template->training_focus,
            'training_focus_description' => $template->training_focus_description,
            'status' => TrainingSession::STATUS_SCHEDULED,
        ]);
        event(new TrainingScheduleChanged($session, 'extra'));

        return $session;
    }

    /** @return list<string> */
    private function dates(string $from, string $to): array
    {
        $dates = [];
        $cursor = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);

        while ($cursor->lessThanOrEqualTo($end)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    private function coachForTemplate(TrainingScheduleTemplate $template, string $date): ?string
    {
        if ($template->squad_id === null) {
            return null;
        }

        return CoachSquadAssignment::query()
            ->where('squad_id', $template->squad_id)
            ->active()
            ->orderByDesc('assignment_type')
            ->whereDate('starts_at', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $date);
            })
            ->value('coach_profile_id');
    }
}
