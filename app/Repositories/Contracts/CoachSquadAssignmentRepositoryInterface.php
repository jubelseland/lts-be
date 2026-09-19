<?php

namespace App\Repositories\Contracts;

use App\Models\CoachSquadAssignment;

interface CoachSquadAssignmentRepositoryInterface
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): CoachSquadAssignment;

    public function activeForSquad(string $squadId): ?CoachSquadAssignment;

    public function activeHeadCoach(string $squadId): ?CoachSquadAssignment;

    public function activeAssignmentFor(string $squadId, string $coachProfileId): ?CoachSquadAssignment;
}
