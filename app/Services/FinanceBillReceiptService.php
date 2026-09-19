<?php

namespace App\Services;

use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TenantLocation;
use App\Models\User;
use App\Support\TenantLogoStorage;
use App\Support\TenantTimezone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class FinanceBillReceiptService
{
    /** @return array<string, mixed> */
    public function viewData(FinanceBill $bill, User $user): array
    {
        $tenant = Tenant::query()->whereKey($bill->tenant_id)->with('location')->firstOrFail();
        $student = Student::query()->whereKey($bill->student_id)->firstOrFail();
        $billType = BillType::query()->whereKey($bill->bill_type_id)->first();
        $payments = FinancePayment::query()
            ->where('finance_bill_id', $bill->id)
            ->with('paymentAttempt')
            ->orderBy('paid_at')
            ->get();
        $membership = StudentSquadMembership::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->with('squad.ageClass')
            ->first();
        $squadRelation = $membership?->getRelation('squad');
        $squad = $squadRelation instanceof Squad ? $squadRelation : null;
        $ageClassRelation = $squad?->getRelation('ageClass');
        $ageClass = $ageClassRelation instanceof AgeClass ? $ageClassRelation : null;
        $locationRelation = $tenant->getRelation('location');
        $location = $locationRelation instanceof TenantLocation ? $locationRelation : null;
        $lastPayment = $payments->last();
        $paidAt = $lastPayment === null ? $bill->issued_at : $lastPayment->paid_at;

        return [
            'bill' => $bill,
            'tenant' => $tenant,
            'student' => $student,
            'billType' => $billType,
            'squad' => $squad,
            'ageClass' => $ageClass,
            'logoUrl' => TenantLogoStorage::url($tenant->getAttribute('logo_path')),
            'receiptNumber' => $this->receiptNumber($bill),
            'paidAmount' => $this->formatRupiah((float) $payments->sum('amount_paid')),
            'paymentMethod' => $this->paymentMethod($payments),
            'paymentReference' => $this->paymentReference($payments),
            'paidAt' => $this->formatDate($paidAt, $user),
            'receiptPlace' => $location?->city ?: $tenant->name,
            'headerAddress' => $location?->address ?: $tenant->address,
        ];
    }

    public function receiptNumber(FinanceBill $bill): string
    {
        return 'INV-' . strtoupper(substr(str_replace('-', '', (string) $bill->id), 0, 8));
    }

    /** @param Collection<int, FinancePayment> $payments */
    private function paymentMethod(Collection $payments): string
    {
        $labels = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'qris' => 'QRIS', 'virtual_account' => 'Virtual Account', 'va' => 'Virtual Account'];

        return $payments
            ->map(function (FinancePayment $payment): ?string {
                $attempt = $payment->getRelation('paymentAttempt');

                return $attempt instanceof FinancePaymentAttempt ? $attempt->channel : null;
            })
            ->filter()
            ->map(fn (string $channel): string => $labels[$channel] ?? Str::of($channel)->replace('_', ' ')->title()->toString())
            ->unique()
            ->implode(', ') ?: '-';
    }

    /** @param Collection<int, FinancePayment> $payments */
    private function paymentReference(Collection $payments): ?string
    {
        return $payments
            ->map(function (FinancePayment $payment): ?string {
                $attempt = $payment->getRelation('paymentAttempt');

                return $attempt instanceof FinancePaymentAttempt ? $attempt->external_reference : null;
            })
            ->filter()
            ->unique()
            ->implode(', ') ?: null;
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 2, ',', '.');
    }

    private function formatDate(?CarbonInterface $date, User $user): ?string
    {
        if ($date === null) {
            return null;
        }

        $months = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $localDate = $date->copy()->setTimezone(TenantTimezone::forUser($user));

        return $localDate->format('d') . ' ' . $months[(int) $localDate->format('n')] . ' ' . $localDate->format('Y');
    }
}
