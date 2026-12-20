<?php

namespace App\Services;

use App\Enums\CompetitionPaymentStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Models\TenantApplication;
use App\Support\RupiahFormatter;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class LtsWorkflowNotificationService
{
    public function __construct(private readonly LtsNotificationRecipientResolver $recipients) {}

    public function entrySubmitted(string $entryId, ?LtsUser $actor = null): void
    {
        DB::afterCommit(function () use ($entryId, $actor): void {
            $entry = CompetitionEntry::query()->with(['category.competition', 'tenant', 'tournamentTeam', 'invoice.payments'])->find($entryId);

            if (! $entry) {
                return;
            }

            $category = $entry->category;
            $competition = $category->competition;
            $pendingPayment = $entry->invoice?->payments->firstWhere('status', CompetitionPaymentStatus::PendingVerification);
            $body = implode(' · ', array_filter([
                $entry->invoice?->invoice_number,
                $competition->name,
                $category->name,
                $entry->participantLabel(),
                $pendingPayment ? 'Bukti bayar ' . RupiahFormatter::format((int) $pendingPayment->amount) : null,
            ]));

            $this->sendToPermission(
                'entries.manage',
                'Pendaftaran baru menunggu peninjauan',
                $body,
                $this->entriesUrl($entry->invoice->invoice_number ?? $entry->display_name),
                $actor,
                category: 'entry',
                status: 'warning',
            );
        });
    }

    public function matchAwaitingResult(string $matchId, ?LtsUser $actor = null): void
    {
        DB::afterCommit(function () use ($matchId, $actor): void {
            $match = CompetitionMatch::query()->with([
                'category.competition', 'round', 'homeEntry.tournamentTeam', 'awayEntry.tournamentTeam',
            ])->find($matchId);

            if (! $match) {
                return;
            }

            $category = $match->category;
            if (! $category) {
                return;
            }

            $competition = $category->competition;

            $homeEntry = $match->homeEntry;
            $awayEntry = $match->awayEntry;

            if (! $homeEntry || ! $awayEntry) {
                return;
            }

            $competitionContext = $competition->name . ' · ' . $category->name;
            $matchTitle = $match->match_number
                ? 'Pertandingan #' . $match->match_number
                : ($match->round->name ?? 'Pertandingan');
            $body = $competitionContext . ' · ' . $matchTitle . ' · '
                . $homeEntry->display_name . ' vs '
                . $awayEntry->display_name;

            $this->sendToPermission(
                'results.manage',
                'Pertandingan menunggu hasil resmi',
                $body,
                CompetitionMatchResource::getUrl('operations', ['record' => $match->getKey()], isAbsolute: false, panel: 'lts'),
                $actor,
                category: 'match',
                status: 'warning',
            );
        });
    }

    public function invoiceSettled(string $invoiceId, ?LtsUser $actor = null): void
    {
        DB::afterCommit(function () use ($invoiceId, $actor): void {
            $invoice = CompetitionInvoice::query()->with(['entry.category.competition', 'entry.tenant', 'entry.tournamentTeam'])->find($invoiceId);

            if (! $invoice) {
                return;
            }

            $entry = $invoice->entry;
            if (! $entry) {
                return;
            }

            $category = $entry->category;
            $competition = $category->competition;
            $body = $invoice->invoice_number . ' · ' . $competition->name . ' · '
                . $entry->participantLabel() . ' · Lunas';

            $this->sendToPermission(
                'entries.manage',
                'Tagihan pendaftaran telah lunas',
                $body,
                $this->entriesUrl($invoice->invoice_number),
                $actor,
                category: 'payment',
                status: 'success',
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

            $this->sendToPermission(
                'tenant-applications.manage',
                'Pendaftaran SSB baru menunggu peninjauan',
                implode(' · ', array_filter([$application->academy_name, $application->city, $application->contact_name])),
                TenantApplicationResource::getUrl('index', isAbsolute: false, panel: 'lts'),
                null,
                category: 'application',
                status: 'warning',
            );
        });
    }

    /**
     * A proof sent together with the registration is announced once: staff who review entries already got the
     * registration notification, so only finance staff who did not are told about the payment.
     */
    public function paymentProofSubmitted(string $paymentId, bool $withRegistration = false): void
    {
        DB::afterCommit(function () use ($paymentId, $withRegistration): void {
            $payment = CompetitionPayment::query()
                ->with(['invoice.entry.category.competition', 'invoice.entry.tenant', 'invoice.entry.tournamentTeam'])
                ->find($paymentId);
            $invoice = $payment?->invoice;
            $entry = $invoice?->entry;

            if (! $payment || ! $invoice || ! $entry) {
                return;
            }

            $this->sendToPermission(
                'competition-finance.manage',
                'Bukti pembayaran menunggu verifikasi',
                implode(' · ', [
                    $invoice->invoice_number,
                    $entry->category->competition->name,
                    $entry->participantLabel(),
                    RupiahFormatter::format((int) $payment->amount),
                ]),
                fn (LtsUser $recipient): string => $recipient->hasAnyPermission('entries.view', 'entries.manage')
                    ? $this->entriesUrl($invoice->invoice_number)
                    : CompetitionInvoiceResource::getUrl('view', ['record' => $invoice->getKey()], isAbsolute: false, panel: 'lts'),
                null,
                category: 'payment',
                status: 'warning',
                exceptPermission: $withRegistration ? 'entries.manage' : null,
            );
        });
    }

    /** The entries table, already searched down to the row the notification is about. */
    private function entriesUrl(string $search): string
    {
        return CompetitionEntryResource::getUrl('index', ['search' => $search], isAbsolute: false, panel: 'lts');
    }

    /** @param  string|Closure(LtsUser): string  $url  A closure when the page depends on what the recipient may open. */
    private function sendToPermission(string $permission, string $title, string $body, string | Closure $url, ?LtsUser $actor, string $category, string $status, ?string $exceptPermission = null): void
    {
        foreach ($this->recipients->forPermission($permission, $actor ? (string) $actor->getKey() : null) as $recipient) {
            if ($exceptPermission !== null && $recipient->hasPermission($exceptPermission)) {
                continue;
            }

            Notification::make()
                ->title($title)
                ->body($body)
                ->status($status)
                ->viewData(['category' => $category, 'occurred_at' => now()->toIso8601String()])
                ->actions([
                    Action::make('open')
                        ->label('Buka')
                        ->url($url instanceof Closure ? $url($recipient) : $url)
                        ->button(),
                ])
                ->sendToDatabase($recipient);
        }
    }
}
