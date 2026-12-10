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
        $created = 0;
        $templates = $this->templates->activeForTenant($tenantId);

        foreach ($templates as $template) {
            $created += $this->generateForTemplate($template);
        }

        return $created;
    }

    public function generateForTemplate(TrainingScheduleTemplate $template): int
    {
        $created = 0;
        $from = $template->starts_on->toDateString();
        $to = $template->ends_on->toDateString();

        if ($template->training_period_id !== null && $template->trainingPeriod !== null) {
            $from = max($from, $template->trainingPeriod->start_date->toDateString());
            $to = min($to, $template->trainingPeriod->end_date->toDateString());
        }

        foreach ($this->dates($from, $to) as $date) {
            if ($this->generateSlot($template, $date)) {
                $created++;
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

    private function generateSlot(TrainingScheduleTemplate $template, string $date): bool
    {
        $carbon = CarbonImmutable::parse($date);

        if (! $template->coversDate($carbon) || $carbon->dayOfWeekIso !== (int) $template->day_of_week) {
            return false;
        }

        if ($this->calendar->blocksTraining((string) $template->tenant_id, $date)) {
            return false;
        }

        if ($this->sessions->findCustomForOwnerAndDate(
            (string) $template->tenant_id,
            $template->squad_id,
            $template->tournament_team_id,
            $date,
        ) !== null) {
            return false;
        }

        if ($this->sessions->findByTemplateAndDate((string) $template->id, $date) !== null) {
            return false;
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
        $this->notifyChange($session, 'extra');

        return true;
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
