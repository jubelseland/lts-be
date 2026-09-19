<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasPermission('student.view');
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->tenant_id !== $student->tenant_id) {
            return false;
        }

        if ($user->hasRole('siswa')) {
            return (string) $student->user_id === (string) $user->getKey();
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('pelatih')) {
            return $user->coachProfile?->squadAssignments()
                ->active()
                ->whereHas('squad.memberships', fn ($query) => $query
                    ->where('student_id', $student->getKey())
                    ->where('status', 'active'))
                ->exists() ?? false;
        }

        return $user->hasPermission('student.view');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasPermission('student.create');
    }

    public function update(User $user, Student $student): bool
    {
        if (! $this->view($user, $student)) {
            return false;
        }

        return $user->hasRole('siswa')
            ? true
            : $user->hasRole('admin') || $user->hasPermission('student.update');
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->hasRole('admin') || $user->hasPermission('student.update');
    }

    public function restore(User $user, Student $student): bool
    {
        return $this->delete($user, $student);
    }

    public function forceDelete(User $user, Student $student): bool
    {
        return $this->delete($user, $student);
    }
}
