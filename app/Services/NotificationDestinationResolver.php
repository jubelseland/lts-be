<?php

namespace App\Services;

use App\Enums\ImportKind;
use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinancePaymentAttempt;
use App\Models\Injury;
use App\Models\Notification;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class NotificationDestinationResolver
{
    public function forFilament(Notification $notification): ?string
    {
        if ($trainingUrl = $this->trainingSessionNotificationUrl($notification)) {
            return $trainingUrl;
        }

        if ($financeUrl = $this->financePaymentNotificationUrl($notification)) {
            return $financeUrl;
        }

        if ($titleUrl = $this->competitionTitleNotificationUrl($notification)) {
            return $titleUrl;
        }

        $sourceRoutes = [
            'App\\Models\\Announcement' => 'filament.ssb.resources.announcements.view',
            'App\\Models\\FinanceBill' => 'filament.ssb.resources.finance-bills.view',
            'App\\Models\\MarketplaceOrder' => 'filament.ssb.resources.marketplace-orders.view',
        ];

        if ($notification->source_id !== null && isset($sourceRoutes[$notification->source_type])) {
            $routeName = $sourceRoutes[$notification->source_type];

            if (Route::has($routeName)) {
                return route($routeName, ['record' => $notification->source_id]);
            }
        }

        $sourceIndexRoutes = [
            StudentAttendanceEntry::class => 'filament.ssb.resources.student-attendances.index',
            CoachAttendanceEntry::class => 'filament.ssb.resources.coach-attendances.index',
            EmployeeAttendanceEntry::class => 'filament.ssb.resources.employee-attendances.index',
            StudentLeaveRequest::class => 'filament.ssb.resources.student-leaves.index',
            EmployeeLeaveRequest::class => 'filament.ssb.resources.employee-leaves.index',
            Injury::class => 'filament.ssb.resources.injuries.index',
        ];

        if ($notification->source_id !== null && isset($sourceIndexRoutes[$notification->source_type])) {
            $routeName = $sourceIndexRoutes[$notification->source_type];

            if (Route::has($routeName)) {
                return $this->indexUrl($routeName, $this->sourceSearchTerm($notification));
            }
        }

        if ($notification->source_type === TrainingSession::class) {
            $routeName = 'filament.ssb.resources.training-sessions.index';

            return Route::has($routeName) ? route($routeName) : null;
        }

        $routeName = match (true) {
            str_starts_with($notification->type, 'training_schedule_') => 'filament.ssb.resources.training-sessions.index',
            str_starts_with($notification->type, 'student_leave_') => 'filament.ssb.resources.student-leaves.index',
            str_starts_with($notification->type, 'employee_leave_') => 'filament.ssb.resources.employee-leaves.index',
            str_starts_with($notification->type, 'student_injury_') => 'filament.ssb.resources.injuries.index',
            str_starts_with($notification->type, 'finance_') => 'filament.ssb.resources.finance-payment-attempts.index',
            str_starts_with($notification->type, 'marketplace_order_') => 'filament.ssb.resources.marketplace-orders.index',
            $notification->type === 'announcement' => 'filament.ssb.resources.announcements.index',
            str_starts_with($notification->type, 'subscription_') => 'filament.ssb.pages.paket',
            str_starts_with($notification->type, 'student_registration_') => 'filament.ssb.resources.students.index',
            in_array($notification->type, ['competition_registration_opened', 'competition_category_opened'], true) => 'filament.ssb.pages.kompetisi-tersedia',
            str_starts_with($notification->type, 'competition_') => 'filament.ssb.resources.pendaftaran-kompetisi.index',
            str_starts_with($notification->type, 'ssb_withdrawal_') => 'filament.ssb.resources.ssb-wallet-entries.index',
            in_array($notification->type, ['import_completed', 'import_failed'], true) => $this->importRouteName($notification),
            default => null,
        };

        return $routeName !== null ? $this->indexUrl($routeName, $this->sourceSearchTerm($notification)) : null;
    }

    private function importRouteName(Notification $notification): ?string
    {
        $kind = is_array($notification->data) ? ImportKind::tryFrom((string) ($notification->data['kind'] ?? '')) : null;

        return match ($kind) {
            ImportKind::Student => 'filament.ssb.resources.students.index',
            ImportKind::Employee => 'filament.ssb.resources.employees.index',
            ImportKind::GlobalSquadStudent => 'filament.ssb.resources.squads.index',
            null => null,
        };
    }

    private function financePaymentNotificationUrl(Notification $notification): ?string
    {
        if ($notification->type !== 'finance_payment_attempt_created') {
            return null;
        }

        $attempt = $this->notificationSource($notification, FinancePaymentAttempt::class, 'payment_attempt_id', ['financeBill']);
        $routeName = 'filament.ssb.resources.finance-payment-attempts.index';

        if (! $attempt instanceof FinancePaymentAttempt || ! Route::has($routeName)) {
            return null;
        }

        $search = $attempt->financeBill?->student?->name
            ?? $notification->data['subject_name']
            ?? $attempt->financeBill?->invoice_number;

        return $this->indexUrl($routeName, is_string($search) ? $search : null);
    }

    private function competitionTitleNotificationUrl(Notification $notification): ?string
    {
        $routeName = 'filament.ssb.pages.juara-kompetisi';

        if ($notification->type !== 'competition_entry_podium' || ! Route::has($routeName)) {
            return null;
        }

        $entryId = is_array($notification->data) ? ($notification->data['competition_entry_id'] ?? null) : null;

        return route($routeName, filled($entryId) ? ['tim' => (string) $entryId] : []);
    }

    private function trainingSessionNotificationUrl(Notification $notification): ?string
    {
        $session = null;

        if (in_array($notification->type, ['coach_check_in', 'coach_check_out'], true)) {
            $entry = $this->notificationSource($notification, CoachAttendanceEntry::class, 'coach_attendance_id', ['trainingSession.squad']);
            $session = $entry?->trainingSession;
        }

        if ($session === null && (str_starts_with($notification->type, 'training_schedule_') || $notification->source_type === TrainingSession::class)) {
            $session = $this->notificationSource($notification, TrainingSession::class, 'training_session_id', ['squad']);
        }

        if (! $session instanceof TrainingSession || ! Route::has('filament.ssb.resources.training-sessions.index')) {
            return null;
        }

        $query = [
            'notification_session_id' => (string) $session->getKey(),
            'notification_date' => $session->session_date?->toDateString(),
        ];

        if ($session->squad !== null) {
            $query['notification_age_class_id'] = (string) $session->squad->age_class_id;
            $query['notification_squad_id'] = (string) $session->squad->getKey();
        }

        return route('filament.ssb.resources.training-sessions.index') . '?' . http_build_query($query);
    }

    private function indexUrl(string $routeName, ?string $search): ?string
    {
        if (! Route::has($routeName)) {
            return null;
        }

        return route($routeName, filled($search) ? ['search' => $search] : []);
    }

    private function sourceSearchTerm(Notification $notification): ?string
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $sourceType = $notification->source_type;

        $search = match ($sourceType) {
            StudentAttendanceEntry::class => $this->notificationSource($notification, StudentAttendanceEntry::class, 'student_attendance_id', ['student'])?->student?->name,
            CoachAttendanceEntry::class => $this->notificationSource($notification, CoachAttendanceEntry::class, 'coach_attendance_id', ['coachProfile.employee'])?->coachProfile?->employee?->full_name,
            EmployeeAttendanceEntry::class => $this->notificationSource($notification, EmployeeAttendanceEntry::class, 'employee_attendance_id', ['employee'])?->employee?->full_name,
            StudentLeaveRequest::class => $this->notificationSource($notification, StudentLeaveRequest::class, 'student_leave_id', ['student'])?->student?->name,
            EmployeeLeaveRequest::class => $this->notificationSource($notification, EmployeeLeaveRequest::class, 'employee_leave_id', ['employee'])?->employee?->full_name,
            Injury::class => $this->notificationSource($notification, Injury::class, 'injury_id', ['student'])?->student?->name,
            default => null,
        };

        if (is_string($search) && filled($search)) {
            return $search;
        }

        $subjectName = $data['subject_name'] ?? null;

        return is_string($subjectName) && filled($subjectName) ? $subjectName : null;
    }

    /**
     * @param  list<string>  $with
     */
    private function notificationSource(Notification $notification, string $modelClass, string $dataKey, array $with = []): ?Model
    {
        $sourceId = $notification->source_type === $modelClass ? $notification->source_id : null;
        $sourceId ??= is_array($notification->data) ? ($notification->data[$dataKey] ?? null) : null;

        if (! filled($sourceId)) {
            return null;
        }

        return $modelClass::query()
            ->where('tenant_id', $notification->tenant_id)
            ->with($with)
            ->whereKey($sourceId)
            ->first();
    }
}
