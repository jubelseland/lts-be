<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionState;
use App\Models\Notification;
use App\Models\SubscriptionInvoice;
use App\Models\TenantSubscription;
use App\Services\DeploymentModePolicy;
use App\Services\NotificationService;
use App\Services\SubscriptionAccess;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class ProcessSubscriptions extends Command
{
    private const string REMINDER_TYPE = 'subscription_reminder';

    protected $signature = 'subscriptions:process';

    protected $description = 'Terbitkan invoice langganan yang sudah waktunya dan ingatkan admin SSB';

    public function handle(
        DeploymentModePolicy $modes,
        SubscriptionService $plans,
        SubscriptionInvoiceService $invoices,
        SubscriptionAccess $access,
        NotificationService $notifications,
    ): int {
        if (! $modes->subscriptionBillingEnabled()) {
            return self::SUCCESS;
        }

        TenantSubscription::query()
            ->with(['plan', 'nextPlan', 'tenant'])
            ->chunkById(100, function (Collection $subscriptions) use ($plans, $invoices, $access, $notifications): void {
                foreach ($subscriptions as $subscription) {
                    $plans->applyDueChanges($subscription);
                    $invoice = $invoices->issueRenewalIfDue($subscription);
                    $subscription->tenant->setRelation('subscription', $subscription);

                    if ($invoice === null || ! $this->needsReminder($invoice, $access->state($subscription->tenant))) {
                        continue;
                    }

                    $this->remind($subscription, $invoice, $notifications);
                }
            });

        return self::SUCCESS;
    }

    /** One reminder per invoice, only while it is still unpaid and the SSB is close to losing access. */
    private function needsReminder(SubscriptionInvoice $invoice, SubscriptionState $state): bool
    {
        return $invoice->status === SubscriptionInvoiceStatus::Open
            && in_array($state, [SubscriptionState::Expiring, SubscriptionState::Grace, SubscriptionState::Locked], true)
            && ! Notification::query()->where('type', self::REMINDER_TYPE)->where('source_id', $invoice->getKey())->exists();
    }

    private function remind(TenantSubscription $subscription, SubscriptionInvoice $invoice, NotificationService $notifications): void
    {
        $dueOn = $invoice->due_on->toDateString();

        $notifications->createForUsers(
            $notifications->admins($subscription->tenant_id),
            self::REMINDER_TYPE,
            ['id' => 'Tagihan langganan menunggu pembayaran', 'en' => 'Subscription invoice awaiting payment'],
            [
                'id' => "Invoice {$invoice->number} jatuh tempo {$dueOn}. Bayar lewat menu Paket agar layanan tidak terkunci.",
                'en' => "Invoice {$invoice->number} is due on {$dueOn}. Pay it from the Paket menu to keep your service open.",
            ],
            ['invoice_id' => $invoice->getKey(), 'due_on' => $dueOn],
            $invoice,
        );
    }
}
