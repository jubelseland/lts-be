<?php

namespace App\Console\Commands;

use App\Enums\BtnVirtualAccountStatus;
use App\Exceptions\BtnSnapException;
use App\Models\BtnVirtualAccount;
use App\Services\BtnVirtualAccountLifecycle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('btn:payments:reconcile-pending {--limit=50 : Maximum number of VAs to inquire in one run}')]
#[Description('Reconcile active pending BTN VA payments through Inquiry VA')]
class ReconcilePendingBtnPayments extends Command
{
    public function handle(BtnVirtualAccountLifecycle $lifecycle): int
    {
        $limit = min(100, max(1, (int) $this->option('limit')));
        $recentInquiryCutoff = now()->subSeconds(45);
        $accounts = BtnVirtualAccount::query()
            ->withExists(['operations as has_inquiry' => fn (Builder $query): Builder => $query->where('operation', 'inquiry')])
            ->withMax(['operations as last_inquiry_at' => fn (Builder $query): Builder => $query->where('operation', 'inquiry')], 'created_at')
            ->where('status', BtnVirtualAccountStatus::Active->value)
            ->whereNotNull('finance_bill_id')
            ->whereNotNull('finance_payment_attempt_id')
            ->whereHas('financeBill', fn (Builder $query): Builder => $query->whereIn('status', ['issued', 'partially_paid']))
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('finance_payment_attempts')
                ->whereColumn('finance_payment_attempts.id', 'btn_va_lifecycle_accounts.finance_payment_attempt_id')
                ->whereColumn('finance_payment_attempts.finance_bill_id', 'btn_va_lifecycle_accounts.finance_bill_id')
                ->whereColumn('finance_payment_attempts.tenant_id', 'btn_va_lifecycle_accounts.tenant_id')
                ->where('finance_payment_attempts.provider', 'btn_snap')
                ->where('finance_payment_attempts.status', 'pending'))
            ->whereDoesntHave('operations', fn (Builder $query): Builder => $query
                ->where('operation', 'inquiry')
                ->where('created_at', '>=', $recentInquiryCutoff))
            ->orderBy('has_inquiry')
            ->orderBy('last_inquiry_at')
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        $failed = 0;
        foreach ($accounts as $account) {
            try {
                $lifecycle->refreshPaymentStatus(
                    $account,
                    'scheduled-reconcile:' . $account->getKey() . ':' . now()->format('YmdHi'),
                );
            } catch (Throwable $exception) {
                $failed++;
                Log::warning('BTN scheduled VA Inquiry failed.', [
                    'va_id' => $account->getKey(),
                    'bill_id' => $account->finance_bill_id,
                    'payment_attempt_id' => $account->finance_payment_attempt_id,
                    'exception' => $exception::class,
                    'response_code' => $exception instanceof BtnSnapException ? $exception->responseCode : null,
                ]);
            }
        }

        $this->info('BTN Inquiry fallback completed: scanned=' . $accounts->count() . ', failed=' . $failed . '.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
