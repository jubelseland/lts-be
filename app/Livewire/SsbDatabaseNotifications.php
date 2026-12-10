<?php

namespace App\Livewire;

use App\Models\Announcement;
use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinancePaymentAttempt;
use App\Models\Injury;
use App\Models\MarketplaceOrder;
use App\Models\Notification as SsbNotification;
use App\Models\StudentLeaveRequest;
use App\Models\TrainingSession;
use App\Services\NotificationDestinationResolver;
use App\Services\NotificationService;
use Filament\Livewire\DatabaseNotifications as BaseDatabaseNotifications;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class SsbDatabaseNotifications extends BaseDatabaseNotifications
{
    private const NOTIFICATIONS_PER_PAGE = 20;

    public function render(): View
    {
        return view('filament.ssb.database-notifications');
    }

    public function getTrigger(): ?View
    {
        return view('filament.ssb.database-notifications-trigger');
    }

    public function getNotificationsQuery(): Builder | Relation
    {
        $user = $this->getUser();

        if (! $user instanceof Model || ! $user instanceof Authenticatable) {
            abort(401);
        }

        return $user->notifications()
            ->where('notifications.tenant_id', $user->getAttribute('tenant_id'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function getNotifications(): Paginator
    {
        return $this->getNotificationsQuery()->simplePaginate(
            self::NOTIFICATIONS_PER_PAGE,
            pageName: 'database-notifications-page',
        );
    }

    public function getNotificationsCount(): int
    {
        return $this->getNotificationsQuery()->count();
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, unread_count: int, has_more: bool}}
     */
    public function getNotificationFeed(int $page = 1, string $filter = 'all'): array
    {
        $page = max(1, $page);
        $filter = $filter === 'unread' ? 'unread' : 'all';
        $query = $this->getNotificationsQuery();

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $total = $query->count();
        $notifications = $query
            ->forPage($page, self::NOTIFICATIONS_PER_PAGE)
            ->get();

        return [
            'data' => $notifications
                ->map(fn (SsbNotification $notification): array => $this->getNotificationPayload($notification))
                ->values()
                ->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::NOTIFICATIONS_PER_PAGE,
                'total' => $total,
                'unread_count' => $this->getUnreadNotificationsCount(),
                'has_more' => $page * self::NOTIFICATIONS_PER_PAGE < $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getNotificationPayload(SsbNotification $notification): array
    {
        $filamentNotification = $this->getNotification($notification);

        return [
            'id' => (string) $notification->getKey(),
            'read' => ! $notification->unread(),
            'title' => $this->notificationText($filamentNotification->getTitle()) ?: 'Notifikasi',
            'body' => $this->notificationText($filamentNotification->getBody()),
            'date' => $notification->created_at?->diffForHumans() ?? '',
            'status' => $filamentNotification->getStatus() ?? 'info',
            'icon' => $this->notificationIcon($notification),
            'url' => $this->getNotificationUrl($notification),
            'openUrl' => route('notifications.open', ['notification' => $notification->getKey()]),
            'markReadUrl' => route('notifications.read', ['notification' => $notification->getKey()]),
            'deleteUrl' => route('notifications.destroy', ['notification' => $notification->getKey()]),
            'x' => 0,
            'dragging' => false,
            'moved' => false,
            'gone' => false,
        ];
    }

    public function markNotificationAsRead(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        $this->getNotificationsQuery()
            ->whereKey($id)
            ->update(['read_at' => now()]);
    }

    public function removeNotification(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        $this->getNotificationsQuery()
            ->whereKey($id)
            ->delete();
    }

    public function clearNotifications(): void
    {
        parent::clearNotifications();

        FilamentNotification::make()
            ->success()
            ->title('Semua notifikasi berhasil dihapus')
            ->send();

        $this->dispatch('close-modal', id: 'database-notifications');
    }

    public function markAllNotificationsAsRead(): void
    {
        parent::markAllNotificationsAsRead();

        FilamentNotification::make()
            ->success()
            ->title('Semua notifikasi ditandai dibaca')
            ->send();

        $this->dispatch('notifications-marked-all-as-read');
    }

    public function getNotification(DatabaseNotification | SsbNotification $notification): FilamentNotification
    {
        if ($notification instanceof DatabaseNotification) {
            return parent::getNotification($notification);
        }

        $presentation = $this->notificationPresentation($notification);

        return FilamentNotification::make((string) $notification->getKey())
            ->title($presentation['title'])
            ->body($presentation['message'])
            ->date($notification->created_at?->diffForHumans())
            ->status($this->notificationStatus($notification))
            ->icon(Heroicon::OutlinedBell);
    }

    public function openNotification(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        $notification = $this->getNotificationsQuery()->whereKey($id)->first();

        if (! $notification instanceof SsbNotification) {
            return;
        }

        if ($notification->unread()) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        $url = $this->getNotificationUrl($notification);
        $this->dispatch('close-modal', id: 'database-notifications');

        if ($url !== null) {
            $this->redirect($url, navigate: true);
        }
    }

    /**
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function notificationPresentation(SsbNotification $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $title = (string) ($notification->title_id ?? 'Notifikasi');
        $message = (string) ($notification->message_id ?? '');

        return match ($notification->type) {
            'training_schedule_changed' => $this->presentTrainingNotification($notification, $title, $message, $data),
            'coach_check_in', 'coach_check_out' => $this->presentCoachAttendanceNotification($notification, $title, $message, $data),
            'employee_check_in', 'employee_check_out' => $this->presentEmployeeAttendanceNotification($notification, $title, $message, $data),
            'student_leave_submitted', 'student_leave_coach_reviewed', 'student_leave_admin_reviewed' => $this->presentStudentLeaveNotification($notification, $title, $message, $data),
            'employee_leave_submitted', 'employee_leave_reviewed' => $this->presentEmployeeLeaveNotification($notification, $title, $message, $data),
            'finance_payment_attempt_created' => $this->presentPaymentNotification($notification, $title, $message, $data),
            'marketplace_order_created', 'marketplace_order_cancelled' => $this->presentMarketplaceNotification($notification, $title, $message, $data),
            'student_injury_submitted', 'student_injury_reviewed' => $this->presentInjuryNotification($notification, $title, $message, $data),
            'announcement' => $this->presentAnnouncementNotification($notification, $title, $message, $data),
            default => compact('title', 'message', 'data'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentTrainingNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['team_name'] ?? null) && filled($data['coach_name'] ?? null) && filled($data['summary'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $session = $this->notificationSource($notification, TrainingSession::class, 'training_session_id', ['attendanceOpenedBy', 'coachProfile.employee', 'squad', 'tournamentTeam']);

        if (! $session instanceof TrainingSession) {
            return compact('title', 'message', 'data');
        }

        $context = app(NotificationService::class)->trainingSessionContext($session);
        $data = array_merge($data, $context, ['training_session_id' => (string) $session->getKey()]);
        $actorName = $session->attendanceOpenedBy?->getFilamentName() ?? match ($data['action'] ?? '') {
            'completed' => 'Sistem otomatis',
            'extra' => 'Sistem penjadwalan',
            default => 'Sistem Akademi',
        };
        $data['actor_name'] ??= $actorName;
        $data['actor_label'] ??= $session->attendanceOpenedBy instanceof Model ? 'Pelaku aktivitas' : 'Sumber aktivitas';
        $title = $this->appendTitleContext($title, $context['team_name']);
        $message = $this->appendMessageContext($message, $context['summary']);

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentCoachAttendanceNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['actor_name'] ?? null) && filled($data['team_name'] ?? null) && filled($data['session_date'] ?? null) && filled($data['time_range'] ?? null) && filled($data['location'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $entry = $this->notificationSource($notification, CoachAttendanceEntry::class, 'coach_attendance_id', ['coachProfile.employee', 'trainingSession']);
        $session = $entry instanceof CoachAttendanceEntry ? $entry->trainingSession : $this->notificationSource($notification, TrainingSession::class, 'training_session_id', ['coachProfile.employee', 'squad', 'tournamentTeam']);
        $coachName = $entry?->coachProfile?->employee?->full_name ?? ($session instanceof TrainingSession ? app(NotificationService::class)->trainingSessionContext($session)['coach_name'] : null);

        if ($coachName === null && ! filled($data['actor_name'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $coachName ??= (string) $data['actor_name'];
        $data['actor_name'] ??= $coachName;
        $data['actor_label'] ??= 'Coach';
        $data['coach_name'] = $coachName;

        if ($session instanceof TrainingSession) {
            $context = app(NotificationService::class)->trainingSessionContext($session);
            $data = array_merge($data, $context, ['training_session_id' => (string) $session->getKey()]);
        }

        $action = $notification->type === 'coach_check_out' ? 'check-out' : 'check-in';
        $title = $this->appendTitleContext($title, $coachName);
        $message = $this->appendMessageContext($message, $this->coachAttendanceSummary($coachName, $action, $data));

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentEmployeeAttendanceNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['actor_name'] ?? null) && filled($data['attendance_date'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $entry = $this->notificationSource($notification, EmployeeAttendanceEntry::class, 'employee_attendance_id', ['employee']);
        $employeeName = $entry?->employee?->full_name ?? ($data['actor_name'] ?? null);

        if (! is_string($employeeName) || blank($employeeName)) {
            return compact('title', 'message', 'data');
        }

        $data['actor_name'] ??= $employeeName;
        $data['actor_label'] ??= 'Official/Pelatih';
        $data['attendance_date'] ??= $entry?->attendance_date?->toDateString();
        $data['attendance_status'] ??= $entry?->status;
        $title = $this->appendTitleContext($title, $employeeName);
        $message = $this->appendMessageContext($message, 'Official/Pelatih ' . $employeeName . ' pada tanggal ' . ($data['attendance_date'] ?? '-') . '.');

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentStudentLeaveNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['subject_name'] ?? null) && filled($data['leave_period'] ?? null) && filled($data['reason'] ?? null)) {
            $message = $this->appendMessageContext($message, 'Catatan: ' . $data['reason'] . '.');

            return compact('title', 'message', 'data');
        }

        $leave = $this->notificationSource($notification, StudentLeaveRequest::class, 'student_leave_id', ['student', 'coachReviewedBy.employee', 'adminReviewedBy.employee']);
        $studentName = $leave?->student?->name ?? ($data['subject_name'] ?? null);

        if (! is_string($studentName) || blank($studentName)) {
            return compact('title', 'message', 'data');
        }

        $data['subject_name'] = $studentName;
        $data['subject_label'] ??= 'Siswa';
        $data['leave_period'] ??= $this->datePeriod($leave?->start_date, $leave?->end_date);
        $data['reason'] ??= $leave?->reason;
        $reviewer = $leave?->coachReviewedBy?->getFilamentName() ?? $leave?->adminReviewedBy?->getFilamentName();
        if ($reviewer !== null) {
            $data['actor_name'] ??= $reviewer;
            $data['actor_label'] ??= 'Reviewer';
        }
        $title = $this->appendTitleContext($title, $studentName);
        $message = $this->appendMessageContext($message, 'Siswa: ' . $studentName . '; ' . ($data['leave_period'] ?? 'Periode izin tidak tersedia') . ($reviewer === null ? '' : '; Direview oleh: ' . $reviewer . '.'));
        $message = $this->appendMessageContext($message, filled($data['reason'] ?? null) ? 'Catatan: ' . $data['reason'] . '.' : null);

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentEmployeeLeaveNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['subject_name'] ?? null) && filled($data['leave_period'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $leave = $this->notificationSource($notification, EmployeeLeaveRequest::class, 'employee_leave_id', ['employee', 'reviewedBy.employee']);
        $employeeName = $leave?->employee?->full_name ?? ($data['subject_name'] ?? null);

        if (! is_string($employeeName) || blank($employeeName)) {
            return compact('title', 'message', 'data');
        }

        $data['subject_name'] = $employeeName;
        $data['subject_label'] ??= 'Official/Pelatih';
        $data['leave_period'] ??= $this->datePeriod($leave?->start_date, $leave?->end_date);
        $reviewer = $leave?->reviewedBy?->getFilamentName();
        if ($reviewer !== null) {
            $data['actor_name'] ??= $reviewer;
            $data['actor_label'] ??= 'Admin reviewer';
        }
        $title = $this->appendTitleContext($title, $employeeName);
        $message = $this->appendMessageContext($message, 'Official/Pelatih: ' . $employeeName . '; ' . ($data['leave_period'] ?? 'Periode izin tidak tersedia') . ($reviewer === null ? '' : '; Direview oleh: ' . $reviewer . '.'));

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentPaymentNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['subject_name'] ?? null) && filled($data['bill_title'] ?? null) && filled($data['amount'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $attempt = $this->notificationSource($notification, FinancePaymentAttempt::class, 'payment_attempt_id', ['financeBill.student']);
        $studentName = $attempt?->financeBill?->student?->name ?? ($data['subject_name'] ?? null);

        if (! $attempt instanceof FinancePaymentAttempt && ! is_string($studentName)) {
            return compact('title', 'message', 'data');
        }

        $bill = $attempt?->financeBill;
        $amount = $attempt?->amount ?? $data['amount'] ?? null;
        $formattedAmount = is_numeric($amount) ? 'Rp ' . number_format((float) $amount, 0, ',', '.') : null;
        $data['subject_name'] ??= $studentName;
        $data['subject_label'] ??= 'Siswa';
        $data['bill_title'] ??= $bill?->title_id;
        $data['amount'] ??= $formattedAmount;
        $data['context'] ??= 'Tagihan: ' . ($data['bill_title'] ?? '-') . '; Nominal: ' . ($data['amount'] ?? '-') . '.';
        $title = $this->appendTitleContext($title, (string) ($data['subject_name'] ?? 'Pembayaran'));
        $message = $this->appendMessageContext($message, 'Siswa: ' . ($data['subject_name'] ?? '-') . '; Tagihan: ' . ($data['bill_title'] ?? '-') . '; Nominal: ' . ($data['amount'] ?? '-') . '.');

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentMarketplaceNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['subject_name'] ?? null) && filled($data['order_number'] ?? null) && filled($data['order_items'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $order = $this->notificationSource($notification, MarketplaceOrder::class, 'order_id', ['buyer.student', 'orderItems']);
        $buyerName = $order?->buyer?->student?->name ?? ($data['subject_name'] ?? null);

        if (! $order instanceof MarketplaceOrder && ! is_string($buyerName)) {
            return compact('title', 'message', 'data');
        }

        $itemSummary = $order?->orderItems?->map(fn (Model $item): string => (string) ($item->product_name_snapshot['id'] ?? 'Produk') . ' x' . $item->quantity)->implode(', ');
        $data['subject_name'] ??= $buyerName;
        $data['subject_label'] ??= 'Siswa/pemesan';
        $data['order_number'] ??= $order?->order_number;
        $data['order_items'] ??= $itemSummary;
        $data['context'] ??= filled($data['order_items'] ?? null) ? 'Isi pesanan: ' . $data['order_items'] . '.' : null;
        $title = $this->appendTitleContext($title, (string) ($data['subject_name'] ?? 'Pemesan'));
        $message = $this->appendMessageContext($message, 'Pemesan: ' . ($data['subject_name'] ?? '-') . '; No. pesanan: ' . ($data['order_number'] ?? '-') . (filled($data['order_items'] ?? null) ? '; Isi: ' . $data['order_items'] . '.' : '.'));

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentInjuryNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        if (filled($data['subject_name'] ?? null) && filled($data['injury_category'] ?? null) && filled($data['injury_detail'] ?? null)) {
            return compact('title', 'message', 'data');
        }

        $injury = $this->notificationSource($notification, Injury::class, 'injury_id', ['student']);
        $studentName = $injury?->student?->name ?? ($data['subject_name'] ?? null);

        if (! $injury instanceof Injury && ! is_string($studentName)) {
            return compact('title', 'message', 'data');
        }

        $data['subject_name'] ??= $studentName;
        $data['subject_label'] ??= 'Siswa';
        $data['injury_category'] ??= $injury?->category;
        $data['injury_detail'] ??= $injury?->detail;
        $data['context'] ??= 'Kategori cedera: ' . ($data['injury_category'] ?? '-') . '; Detail: ' . ($data['injury_detail'] ?? '-') . '.';
        $title = $this->appendTitleContext($title, (string) ($data['subject_name'] ?? 'Siswa'));
        $message = $this->appendMessageContext($message, 'Siswa: ' . ($data['subject_name'] ?? '-') . '; Kategori: ' . ($data['injury_category'] ?? '-') . '.');

        return compact('title', 'message', 'data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, data: array<string, mixed>}
     */
    private function presentAnnouncementNotification(SsbNotification $notification, string $title, string $message, array $data): array
    {
        $publisher = $data['actor_name'] ?? null;

        if (! is_string($publisher) || blank($publisher)) {
            $announcement = $this->notificationSource($notification, Announcement::class, 'announcement_id', ['createdBy.employee']);
            $publisher = $announcement?->createdBy?->getFilamentName();
        }

        if (! is_string($publisher) || blank($publisher)) {
            return compact('title', 'message', 'data');
        }

        $data['actor_name'] ??= $publisher;
        $data['actor_label'] ??= 'Penerbit pengumuman';
        $message = $this->appendMessageContext($message, 'Diterbitkan oleh: ' . $publisher . '.');

        return compact('title', 'message', 'data');
    }

    /**
     * @param  list<string>  $with
     */
    private function notificationSource(SsbNotification $notification, string $modelClass, string $dataKey, array $with = []): ?Model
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

    private function appendTitleContext(string $title, string $context): string
    {
        return str_contains($title, $context) ? $title : $title . ' · ' . $context;
    }

    private function appendMessageContext(string $message, ?string $context): string
    {
        if (blank($context) || str_contains($message, $context)) {
            return $message;
        }

        return trim($message . ' ' . $context);
    }

    /** @param array<string, mixed> $data */
    private function coachAttendanceSummary(string $coachName, string $action, array $data): string
    {
        $summary = 'Coach: ' . $coachName . '; Tim: ' . ($data['team_name'] ?? '-') . '; Tanggal: ' . ($data['session_date'] ?? '-') . '; Jam: ' . ($data['time_range'] ?? '-') . '; Lokasi: ' . ($data['location'] ?? '-') . '.';

        return 'Coach ' . $coachName . ' berhasil ' . $action . ' untuk sesi latihan. ' . $summary;
    }

    private function datePeriod(mixed $startDate, mixed $endDate): ?string
    {
        if ($startDate === null && $endDate === null) {
            return null;
        }

        return 'Periode izin: ' . ($startDate?->toDateString() ?? '-') . ' sampai ' . ($endDate?->toDateString() ?? '-') . '.';
    }

    public function getNotificationUrl(SsbNotification $notification): ?string
    {
        return app(NotificationDestinationResolver::class)->forFilament($notification);
    }

    private function notificationText(mixed $value): string
    {
        $value = $value instanceof Htmlable ? $value->toHtml() : (string) ($value ?? '');

        return trim(strip_tags($value));
    }

    private function financePaymentNotificationUrl(SsbNotification $notification): ?string
    {
        if ($notification->type !== 'finance_payment_attempt_created') {
            return null;
        }

        $attempt = $this->notificationSource($notification, FinancePaymentAttempt::class, 'payment_attempt_id', ['financeBill']);
        $routeName = 'filament.ssb.resources.finance-payment-attempts.index';

        if (! $attempt instanceof FinancePaymentAttempt || ! Route::has($routeName)) {
            return null;
        }

        return route($routeName, ['search' => $attempt->getKey()]);
    }

    private function trainingSessionNotificationUrl(SsbNotification $notification): ?string
    {
        $session = null;

        if ($notification->type === 'coach_check_in' || $notification->type === 'coach_check_out') {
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

    private function notificationStatus(SsbNotification $notification): string
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $action = (string) ($data['action'] ?? '');
        $status = (string) ($data['status'] ?? '');

        return match (true) {
            $action === 'cancelled',
            in_array($status, ['cancelled', 'rejected'], true),
            str_contains($notification->type, 'rejected'),
            str_contains($notification->type, 'cancelled') => 'danger',
            $action === 'completed',
            in_array($status, ['approved', 'coach_approved', 'completed', 'paid'], true),
            str_contains($notification->type, 'approved'),
            str_contains($notification->type, 'completed'),
            str_contains($notification->type, 'settled') => 'success',
            $action === 'attendance_opened',
            str_contains($notification->type, 'pending'),
            str_contains($notification->type, 'submitted') => 'warning',
            default => 'info',
        };
    }

    private function notificationIcon(SsbNotification $notification): string
    {
        return match (true) {
            $notification->type === 'announcement' => 'announcement',
            str_starts_with($notification->type, 'finance_') => 'payment',
            str_starts_with($notification->type, 'training_schedule_') => 'training',
            str_starts_with($notification->type, 'student_attendance_'),
            str_starts_with($notification->type, 'employee_check_'),
            str_starts_with($notification->type, 'coach_check_') => 'attendance',
            str_starts_with($notification->type, 'student_leave_'),
            str_starts_with($notification->type, 'employee_leave_') => 'leave',
            str_starts_with($notification->type, 'student_injury_') => 'injury',
            str_starts_with($notification->type, 'marketplace_order_') => 'marketplace',
            str_contains($notification->type, 'scholarship') => 'scholarship',
            str_contains($notification->type, 'achievement') => 'achievement',
            default => 'default',
        };
    }
}
