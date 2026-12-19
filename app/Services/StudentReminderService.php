<?php

namespace App\Services;

use App\Enums\SubscriptionFeature;
use App\Models\FinanceBill;
use App\Models\Notification;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\TenantTimezone;
use Illuminate\Support\Carbon;

/**
 * Creates the reminders a student gets before a bill falls due and before a training session.
 *
 * A reminder is an ordinary notification, so it reaches the student's device through the push pipeline that already exists.
 * Every reminder is created once per student and source record, so running this repeatedly never repeats a push.
 */
class StudentReminderService
{
    public const BILL_DUE_SOON = 'finance_bill_due_soon';

    public const BILL_DUE_TODAY = 'finance_bill_due_today';

    public const BILL_OVERDUE = 'finance_bill_overdue';

    public const TRAINING_TOMORROW = 'training_schedule_reminder';

    public const BILL_DUE_SOON_DAYS = 3;

    public const BILL_OVERDUE_DAYS = 3;

    /** Local hours, inclusive, in which bill reminders may be sent. */
    public const BILL_HOURS = [8, 19];

    /** Local hours, inclusive, in which the reminder for tomorrow's training may be sent. */
    public const TRAINING_HOURS = [16, 20];

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SubscriptionAccess $access,
    ) {}

    /**
     * @return array{bills: int, training: int} The number of reminders created.
     */
    public function sendForTenant(Tenant $tenant): array
    {
        $sent = ['bills' => 0, 'training' => 0];

        if ($tenant->status !== 'active' || $this->access->isLocked($tenant)) {
            return $sent;
        }

        $now = now()->setTimezone(TenantTimezone::forTenant($tenant));

        if ($this->access->allows($tenant, SubscriptionFeature::StudentBilling) && $this->withinHours($now, self::BILL_HOURS)) {
            $sent['bills'] = $this->sendBillReminders($tenant, $now);
        }

        if ($this->access->allows($tenant, SubscriptionFeature::Training) && $this->withinHours($now, self::TRAINING_HOURS)) {
            $sent['training'] = $this->sendTrainingReminders($tenant, $now);
        }

        return $sent;
    }

    public function sendBillReminders(Tenant $tenant, Carbon $localNow): int
    {
        $today = $localNow->copy()->startOfDay();
        $sent = $this->sendBillRemindersDueOn($tenant, $today->copy()->addDays(self::BILL_DUE_SOON_DAYS), self::BILL_DUE_SOON);
        $sent += $this->sendBillRemindersDueOn($tenant, $today, self::BILL_DUE_TODAY);

        return $sent + $this->sendBillRemindersDueOn($tenant, $today->copy()->subDays(self::BILL_OVERDUE_DAYS), self::BILL_OVERDUE);
    }

    public function sendTrainingReminders(Tenant $tenant, Carbon $localNow): int
    {
        $sent = 0;

        TrainingSession::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', TrainingSession::STATUS_SCHEDULED)
            ->whereDate('session_date', $localNow->copy()->addDay()->toDateString())
            ->with(['squad', 'tournamentTeam'])
            ->get()
            ->each(function (TrainingSession $session) use (&$sent): void {
                $context = $this->notifications->trainingSessionContext($session);
                $recipients = $this->notifications->trainingSessionStudentUsers($session)
                    ->filter(fn (User $user): bool => $user->is_active
                        && ! $this->alreadyReminded($user, self::TRAINING_TOMORROW, $session)
                        && ! $this->hasApprovedLeaveOn($user, $session))
                    ->values();

                $this->notifications->createForUsers(
                    $recipients,
                    self::TRAINING_TOMORROW,
                    ['id' => 'Latihan besok · ' . $context['team_name'], 'en' => 'Training tomorrow · ' . $context['team_name']],
                    [
                        'id' => 'Besok ada latihan pukul ' . $context['time_range'] . ' di ' . $context['location'] . '.',
                        'en' => 'You have training tomorrow at ' . $context['time_range'] . ' at ' . $context['location'] . '.',
                    ],
                    ['training_session_id' => (string) $session->getKey(), 'action' => 'reminder', 'status' => $session->status, ...$context],
                    $session,
                );

                $sent += $recipients->count();
            });

        return $sent;
    }

    private function sendBillRemindersDueOn(Tenant $tenant, Carbon $dueDate, string $type): int
    {
        $sent = 0;

        FinanceBill::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('status', ['issued', 'partially_paid'])
            ->whereDate('due_date', $dueDate->toDateString())
            ->whereDoesntHave('paymentAttempts', fn ($query) => $query->where('status', 'pending'))
            ->with('student.user')
            ->get()
            ->each(function (FinanceBill $bill) use ($type, $dueDate, &$sent): void {
                $user = $bill->student?->user;

                if (! $user instanceof User || ! $user->is_active || $this->alreadyReminded($user, $type, $bill)) {
                    return;
                }

                $dueOn = $dueDate->format('d-m-Y');
                [$title, $message] = match ($type) {
                    self::BILL_DUE_SOON => [
                        ['id' => 'Tagihan jatuh tempo ' . self::BILL_DUE_SOON_DAYS . ' hari lagi', 'en' => 'Bill due in ' . self::BILL_DUE_SOON_DAYS . ' days'],
                        ['id' => 'Tagihan ' . $bill->title_id . ' jatuh tempo pada ' . $dueOn . '.', 'en' => 'Bill ' . $bill->title_id . ' is due on ' . $dueOn . '.'],
                    ],
                    self::BILL_DUE_TODAY => [
                        ['id' => 'Tagihan jatuh tempo hari ini', 'en' => 'Bill due today'],
                        ['id' => 'Tagihan ' . $bill->title_id . ' jatuh tempo hari ini.', 'en' => 'Bill ' . $bill->title_id . ' is due today.'],
                    ],
                    default => [
                        ['id' => 'Tagihan sudah lewat jatuh tempo', 'en' => 'Bill is overdue'],
                        ['id' => 'Tagihan ' . $bill->title_id . ' sudah lewat jatuh tempo sejak ' . $dueOn . '.', 'en' => 'Bill ' . $bill->title_id . ' has been overdue since ' . $dueOn . '.'],
                    ],
                };

                $this->notifications->create(
                    $user,
                    $type,
                    $title,
                    $message,
                    ['finance_bill_id' => (string) $bill->getKey(), 'status' => $bill->status, 'due_date' => $dueDate->toDateString(), 'amount_due' => (string) $bill->amount_due],
                    $bill,
                );

                $sent++;
            });

        return $sent;
    }

    /**
     * @param  array{0: int, 1: int}  $hours
     */
    private function withinHours(Carbon $localNow, array $hours): bool
    {
        return $localNow->hour >= $hours[0] && $localNow->hour <= $hours[1];
    }

    private function alreadyReminded(User $user, string $type, FinanceBill | TrainingSession $source): bool
    {
        return Notification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey())
            ->where('type', $type)
            ->where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->exists();
    }

    private function hasApprovedLeaveOn(User $user, TrainingSession $session): bool
    {
        $date = $session->session_date->toDateString();

        return StudentLeaveRequest::query()
            ->where('tenant_id', $session->tenant_id)
            ->whereHas('student', fn ($query) => $query->where('user_id', $user->getKey()))
            ->whereIn('status', ['approved', 'auto_approved'])
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();
    }
}
