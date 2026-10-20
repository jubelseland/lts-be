<?php

namespace App\Repositories\Eloquent;

use App\Models\TrainingSession;
use App\Models\User;
use App\Repositories\Contracts\TrainingSessionRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentTrainingSessionRepository implements TrainingSessionRepositoryInterface
{
    /** @return LengthAwarePaginator<int, TrainingSession> */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = TrainingSession::query()
            ->where('training_sessions.tenant_id', $user->tenant_id)
            ->with(['squad', 'coachProfile.employee', 'scheduleTemplate']);

        if (isset($filters['squad_id'])) {
            $query->where('squad_id', $filters['squad_id']);
        }

        if (isset($filters['coach_profile_id'])) {
            $query->where('coach_profile_id', $filters['coach_profile_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['from'])) {
            $query->whereDate('session_date', '>=', $filters['from']);
        }

        if (isset($filters['to'])) {
            $query->whereDate('session_date', '<=', $filters['to']);
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['session_date', 'start_time', 'created_at'], true)) {
            $column = 'session_date';
            $direction = 'asc';
        }

        return $query->orderBy($column, $direction)->orderBy('start_time')->paginate($perPage)->withQueryString();
    }

    public function findByTenant(User $user, string $id): ?TrainingSession
    {
        return TrainingSession::query()
            ->where('training_sessions.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with(['squad', 'coachProfile.employee', 'scheduleTemplate'])
            ->first();
    }

    public function findByTemplateAndDate(string $templateId, string $date): ?TrainingSession
    {
        return TrainingSession::query()
            ->withoutGlobalScopes()
            ->where('schedule_template_id', $templateId)
            ->whereDate('session_date', $date)
            ->first();
    }

    public function findCustomForOwnerAndDate(string $tenantId, ?string $squadId, ?string $tournamentTeamId, string $date): ?TrainingSession
    {
        $query = TrainingSession::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('schedule_template_id')
            ->whereDate('session_date', $date);

        if ($squadId !== null) {
            return $query->where('squad_id', $squadId)->first();
        }

        if ($tournamentTeamId !== null) {
            return $query->where('tournament_team_id', $tournamentTeamId)->first();
        }

        return null;
    }

    /** @return Collection<int, TrainingSession> */
    public function forSquadsInRange(string $tenantId, array $squadIds, string $from, string $to): Collection
    {
        if ($squadIds === []) {
            return collect();
        }

        return TrainingSession::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('squad_id', $squadIds)
            ->whereDate('session_date', '>=', $from)
            ->whereDate('session_date', '<=', $to)
            ->with(['squad', 'coachProfile.employee'])
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();
    }

    /** @return Collection<int, TrainingSession> */
    public function forCoachInRange(string $tenantId, string $coachProfileId, string $from, string $to): Collection
    {
        return TrainingSession::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('coach_profile_id', $coachProfileId)
            ->whereDate('session_date', '>=', $from)
            ->whereDate('session_date', '<=', $to)
            ->with(['squad', 'coachProfile.employee'])
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();
    }

    public function create(array $attributes): TrainingSession
    {
        return TrainingSession::query()->create($attributes)->load(['squad', 'coachProfile.employee', 'scheduleTemplate']);
    }

    public function update(TrainingSession $session, array $attributes): TrainingSession
    {
        $session->update($attributes);

        return $session->refresh()->load(['squad', 'coachProfile.employee', 'scheduleTemplate']);
    }

    /** @return Collection<int, TrainingSession> */
    public function cancelScheduledInRange(string $tenantId, string $from, string $to, ?string $squadId, string $reason): Collection
    {
        $query = TrainingSession::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', TrainingSession::STATUS_SCHEDULED)
            ->whereDate('session_date', '>=', $from)
            ->whereDate('session_date', '<=', $to);

        if ($squadId !== null) {
            $query->where('squad_id', $squadId);
        }

        $sessions = $query->clone()->with(['squad', 'coachProfile.employee.user'])->get();

        if ($sessions->isNotEmpty()) {
            $sessions->each(function (TrainingSession $session) use ($reason): void {
                $session->update([
                    'status' => TrainingSession::STATUS_CANCELLED,
                    'notes' => $reason,
                ]);
            });
        }

        return $sessions;
    }
}
