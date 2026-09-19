<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceBill extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'bill_type_id', 'title', 'original_amount', 'discount_amount', 'amount_due', 'issued_at', 'due_date', 'status', 'notes'];

    protected $casts = ['original_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'amount_due' => 'decimal:2', 'issued_at' => 'datetime', 'due_date' => 'date'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function billType(): BelongsTo
    {
        return $this->belongsTo(BillType::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(FinancePaymentAttempt::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class);
    }
}
