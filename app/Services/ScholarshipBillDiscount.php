<?php

namespace App\Services;

use App\Models\FinanceBill;
use App\Models\Scholarship;
use App\Models\StudentScholarship;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung potongan beasiswa untuk tagihan siswa dan menyesuaikan tagihan yang belum dibayar
 * setiap kali beasiswa siswa ditambahkan, diubah, dinonaktifkan, atau dihapus.
 *
 * Beasiswa berlaku untuk tagihan yang jatuh temponya (atau tanggal terbitnya bila tanpa jatuh tempo)
 * berada dalam masa beasiswa. Bila beberapa beasiswa berlaku sekaligus, potongan terbesar yang dipakai.
 * Potongan dibulatkan ke rupiah penuh karena pembayaran QRIS menolak nominal pecahan.
 */
final class ScholarshipBillDiscount
{
    /** @var list<string> */
    public const ADJUSTABLE_STATUSES = ['issued', 'overdue'];

    public function discountFor(string $tenantId, string $studentId, string $billTypeId, float $amount, string $referenceDate): float
    {
        if ($amount <= 0) {
            return 0.0;
        }

        $discount = StudentScholarship::query()
            ->where('tenant_id', $tenantId)
            ->where('student_id', $studentId)
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $referenceDate))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $referenceDate))
            ->whereHas('scholarship', fn (Builder $scholarshipQuery): Builder => $scholarshipQuery
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->where(fn (Builder $billTypeScope): Builder => $billTypeScope
                    ->whereDoesntHave('billTypes')
                    ->orWhereHas('billTypes', fn (Builder $billTypeQuery): Builder => $billTypeQuery->whereKey($billTypeId))))
            ->with('scholarship:id,discount_type,discount_value')
            ->get()
            ->map(fn (StudentScholarship $studentScholarship): float => $this->scholarshipDiscount($studentScholarship->getRelation('scholarship'), $amount))
            ->max() ?? 0.0;

        return min(round(max($discount, 0.0)), $amount);
    }

    public function statusFor(float $originalAmount, float $discount, string $openStatus): string
    {
        return $discount > 0 && round($originalAmount - $discount, 2) <= 0 ? 'paid' : $openStatus;
    }

    /**
     * Menyesuaikan potongan pada tagihan siswa yang belum dibayar sama sekali dan tidak sedang menunggu verifikasi,
     * termasuk tagihan yang lunas hanya karena beasiswa penuh: tagihan itu dibuka lagi bila potongannya berkurang.
     *
     * @param  array<int, string|null>  $studentIds
     */
    public function adjustUnpaidBillsForStudents(string $tenantId, array $studentIds): int
    {
        $studentIds = array_values(array_unique(array_filter($studentIds, static fn (?string $studentId): bool => filled($studentId))));

        if ($studentIds === []) {
            return 0;
        }

        $billIds = $this->adjustableBillsQuery($tenantId)
            ->whereIn('student_id', $studentIds)
            ->pluck('id');

        return $billIds->filter(fn (mixed $billId): bool => $this->adjustBill($tenantId, (string) $billId))->count();
    }

    public function adjustUnpaidBillsForScholarship(Scholarship $scholarship): int
    {
        return $this->adjustUnpaidBillsForStudents(
            (string) $scholarship->tenant_id,
            $scholarship->studentScholarships()->pluck('student_id')->map(static fn (mixed $studentId): string => (string) $studentId)->all(),
        );
    }

    private function adjustBill(string $tenantId, string $billId): bool
    {
        return DB::transaction(function () use ($tenantId, $billId): bool {
            $bill = $this->adjustableBillsQuery($tenantId)->whereKey($billId)->lockForUpdate()->first();

            if ($bill === null) {
                return false;
            }

            $originalAmount = (float) $bill->original_amount;
            $discount = $this->discountFor(
                $tenantId,
                (string) $bill->student_id,
                (string) $bill->bill_type_id,
                $originalAmount,
                $this->referenceDate($bill),
            );

            if (round($discount, 2) === round((float) $bill->discount_amount, 2)) {
                return false;
            }

            $bill->update([
                'discount_amount' => $discount,
                'amount_due' => max(round($originalAmount - $discount, 2), 0),
                'status' => $this->statusFor($originalAmount, $discount, $bill->status === 'paid' ? 'issued' : (string) $bill->status),
            ]);

            return true;
        });
    }

    /** @return Builder<FinanceBill> */
    private function adjustableBillsQuery(string $tenantId): Builder
    {
        return FinanceBill::query()
            ->where('tenant_id', $tenantId)
            ->where(fn (Builder $statusQuery): Builder => $statusQuery
                ->whereIn('status', self::ADJUSTABLE_STATUSES)
                ->orWhere(fn (Builder $settledByScholarship): Builder => $settledByScholarship
                    ->where('status', 'paid')
                    ->where('discount_amount', '>', 0)
                    ->whereColumn('discount_amount', '>=', 'original_amount')))
            ->whereDoesntHave('payments')
            ->whereDoesntHave('paymentAttempts', fn (Builder $attemptQuery): Builder => $attemptQuery->where('status', 'pending'));
    }

    private function referenceDate(FinanceBill $bill): string
    {
        if ($bill->due_date !== null) {
            return $bill->due_date->toDateString();
        }

        $timezone = TenantTimezone::forTenantId((string) $bill->tenant_id);

        return ($bill->issued_at ?? now())->copy()->setTimezone($timezone)->toDateString();
    }

    private function scholarshipDiscount(mixed $scholarship, float $amount): float
    {
        if (! $scholarship instanceof Scholarship) {
            return 0.0;
        }

        return match ((string) $scholarship->discount_type) {
            'full' => $amount,
            'percentage' => $amount * (min((float) $scholarship->discount_value, 100) / 100),
            'fixed' => (float) $scholarship->discount_value,
            default => 0.0,
        };
    }
}
