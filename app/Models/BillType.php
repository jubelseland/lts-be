<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillType extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'code', 'default_amount', 'billing_cycle', 'description', 'is_active'];

    protected $casts = ['default_amount' => 'decimal:2', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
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
}
