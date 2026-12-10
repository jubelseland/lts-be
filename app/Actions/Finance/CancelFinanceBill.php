<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\User;
use App\Services\NotificationService;

final class CancelFinanceBill
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function __invoke(User $user, FinanceBill $bill): FinanceBill
    {
        if ($user->tenant_id === null
            || (string) $bill->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('finance_bill.cancel'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin membatalkan tagihan', 403);
        }

        if (in_array($bill->status, ['paid', 'partially_paid'], true)) {
            throw new ApiException('BILL_NOT_CANCELLABLE', 'Tagihan yang sudah dibayar tidak dapat dibatalkan', 422);
        }

        $bill->update(['status' => 'cancelled']);

        $student = $bill->load('student.user')->student;
        if ($student?->user instanceof User) {
            $this->notifications->create(
                $student->user,
                'finance_bill_cancelled',
                ['id' => 'Tagihan dibatalkan', 'en' => 'Bill cancelled'],
                ['id' => 'Tagihan ' . $bill->title_id . ' telah dibatalkan.', 'en' => 'Bill ' . $bill->title_id . ' has been cancelled.'],
                ['finance_bill_id' => (string) $bill->id, 'status' => $bill->status],
                $bill,
            );
        }

        return $bill->refresh();
    }
}
