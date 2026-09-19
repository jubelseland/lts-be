<?php

namespace App\Repositories\Eloquent;

use App\Models\CoachSquadAssignment;
use App\Repositories\Contracts\CoachSquadAssignmentRepositoryInterface;

class EloquentCoachSquadAssignmentRepository implements CoachSquadAssignmentRepositoryInterface
{
    public function create(array $attributes): CoachSquadAssignment
    {
        return CoachSquadAssignment::query()->create($attributes)->load(['squad', 'coachProfile.employee']);
    }

    public function activeForSquad(string $squadId): ?CoachSquadAssignment
    {
        return CoachSquadAssignment::query()
            ->where('squad_id', $squadId)
            ->active()
            ->first();
    }

    public function activeHeadCoach(string $squadId): ?CoachSquadAssignment
    {
        return CoachSquadAssignment::query()
            ->where('squad_id', $squadId)
            ->where('assignment_type', CoachSquadAssignment::TYPE_HEAD)
            ->active()
            ->first();
    }

    public function activeAssignmentFor(string $squadId, string $coachProfileId): ?CoachSquadAssignment
    {
        return CoachSquadAssignment::query()
            ->where('squad_id', $squadId)
            ->where('coach_profile_id', $coachProfileId)
            ->active()
            ->first();
    }
}
