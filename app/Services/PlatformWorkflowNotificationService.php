<?php

namespace App\Services;

use App\Filament\Platform\Pages\WalletReconciliation;
use App\Filament\Platform\Resources\SsbWithdrawals\SsbWithdrawalResource;
use App\Filament\Platform\Resources\StudentPaymentVerifications\StudentPaymentVerificationResource;
use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Filament\Platform\Resources\TenantApplications\TenantApplicationResource;
use App\Models\BtnPaymentEvent;
use App\Models\FinancePaymentAttempt;
use App\Models\PlatformUser;
use App\Models\SsbWithdrawal;
use App\Models\SubscriptionPaymentProof;
use App\Models\TenantApplication;
use App\Support\RupiahFormatter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells every active Platform admin about work waiting on the Platform dashboard.
 *
 * Links are relative because submissions arrive from other hosts (tenant portals and the PWA API).
 */
class PlatformWorkflowNotificationService
{
    public function subscriptionProofSubmitted(string $proofId): void
    {
        DB::afterCommit(function () use ($proofId): void {
            $proof = SubscriptionPaymentProof::query()->with(['invoice.tenant'])->find($proofId);
            $invoice = $proof?->invoice;

            if (! $invoice) {
                return;
            }

            $this->send(
                'Bukti langganan menunggu verifikasi',
                implode(' · ', [$invoice->tenant->name, $invoice->number, RupiahFormatter::format((int) $invoice->total_amount)]),
                SubscriptionInvoiceResource::getUrl('index', ['search' => $invoice->number], isAbsolute: false, panel: 'platform'),
                category: 'subscription',
            );
        });
    }

    public function studentProofSubmitted(string $attemptId): void
    {
        DB::afterCommit(function () use ($attemptId): void {
            $attempt = FinancePaymentAttempt::query()->with(['financeBill.student', 'financeBill.tenant'])->find($attemptId);
            $bill = $attempt?->financeBill;

            if (! $bill) {
                return;
            }

            $this->send(
                'Bukti tagihan siswa menunggu verifikasi',
                implode(' · ', array_filter([$bill->student?->name, $bill->tenant?->name, $bill->invoice_number, RupiahFormatter::format((int) $attempt->grossAmount())])),
                StudentPaymentVerificationResource::getUrl('index', filled($bill->invoice_number) ? ['search' => $bill->invoice_number] : ['tab' => 'pending'], isAbsolute: false, panel: 'platform'),
                category: 'payment',
            );
        });
    }

    /**
     * The bank confirmed a payment that could not be posted to a bill, so the money is paid but nobody's ledger shows it.
     *
     * A failure here must never undo how the bank callback was handled.
     */
    public function btnPaymentNeedsReconciliation(string $eventId): void
    {
        DB::afterCommit(function () use ($eventId): void {
            try {
                $event = BtnPaymentEvent::query()->find($eventId);

                if (! $event) {
                    return;
                }

                $this->send(
                    'Pembayaran bank perlu direkonsiliasi',
                    implode(' · ', array_filter([
                        $event->paid_amount !== null ? RupiahFormatter::format((int) round((float) $event->paid_amount)) : 'Nominal tidak terbaca',
                        'VA ' . substr((string) $event->virtual_account_no, -4),
                        str_replace('_', ' ', (string) ($event->error_code ?? $event->reconciliation_status)),
                    ])),
                    WalletReconciliation::getUrl(isAbsolute: false, panel: 'platform'),
                    category: 'payment',
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function withdrawalRequested(string $withdrawalId): void
    {
        DB::afterCommit(function () use ($withdrawalId): void {
            $withdrawal = SsbWithdrawal::query()->with('tenant')->find($withdrawalId);

            if (! $withdrawal) {
                return;
            }

            $this->send(
                $withdrawal->isAutomatic() ? 'Penarikan otomatis menunggu transfer' : 'Penarikan dana menunggu transfer',
                implode(' · ', array_filter([$withdrawal->tenant?->name, RupiahFormatter::format((int) $withdrawal->amount), $withdrawal->bank_name])),
                SsbWithdrawalResource::getUrl('index', ['tab' => 'requested'], isAbsolute: false, panel: 'platform'),
                category: 'withdrawal',
            );
        });
    }

    public function withdrawalCancelled(string $withdrawalId): void
    {
        DB::afterCommit(function () use ($withdrawalId): void {
            $withdrawal = SsbWithdrawal::query()->with('tenant')->find($withdrawalId);

            if (! $withdrawal) {
                return;
            }

            $this->send(
                'Penarikan dana dibatalkan SSB',
                implode(' · ', array_filter([$withdrawal->tenant?->name, RupiahFormatter::format((int) $withdrawal->amount), 'Tidak perlu ditransfer'])),
                SsbWithdrawalResource::getUrl('index', ['tab' => 'cancelled'], isAbsolute: false, panel: 'platform'),
                category: 'withdrawal',
            );
        });
    }

    public function tenantApplicationSubmitted(string $applicationId): void
    {
        DB::afterCommit(function () use ($applicationId): void {
            $application = TenantApplication::query()->find($applicationId);

            if (! $application) {
                return;
            }

            $this->send(
                'Pendaftaran SSB baru menunggu peninjauan',
                implode(' · ', array_filter([$application->academy_name, $application->city, $application->contact_name])),
                TenantApplicationResource::getUrl('index', isAbsolute: false, panel: 'platform'),
                category: 'application',
            );
        });
    }

    private function send(string $title, string $body, string $url, string $category): void
    {
        foreach (PlatformUser::query()->where('is_active', true)->lazyById() as $recipient) {
            Notification::make()
                ->title($title)
                ->body($body)
                ->status('warning')
                ->viewData(['category' => $category, 'occurred_at' => now()->toIso8601String()])
                ->actions([
                    Action::make('open')
                        ->label('Buka')
                        ->url($url)
                        ->button(),
                ])
                ->sendToDatabase($recipient);
        }
    }
}
