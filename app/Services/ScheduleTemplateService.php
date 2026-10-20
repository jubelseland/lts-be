<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachProfile;
use App\Models\Squad;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Repositories\Contracts\TrainingScheduleTemplateRepositoryInterface;
use App\Support\TenantTimezone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ScheduleTemplateService
{
    public function __construct(
        private TrainingScheduleTemplateRepositoryInterface $templates,
        private TrainingSessionGenerator $generator,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, TrainingScheduleTemplate>
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureTenant($user);
        $this->ensureCanView($user);

        return $this->templates->paginateForTenant(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? 'day_of_week'),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $user, array $attributes): TrainingScheduleTemplate
    {
        $this->ensureTenant($user);
        $this->ensureCanManage($user, 'schedule.create');
        $attributes = $this->normalizeTranslatedAttributes($attributes);

        $squad = isset($attributes['squad_id']) ? Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['squad_id'])->first() : null;
        $tournamentTeam = isset($attributes['tournament_team_id']) ? TournamentTeam::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['tournament_team_id'])->first() : null;
        $coach = isset($attributes['coach_profile_id']) ? CoachProfile::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['coach_profile_id'])->first() : null;

        if (($squad === null) === ($tournamentTeam === null)) {
            throw new ApiException('SCHEDULE_OWNER_INVALID', 'Schedule harus memiliki tepat satu Squad atau Tournament Team', 422);
        }

        $attributes = $this->applyPeriodDates($user, $attributes);
        if ($squad !== null && ! isset($attributes['coach_profile_id'])) {
            $attributes['coach_profile_id'] = $this->activeCoach($squad, (string) ($attributes['starts_on'] ?? TenantTimezone::todayForUser($user)->toDateString()))?->getKey();
        }
        $attributes['tenant_id'] = $user->tenant_id;
        $attributes['is_active'] = $attributes['is_active'] ?? true;
        $this->assertConflict($user, $attributes);

        return DB::transaction(function () use ($attributes): TrainingScheduleTemplate {
            $template = $this->templates->create($attributes);
            $this->generator->generateForTemplate($template);

            return $template->refresh()->load(['squad', 'coachProfile.employee', 'trainingPeriod']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, string $id, array $attributes): TrainingScheduleTemplate
    {
        $this->ensureTenant($user);
        $this->ensureCanManage($user, 'schedule.update');
        $attributes = $this->normalizeTranslatedAttributes($attributes);

        $template = $this->templates->findByTenant($user, $id);

        if ($template === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Template jadwal tidak ditemukan', 404);
        }

        if (array_key_exists('squad_id', $attributes) || array_key_exists('tournament_team_id', $attributes)) {
            $ownerSquad = $attributes['squad_id'] ?? $template->squad_id;
            $ownerTeam = $attributes['tournament_team_id'] ?? $template->tournament_team_id;
            if (($ownerSquad === null) === ($ownerTeam === null)) {
                throw new ApiException('SCHEDULE_OWNER_INVALID', 'Schedule harus memiliki tepat satu owner', 422);
            }
        }
        if (isset($attributes['squad_id']) && Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['squad_id'])->doesntExist()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad jadwal tidak ditemukan', 404);
        }
        if (isset($attributes['tournament_team_id']) && TournamentTeam::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['tournament_team_id'])->doesntExist()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Tournament Team jadwal tidak ditemukan', 404);
        }
        if (isset($attributes['coach_profile_id']) && CoachProfile::query()->where('tenant_id', $user->tenant_id)->whereKey($attributes['coach_profile_id'])->doesntExist()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Coach jadwal tidak ditemukan', 404);
        }
        $candidate = $this->applyPeriodDates($user, array_merge($template->toArray(), $attributes));
        if (($candidate['squad_id'] ?? null) !== null) {
            $squad = Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($candidate['squad_id'])->first();
            $attributes['coach_profile_id'] = $this->activeCoach($squad, (string) ($candidate['starts_on'] ?? TenantTimezone::todayForUser($user)->toDateString()))?->getKey();
            $attributes['starts_on'] = $candidate['starts_on'];
            $attributes['ends_on'] = $candidate['ends_on'];
        }
        $this->assertConflict($user, $candidate, $template->id);

        return DB::transaction(function () use ($template, $attributes): TrainingScheduleTemplate {
            $updated = $this->templates->update($template, $attributes);
            $this->generator->generateForTemplate($updated);

            return $updated;
        });
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeTranslatedAttributes(array $attributes): array
    {
        foreach (['training_focus', 'training_focus_description'] as $attribute) {
            $localizedAttribute = $attribute . '_id';

            if (array_key_exists($localizedAttribute, $attributes) && ! array_key_exists($attribute, $attributes)) {
                $attributes[$attribute] = $attributes[$localizedAttribute];
            }

            unset($attributes[$localizedAttribute]);
        }

        return $attributes;
    }

    private function ensureCanView(User $user): void
    {
        if (! $user->hasPermission('schedule.view')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat template jadwal', 403);
        }
    }

    private function ensureCanManage(User $user, string $permission): void
    {
        if (! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola template jadwal', 403);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function assertConflict(User $user, array $attributes, ?string $except = null): void
    {
        $ownerColumn = ($attributes['tournament_team_id'] ?? null) !== null ? 'tournament_team_id' : 'squad_id';
        $ownerId = $attributes[$ownerColumn] ?? null;
        if ($ownerId === null) {
            return;
        }
        $query = TrainingScheduleTemplate::query()->where('tenant_id', $user->tenant_id)->where($ownerColumn, $ownerId)->where('day_of_week', $attributes['day_of_week'])->where('start_time', '<', $attributes['end_time'])->where('end_time', '>', $attributes['start_time'])->whereDate('starts_on', '<=', $attributes['ends_on'])->whereDate('ends_on', '>=', $attributes['starts_on']);
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw new ApiException('SCHEDULE_TEAM_OVERLAP', 'Jadwal Squad atau Tournament Team overlap', 422);
        }

        if (($attributes['coach_profile_id'] ?? null) !== null) {
            $coachQuery = TrainingScheduleTemplate::query()->where('tenant_id', $user->tenant_id)->where('coach_profile_id', $attributes['coach_profile_id'])->where('day_of_week', $attributes['day_of_week'])->where('start_time', '<', $attributes['end_time'])->where('end_time', '>', $attributes['start_time'])->whereDate('starts_on', '<=', $attributes['ends_on'])->whereDate('ends_on', '>=', $attributes['starts_on']);
            if ($except !== null) {
                $coachQuery->where('id', '!=', $except);
            }
            if ($coachQuery->exists()) {
                throw new ApiException('SCHEDULE_COACH_OVERLAP', 'Jadwal Coach overlap', 422);
            }
        }
    }

    /** @param array<string, mixed> $attributes */
    private function applyPeriodDates(User $user, array $attributes): array
    {
        $periodId = $attributes['training_period_id'] ?? null;
        $isSquadSchedule = ($attributes['squad_id'] ?? null) !== null;

        if ($periodId === null && $isSquadSchedule) {
            $periodId = TrainingPeriod::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('is_active', true)
                ->value('id');

            if ($periodId === null) {
                throw new ApiException('TRAINING_PERIOD_ACTIVE_NOT_FOUND', 'Belum ada periode akademik aktif untuk jadwal ini', 422);
            }
        }

        if ($periodId === null) {
            return $attributes;
        }

        $period = TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($periodId)
            ->first();

        if ($period === null) {
            throw new ApiException('TRAINING_PERIOD_NOT_FOUND', 'Periode akademik tidak ditemukan', 404);
        }

        $attributes['training_period_id'] = $period->getKey();
        $attributes['starts_on'] = $period->start_date->toDateString();
        $attributes['ends_on'] = $period->end_date->toDateString();

        return $attributes;
    }

    private function activeCoach(?Squad $squad, string $date): ?CoachProfile
    {
        if ($squad === null) {
            return null;
        }

        $date = Carbon::parse($date)->toDateString();
        $assignment = $squad->coachAssignments()
            ->with('coachProfile')
            ->active()
            ->orderByDesc('assignment_type')
            ->whereDate('starts_at', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $date);
            })
            ->first();

        return $assignment?->coachProfile;
    }
}
