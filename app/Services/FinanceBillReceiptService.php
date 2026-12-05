<?php

namespace App\Services;

use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantLogoStorage;
use App\Support\TenantTimezone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class FinanceBillReceiptService
{
    /** @return array<string, mixed> */
    public function viewData(FinanceBill $bill, User $user): array
    {
        $tenant = Tenant::query()->whereKey($bill->tenant_id)->firstOrFail();
        $student = Student::query()->whereKey($bill->student_id)->firstOrFail();
        $billType = BillType::query()->whereKey($bill->bill_type_id)->first();
        $payments = FinancePayment::query()
            ->where('finance_bill_id', $bill->id)
            ->with('paymentAttempt.paymentMethod')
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
        $lastPayment = $payments->last();
        $paidAt = $lastPayment === null ? null : $this->paymentDate($lastPayment);
        $paidAt ??= ($bill->status === 'paid' ? $bill->updated_at : $bill->issued_at);

        return [
            'bill' => $bill,
            'tenant' => $tenant,
            'student' => $student,
            'billType' => $billType,
            'squad' => $squad,
            'ageClass' => $ageClass,
            'logoUrl' => TenantLogoStorage::url($tenant->getAttribute('logo_path')),
            'logoDataUri' => $this->logoDataUri($tenant->getAttribute('logo_path')),
            'receiptNumber' => $this->receiptNumber($bill),
            'paidAmount' => $this->formatRupiah((float) $payments->sum('amount_paid')),
            'paymentMethod' => $this->paymentMethod($payments),
            'paymentReference' => $this->paymentReference($payments),
            'paidAt' => $this->formatDate($paidAt, $user),
            'receiptPlace' => $tenant->main_city ?: $tenant->name,
            'headerAddress' => $this->mainAddress($tenant),
        ];
    }

    private function logoDataUri(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (Str::startsWith($path, 'data:image/')) {
            return $path;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return null;
        }

        try {
            $disk = Storage::disk('s3');

            if (! $disk->exists($path)) {
                return null;
            }

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mimeType = match ($extension) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                default => 'image/webp',
            };

            $contents = $disk->get($path);

            return is_string($contents)
                ? 'data:' . $mimeType . ';base64,' . base64_encode($contents)
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function mainAddress(Tenant $tenant): ?string
    {
        return collect([
            $tenant->main_address,
            $tenant->main_village,
            $tenant->main_district,
            $tenant->main_city,
            $tenant->main_province,
            $tenant->main_postal_code,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(', ') ?: null;
    }

    public function receiptNumber(FinanceBill $bill): string
    {
        if (filled($bill->invoice_number)) {
            return (string) $bill->invoice_number;
        }

        $createdAt = $bill->getAttribute('created_at');
        $issuedAt = $bill->issued_at ?? ($createdAt instanceof CarbonInterface || is_string($createdAt) ? $createdAt : null);

        return FinanceBill::generateInvoiceNumber(
            filled($bill->tenant_id) ? (string) $bill->tenant_id : null,
            $issuedAt,
        );
    }

    /** @param Collection<int, FinancePayment> $payments */
    private function paymentMethod(Collection $payments): string
    {
        return $payments
            ->map(function (FinancePayment $payment): ?string {
                $attempt = $payment->getRelation('paymentAttempt');
                $paymentMethod = $attempt instanceof FinancePaymentAttempt ? $attempt->getRelation('paymentMethod') : null;

                return $paymentMethod instanceof PaymentMethod ? $paymentMethod->name : null;
            })
            ->filter()
            ->unique()
            ->implode(', ') ?: '-';
    }

    /** @param Collection<int, FinancePayment> $payments */
    private function paymentReference(Collection $payments): ?string
    {
        return $payments
            ->map(function (FinancePayment $payment): ?string {
                $attempt = $payment->getRelation('paymentAttempt');

                if (! $attempt instanceof FinancePaymentAttempt) {
                    return null;
                }

                return $attempt->provider === 'btn_snap' ? 'BTN' : $attempt->external_reference;
            })
            ->filter()
            ->unique()
            ->implode(', ') ?: null;
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 2, ',', '.');
    }

    private function paymentDate(FinancePayment $payment): ?CarbonInterface
    {
        $paidAt = $payment->paid_at;
        $attempt = $payment->getRelation('paymentAttempt');
        $attemptCreatedAt = $attempt instanceof FinancePaymentAttempt
            ? $attempt->getAttribute('created_at')
            : null;

        if ($paidAt instanceof CarbonInterface
            && $attemptCreatedAt instanceof CarbonInterface
            && $paidAt->lessThan($attemptCreatedAt)) {
            $createdAt = $payment->getAttribute('created_at');

            return $createdAt instanceof CarbonInterface ? $createdAt : null;
        }

        return $paidAt instanceof CarbonInterface ? $paidAt : null;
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
