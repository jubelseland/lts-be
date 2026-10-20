<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachSquadAssignment;
use App\Models\Notification;
use App\Models\Student;
use App\Models\TournamentRoster;
use App\Models\TrainingSession;
use App\Models\User;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class NotificationService
{
    public function __construct(
        private NotificationRepositoryInterface $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Notification>
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureTenant($user);

        return $this->notifications->paginateForUser(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? '-created_at'),
        );
    }

    public function markAsRead(User $user, string $id): void
    {
        $this->ensureTenant($user);
        $notification = $this->notifications->findForUser($user, $id);

        if ($notification === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Notifikasi tidak ditemukan', 404);
        }

        $this->notifications->markAsRead($notification);
    }

    public function unreadCount(User $user): int
    {
        $this->ensureTenant($user);

        return $this->notifications->unreadCount($user);
    }

    public function markAllAsRead(User $user): int
    {
        $this->ensureTenant($user);

        return $this->notifications->markAllAsRead($user);
    }

    /**
     * @param  string|array{id?: string|null, en?: string|null}  $title
     * @param  string|array{id?: string|null, en?: string|null}  $message
     * @param  array<string, mixed>|null  $data
     */
    public function create(User $recipient, string $type, string | array $title, string | array $message, ?array $data = null, ?Model $source = null): Notification
    {
        $this->ensureTenant($recipient);

        return Notification::query()->create([
            'tenant_id' => $recipient->tenant_id,
            'user_id' => $recipient->getKey(),
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'source_type' => $source === null ? null : $source::class,
            'source_id' => $source?->getKey(),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  iterable<User>  $recipients
     * @param  string|array{id?: string|null, en?: string|null}  $title
     * @param  string|array{id?: string|null, en?: string|null}  $message
     * @param  array<string, mixed>|null  $data
     */
    public function createForUsers(iterable $recipients, string $type, string | array $title, string | array $message, ?array $data = null, ?Model $source = null): void
    {
        collect($recipients)
            ->filter(fn (mixed $recipient): bool => $recipient instanceof User)
            ->unique(fn (User $recipient): string => (string) $recipient->getKey())
            ->each(fn (User $recipient): Notification => $this->create($recipient, $type, $title, $message, $data, $source));
    }

    /** @return Collection<int, User> */
    public function usersWithRole(string $tenantId, string $roleCode): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereExists(function ($roleQuery) use ($tenantId, $roleCode): void {
                $roleQuery
                    ->selectRaw('1')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('roles.tenant_id', $tenantId)
                    ->where('roles.code', $roleCode);
            })
            ->get();
    }

    /** @return Collection<int, User> */
    public function admins(string $tenantId): Collection
    {
        return $this->usersWithRole($tenantId, 'admin');
    }

    /** @return Collection<int, User> */
    public function marketplaceOrderReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'marketplace.order.view'))
            ->merge($this->usersWithPermission($tenantId, 'marketplace.order.complete'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function injuryReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'injury.view'))
            ->merge($this->usersWithPermission($tenantId, 'injury.update'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function coachAttendanceReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'coach_attendance.view'))
            ->merge($this->usersWithPermission($tenantId, 'coach_attendance.override'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function employeeAttendanceReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'employee_attendance.view'))
            ->merge($this->usersWithPermission($tenantId, 'employee_attendance.override'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function financePaymentReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'finance_payment.view'))
            ->merge($this->usersWithPermission($tenantId, 'finance_payment.record'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function usersWithPermission(string $tenantId, string $permissionCode): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereExists(function ($permissionQuery) use ($tenantId, $permissionCode): void {
                $permissionQuery
                    ->selectRaw('1')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
                    ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('roles.tenant_id', $tenantId)
                    ->where('permissions.code', $permissionCode);
            })
            ->get();
    }

    /** @return Collection<int, User> */
    public function studentReviewers(Student $student): Collection
    {
        $squadIds = $student->squadMemberships()->active()->pluck('squad_id');

        return CoachSquadAssignment::query()
            ->where('tenant_id', $student->tenant_id)
            ->whereIn('squad_id', $squadIds)
            ->active()
            ->with('coachProfile.employee.user')
            ->get()
            ->map(fn (CoachSquadAssignment $assignment): ?User => $assignment->coachProfile?->employee?->user)
            ->filter()
            ->merge($this->usersWithPermission((string) $student->tenant_id, 'student_leave.review'))
            ->merge($this->studentLeaveAdminReviewers((string) $student->tenant_id))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function studentLeaveAdminReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'student_leave.admin_approve'))
            ->merge($this->usersWithPermission($tenantId, 'student_leave.admin_reject'))
            ->values()
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    public function employeeLeaveReviewers(string $tenantId): Collection
    {
        return $this->admins($tenantId)
            ->merge($this->usersWithPermission($tenantId, 'employee_leave.approve'))
            ->merge($this->usersWithPermission($tenantId, 'employee_leave.reject'))
            ->unique('id')
            ->values();
    }

    public function studentUser(Student $student): ?User
    {
        return $student->user;
    }

    /** @return Collection<int, User> */
    public function trainingSessionRecipients(TrainingSession $session): Collection
    {
        $session->loadMissing([
            'coachProfile.employee.user',
            'squad.coachAssignments.coachProfile.employee.user',
            'tournamentTeam.squad.coachAssignments.coachProfile.employee.user',
        ]);
        $recipients = $this->admins((string) $session->tenant_id);

        if ($session->coachProfile?->employee?->user instanceof User) {
            $recipients->push($session->coachProfile->employee->user);
        }

        $assignments = $session->squad?->coachAssignments
            ?? $session->tournamentTeam?->squad?->coachAssignments
            ?? collect();

        $assignments
            ->filter(fn (CoachSquadAssignment $assignment): bool => $assignment->is_active && $assignment->ends_at === null)
            ->each(fn (CoachSquadAssignment $assignment): mixed => $recipients->push($assignment->coachProfile?->employee?->user));

        if ($session->squad_id !== null) {
            Student::query()
                ->where('tenant_id', $session->tenant_id)
                ->whereHas('squadMemberships', fn ($query) => $query->where('squad_id', $session->squad_id)->active())
                ->with('user')
                ->get()
                ->each(fn (Student $student): mixed => $recipients->push($student->user));
        }

        if ($session->tournament_team_id !== null) {
            TournamentRoster::query()
                ->where('tenant_id', $session->tenant_id)
                ->where('tournament_team_id', $session->tournament_team_id)
                ->with('student.user')
                ->get()
                ->each(fn (TournamentRoster $roster): mixed => $recipients->push($roster->student?->user));
        }

        return $recipients->filter(fn (mixed $recipient): bool => $recipient instanceof User)->unique('id')->values();
    }

    public function notifyTrainingSessionChange(TrainingSession $session, string $action, ?User $actor = null): void
    {
        $context = $this->trainingSessionContext($session);
        $title = match ($action) {
            'attendance_opened' => ['id' => 'Absensi sesi latihan dibuka', 'en' => 'Training session attendance opened'],
            'attendance_closed' => ['id' => 'Absensi sesi latihan ditutup', 'en' => 'Training session attendance closed'],
            'completed' => ['id' => 'Sesi latihan selesai', 'en' => 'Training session completed'],
            'cancelled' => ['id' => 'Sesi latihan dibatalkan', 'en' => 'Training session cancelled'],
            'extra' => ['id' => 'Sesi latihan tambahan', 'en' => 'Additional training session'],
            default => ['id' => 'Jadwal latihan berubah', 'en' => 'Training schedule changed'],
        };
        $message = match ($action) {
            'attendance_opened' => ['id' => 'Absensi sesi latihan pada ' . $session->session_date?->toDateString() . ' telah dibuka.', 'en' => 'Attendance for the training session on ' . $session->session_date?->toDateString() . ' has been opened.'],
            'attendance_closed' => ['id' => 'Absensi sesi latihan pada ' . $session->session_date?->toDateString() . ' telah ditutup.', 'en' => 'Attendance for the training session on ' . $session->session_date?->toDateString() . ' has been closed.'],
            'completed' => ['id' => 'Sesi latihan pada ' . $session->session_date?->toDateString() . ' telah selesai.', 'en' => 'The training session on ' . $session->session_date?->toDateString() . ' has been completed.'],
            'cancelled' => ['id' => 'Sesi latihan pada ' . $session->session_date?->toDateString() . ' dibatalkan.', 'en' => 'The training session on ' . $session->session_date?->toDateString() . ' was cancelled.'],
            'extra' => ['id' => 'Ada sesi latihan tambahan pada ' . $session->session_date?->toDateString() . '.', 'en' => 'There is an additional training session on ' . $session->session_date?->toDateString() . '.'],
            default => ['id' => 'Jadwal latihan pada ' . $session->session_date?->toDateString() . ' berubah.', 'en' => 'The training schedule on ' . $session->session_date?->toDateString() . ' has changed.'],
        };

        $message = [
            'id' => $message['id'] . ' ' . $context['summary'],
            'en' => $message['en'] . ' ' . $context['summary'],
        ];
        $actorName = $actor?->getFilamentName() ?? match ($action) {
            'completed' => 'Sistem otomatis',
            'extra' => 'Sistem penjadwalan',
            default => 'Sistem SSB',
        };
        $actorLabel = $actor instanceof User ? 'Pelaku aktivitas' : 'Sumber aktivitas';
        $message = [
            'id' => $message['id'] . ' Dilakukan oleh: ' . $actorName . '.',
            'en' => $message['en'] . ' Performed by: ' . $actorName . '.',
        ];
        $title = [
            'id' => $title['id'] . ' · ' . $context['team_name'],
            'en' => $title['en'] . ' · ' . $context['team_name'],
        ];

        $this->createForUsers(
            $this->trainingSessionRecipients($session),
            'training_schedule_changed',
            $title,
            $message,
            [
                'training_session_id' => (string) $session->id,
                'action' => $action,
                'status' => $session->status,
                ...$context,
                'actor_name' => $actorName,
                'actor_label' => $actorLabel,
            ],
            $session,
        );
    }

    /**
     * @return array{team_name: string, coach_name: string, session_date: string, time_range: string, location: string, summary: string}
     */
    public function trainingSessionContext(TrainingSession $session): array
    {
        $session->loadMissing([
            'coachProfile.employee',
            'squad.coachAssignments.coachProfile.employee',
            'tournamentTeam.squad.coachAssignments.coachProfile.employee',
        ]);

        $coachNames = collect([
            $session->coachProfile?->employee?->full_name,
        ]);

        $assignments = $session->squad?->coachAssignments
            ?? $session->tournamentTeam?->squad?->coachAssignments
            ?? collect();

        $assignments
            ->filter(fn (CoachSquadAssignment $assignment): bool => $assignment->is_active && $assignment->ends_at === null)
            ->each(function (CoachSquadAssignment $assignment) use ($coachNames): void {
                $assignment->loadMissing('coachProfile.employee');
                $coachNames->push($assignment->coachProfile?->employee?->full_name);
            });

        $coachName = $coachNames
            ->filter()
            ->unique()
            ->implode(', ');
        $teamName = $session->squad?->name ?? $session->tournamentTeam?->name ?? 'Tim belum ditentukan';
        $coachName = $coachName !== '' ? $coachName : 'Coach belum ditentukan';
        $date = $session->session_date?->toDateString() ?? '-';
        $startTime = filled($session->start_time) ? substr((string) $session->start_time, 0, 5) : '-';
        $endTime = filled($session->end_time) ? substr((string) $session->end_time, 0, 5) : '-';
        $location = filled($session->location) ? (string) $session->location : 'Lokasi belum ditentukan';

        return [
            'team_name' => (string) $teamName,
            'coach_name' => $coachName,
            'session_date' => $date,
            'time_range' => $startTime . ' - ' . $endTime,
            'location' => $location,
            'summary' => 'Tim: ' . $teamName . '; Coach: ' . $coachName . '; Tanggal: ' . $date . '; Jam: ' . $startTime . ' - ' . $endTime . '; Lokasi: ' . $location . '.',
        ];
    }

    public function delete(User $user, string $id): void
    {
        $this->ensureTenant($user);
        $notification = $this->notifications->findForUser($user, $id);

        if ($notification === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Notifikasi tidak ditemukan', 404);
        }

        $this->notifications->delete($notification);
    }

    public function deleteAll(User $user): int
    {
        $this->ensureTenant($user);

        return $this->notifications->deleteAllForUser($user);
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }
    }
}
