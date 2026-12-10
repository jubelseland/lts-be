<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use LogicException;

class BillType extends Model
{
    use HasFactory;
    use HasUuids;

    public const RECURRING_CYCLES = ['weekly', 'monthly', 'quarterly', 'four_monthly', 'yearly'];

    public const CYCLE_MODE_CALENDAR = 'calendar';

    public const CYCLE_MODE_JOIN_DATE = 'join_date';

    public const DUE_DATE_MODE_FIXED = 'fixed';

    public const DUE_DATE_MODE_PERIOD_END = 'period_end';

    protected $fillable = ['tenant_id', 'name', 'code', 'default_amount', 'billing_cycle', 'cycle_mode', 'recipient_type', 'recipient_ids', 'due_day', 'due_date_mode', 'description', 'is_active'];

    protected $casts = ['default_amount' => 'decimal:2', 'recipient_ids' => 'array', 'due_day' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (BillType $billType): void {
            $billType->due_day ??= $billType->billing_cycle === 'weekly' ? 5 : 10;
            $billType->cycle_mode ??= self::CYCLE_MODE_CALENDAR;

            if (! in_array($billType->cycle_mode, [self::CYCLE_MODE_CALENDAR, self::CYCLE_MODE_JOIN_DATE], true)) {
                throw ValidationException::withMessages(['cycle_mode' => 'Mode siklus tagihan tidak valid.']);
            }

            $billType->due_date_mode ??= self::DUE_DATE_MODE_FIXED;

            if (! in_array($billType->due_date_mode, [self::DUE_DATE_MODE_FIXED, self::DUE_DATE_MODE_PERIOD_END], true)) {
                throw ValidationException::withMessages(['due_date_mode' => 'Aturan jatuh tempo tidak valid.']);
            }

            if ($billType->billing_cycle !== 'one_time' && ! in_array($billType->billing_cycle, self::RECURRING_CYCLES, true)) {
                throw ValidationException::withMessages(['billing_cycle' => 'Siklus tagihan tidak valid.']);
            }

            if ($billType->billing_cycle === 'one_time') {
                $billType->recipient_type = 'all';
                $billType->recipient_ids = [];
                $billType->recurring_slot = null;

                return;
            }

            $maximumDueDay = $billType->billing_cycle === 'weekly' ? 7 : 28;

            if ($billType->due_date_mode === self::DUE_DATE_MODE_FIXED
                && ((int) $billType->due_day < 1 || (int) $billType->due_day > $maximumDueDay)) {
                throw ValidationException::withMessages(['due_day' => "Tanggal jatuh tempo harus antara 1 dan {$maximumDueDay}."]);
            }

            if (! in_array($billType->recipient_type, ['all', 'age_class', 'squad', 'student'], true)) {
                $billType->recipient_type = 'all';
            }

            if ($billType->recipient_type === 'all') {
                $billType->recipient_ids = [];
            } elseif (blank($billType->recipient_ids)) {
                throw ValidationException::withMessages(['recipient_ids' => 'Pilih minimal satu penerima tagihan siklus.']);
            }

            if (! in_array($billType->billing_cycle, self::RECURRING_CYCLES, true)) {
                $billType->recurring_slot = null;

                return;
            }

            $overlappingScope = static::query()
                ->where('tenant_id', $billType->tenant_id)
                ->whereIn('recurring_slot', ['cycle_1', 'cycle_2'])
                ->when($billType->exists, fn ($query) => $query->whereKeyNot($billType->getKey()))
                ->get(['recipient_type', 'recipient_ids'])
                ->contains(function (BillType $otherType) use ($billType): bool {
                    if ($otherType->recipient_type !== $billType->recipient_type) {
                        return false;
                    }

                    if ($billType->recipient_type === 'all') {
                        return true;
                    }

                    return array_intersect(
                        array_map('strval', $otherType->recipient_ids ?? []),
                        array_map('strval', $billType->recipient_ids ?? []),
                    ) !== [];
                });

            if ($overlappingScope) {
                throw ValidationException::withMessages([
                    'recipient_ids' => 'Cakupan siswa ini sudah dipakai jenis siklus lain. Pilih cakupan berbeda agar setiap siswa hanya menerima satu siklus.',
                ]);
            }

            if ($billType->exists && in_array($billType->recurring_slot, ['cycle_1', 'cycle_2'], true)) {
                return;
            }

            $usedSlots = static::query()
                ->where('tenant_id', $billType->tenant_id)
                ->whereIn('recurring_slot', ['cycle_1', 'cycle_2'])
                ->when($billType->exists, fn ($query) => $query->whereKeyNot($billType->getKey()))
                ->pluck('recurring_slot')
                ->all();

            $availableSlot = collect(['cycle_1', 'cycle_2'])->first(fn (string $slot): bool => ! in_array($slot, $usedSlots, true));

            if ($availableSlot === null) {
                throw ValidationException::withMessages([
                    'billing_cycle' => 'Tenant maksimal memiliki dua jenis tagihan siklus.',
                ]);
            }

            $billType->recurring_slot = $availableSlot;
        });

        static::creating(function (BillType $billType): void {
            if (! filled($billType->code)) {
                $billType->code = app(NameCodeGenerator::class)->generate(
                    static::class,
                    $billType->name,
                    $billType->tenant_id,
                    'code',
                    100,
                );
            }
        });

        static::deleting(function (BillType $billType): void {
            if ($billType->hasRelatedRecords()) {
                throw new LogicException($billType->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function billingRules(): HasMany
    {
        return $this->hasMany(BillingRule::class);
    }

    public function studentFeeOverrides(): HasMany
    {
        return $this->hasMany(StudentFeeOverride::class);
    }

    public function financeBills(): HasMany
    {
        return $this->hasMany(FinanceBill::class);
    }

    public function scholarships(): BelongsToMany
    {
        return $this->belongsToMany(Scholarship::class, 'scholarship_bill_types')->using(ScholarshipBillType::class)->withTimestamps('created_at', false);
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'aturan tagihan' => $this->relatedCount('billing_rules_count', fn (): int => $this->billingRules()->count()),
            'penyesuaian tagihan siswa' => $this->relatedCount('student_fee_overrides_count', fn (): int => $this->studentFeeOverrides()->count()),
            'tagihan siswa' => $this->relatedCount('finance_bills_count', fn (): int => $this->financeBills()->count()),
            'program beasiswa' => $this->relatedCount('scholarships_count', fn (): int => $this->scholarships()->count()),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = collect($this->relatedRecordCounts())
            ->map(fn (int $count, string $label): string => "{$label} ({$count})")
            ->implode(', ');

        return "Jenis tagihan tidak dapat dihapus karena masih digunakan pada {$relatedRecords}.";
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
    }
}
