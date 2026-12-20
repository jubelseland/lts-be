<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\CompetitionRoster;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Student;
use App\Models\SubscriptionPaymentProof;
use App\Models\User;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tells an SSB about things decided or submitted outside its own dashboard: by the public site, LTS, the Platform or the bank.
 *
 * Titles name nobody because they are also sent as push content.
 */
class SsbWorkflowNotificationService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function studentRegistrationSubmitted(string $studentId): void
    {
        DB::afterCommit(function () use ($studentId): void {
            $student = Student::query()->find($studentId);

            if (! $student) {
                return;
            }

            $this->notifications->createForUsers(
                $this->notifications->studentRegistrationReviewers((string) $student->tenant_id),
                'student_registration_submitted',
                ['id' => 'Pendaftaran siswa baru', 'en' => 'New student registration'],
                ['id' => $student->name . ' mendaftar lewat halaman publik dan menunggu ditinjau.', 'en' => $student->name . ' registered on the public page and is awaiting review.'],
                ['student_id' => (string) $student->getKey(), 'subject_name' => $student->name],
                $student,
            );
        });
    }

    public function competitionEntryReviewed(string $entryId): void
    {
        DB::afterCommit(function () use ($entryId): void {
            $entry = CompetitionEntry::query()->with(['category.competition', 'tenant', 'tournamentTeam'])->find($entryId);

            if (! $entry || blank($entry->tenant_id)) {
                return;
            }

            $approved = $entry->status === CompetitionEntryStatus::Approved;
            $context = $entry->category->competition->name . ' · ' . $entry->category->name . ' · ' . $entry->participantLabel();

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                $approved ? 'competition_entry_approved' : 'competition_entry_rejected',
                $approved
                    ? ['id' => 'Pendaftaran kompetisi disetujui', 'en' => 'Competition entry approved']
                    : ['id' => 'Pendaftaran kompetisi ditolak', 'en' => 'Competition entry rejected'],
                $approved
                    ? ['id' => $context . ' sudah disetujui LTS.', 'en' => $context . ' was approved by LTS.']
                    : ['id' => $context . ' ditolak LTS: ' . $entry->rejection_reason, 'en' => $context . ' was rejected by LTS: ' . $entry->rejection_reason],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $approved ? 'approved' : 'rejected'],
                $entry,
            );
        });
    }

    /**
     * LTS withdrew or disqualified a team of this SSB, so it stops taking part without the SSB having done anything.
     */
    public function competitionEntryRemoved(string $entryId): void
    {
        DB::afterCommit(function () use ($entryId): void {
            $entry = CompetitionEntry::query()->with(['category.competition', 'tenant', 'tournamentTeam'])->find($entryId);

            if (! $entry || blank($entry->tenant_id)) {
                return;
            }

            $disqualified = $entry->status === CompetitionEntryStatus::Disqualified;
            $context = $entry->category->competition->name . ' · ' . $entry->category->name . ' · ' . $entry->participantLabel();
            $reason = $disqualified ? $entry->disqualification_reason : $entry->withdrawal_reason;

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                $disqualified ? 'competition_entry_disqualified' : 'competition_entry_withdrawn',
                $disqualified
                    ? ['id' => 'Peserta didiskualifikasi', 'en' => 'Entry disqualified']
                    : ['id' => 'Pendaftaran kompetisi ditarik', 'en' => 'Competition entry withdrawn'],
                $disqualified
                    ? ['id' => $context . ' didiskualifikasi LTS: ' . $reason, 'en' => $context . ' was disqualified by LTS: ' . $reason]
                    : ['id' => $context . ' ditarik LTS: ' . $reason, 'en' => $context . ' was withdrawn by LTS: ' . $reason],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $disqualified ? 'disqualified' : 'withdrawn'],
                $entry,
            );
        });
    }

    /**
     * The competition an SSB takes part in started or was cancelled. Every SSB hears it once, however many teams it fields.
     */
    public function competitionStatusChanged(string $competitionId): void
    {
        DB::afterCommit(function () use ($competitionId): void {
            $competition = Competition::query()->find($competitionId);

            if (! $competition || ! in_array($competition->status, [CompetitionStatus::Active, CompetitionStatus::Cancelled], true)) {
                return;
            }

            $cancelled = $competition->status === CompetitionStatus::Cancelled;
            $involvedStatuses = $cancelled
                ? [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview, CompetitionEntryStatus::Approved]
                : [CompetitionEntryStatus::Approved];
            $tenantIds = CompetitionEntry::query()
                ->whereHas('category', fn (Builder $query): Builder => $query->where('competition_id', $competition->getKey()))
                ->whereIn('status', $involvedStatuses)
                ->whereNotNull('tenant_id')
                ->distinct()
                ->pluck('tenant_id');

            foreach ($tenantIds as $tenantId) {
                $this->notifications->createForUsers(
                    $this->notifications->admins((string) $tenantId),
                    $cancelled ? 'competition_cancelled' : 'competition_started',
                    $cancelled
                        ? ['id' => 'Kompetisi dibatalkan', 'en' => 'Competition cancelled']
                        : ['id' => 'Kompetisi dimulai', 'en' => 'Competition started'],
                    $cancelled
                        ? ['id' => $competition->name . ' dibatalkan oleh LTS.', 'en' => $competition->name . ' was cancelled by LTS.']
                        : ['id' => $competition->name . ' sudah dimulai.', 'en' => $competition->name . ' has started.'],
                    ['competition_id' => (string) $competition->getKey(), 'status' => $cancelled ? 'cancelled' : 'started'],
                    $competition,
                );
            }
        });
    }

    public function competitionRegistrationOpened(Competition $competition, string $tenantId): void
    {
        $this->notifications->createForUsers(
            $this->notifications->admins($tenantId),
            'competition_registration_opened',
            ['id' => 'Pendaftaran kompetisi dibuka', 'en' => 'Competition registration open'],
            ['id' => $competition->name . ' sudah membuka pendaftaran.', 'en' => $competition->name . ' is open for registration.'],
            ['competition_id' => (string) $competition->getKey(), 'status' => 'registration', 'subject_name' => $competition->name],
            $competition,
        );
    }

    /**
     * LTS added age categories to a competition that already takes registrations.
     */
    public function competitionCategoriesAdded(Competition $competition, string $categoryNames, string $tenantId): void
    {
        $context = $competition->name . ' · ' . $categoryNames;

        $this->notifications->createForUsers(
            $this->notifications->admins($tenantId),
            'competition_category_opened',
            ['id' => 'Ada kompetisi yang bisa diikuti', 'en' => 'A competition is open to you'],
            ['id' => $context . ' sudah bisa diikuti. Daftarkan tim Anda.', 'en' => $context . ' is open. Register your team.'],
            ['competition_id' => (string) $competition->getKey(), 'status' => 'registration', 'subject_name' => $competition->name],
            $competition,
        );
    }

    /**
     * LTS rejected or withdrew one player, so the team fields fewer players than the SSB registered.
     */
    public function competitionRosterRemoved(string $rosterId): void
    {
        DB::afterCommit(function () use ($rosterId): void {
            $roster = CompetitionRoster::query()->with(['student', 'entry.category.competition', 'entry.tenant', 'entry.tournamentTeam'])->find($rosterId);
            $entry = $roster?->entry;

            if (! $roster || ! $entry || blank($entry->tenant_id)) {
                return;
            }

            $rejected = $roster->status === CompetitionRosterStatus::Rejected;
            $reason = $rejected ? $roster->rejection_reason : $roster->withdrawal_reason;
            $context = ($roster->student->name ?? 'Pemain') . ' · ' . $this->entryContext($entry);

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                $rejected ? 'competition_roster_rejected' : 'competition_roster_withdrawn',
                $rejected
                    ? ['id' => 'Pemain ditolak dari roster', 'en' => 'Player rejected from roster']
                    : ['id' => 'Pemain ditarik dari roster', 'en' => 'Player withdrawn from roster'],
                $rejected
                    ? ['id' => $context . ' ditolak LTS: ' . $reason, 'en' => $context . ' was rejected by LTS: ' . $reason]
                    : ['id' => $context . ' ditarik LTS: ' . $reason, 'en' => $context . ' was withdrawn by LTS: ' . $reason],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $rejected ? 'rejected' : 'withdrawn'],
                $roster,
            );
        });
    }

    /** @param  'issued'|'cancelled'  $change */
    public function competitionInvoiceChanged(string $invoiceId, string $change): void
    {
        DB::afterCommit(function () use ($invoiceId, $change): void {
            $invoice = CompetitionInvoice::query()->with(['entry.category.competition', 'entry.tenant', 'entry.tournamentTeam'])->find($invoiceId);
            $entry = $invoice?->entry;

            if (! $invoice || ! $entry || blank($entry->tenant_id)) {
                return;
            }

            $issued = $change === 'issued';
            $context = $invoice->invoice_number . ' · ' . $this->entryContext($entry) . ' · ' . RupiahFormatter::format((int) $invoice->amount);
            $dueDate = $invoice->due_at?->setTimezone(TenantTimezone::forTenantId((string) $entry->tenant_id))->format('d M Y');

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                'competition_invoice_' . $change,
                $issued
                    ? ['id' => 'Tagihan kompetisi baru', 'en' => 'New competition invoice']
                    : ['id' => 'Tagihan kompetisi dibatalkan', 'en' => 'Competition invoice cancelled'],
                $issued
                    ? ['id' => $context . ($dueDate !== null ? ' · jatuh tempo ' . $dueDate : '') . '.', 'en' => $context . ($dueDate !== null ? ' · due ' . $dueDate : '') . '.']
                    : ['id' => $context . ' dibatalkan LTS: ' . $invoice->cancellation_reason, 'en' => $context . ' was cancelled by LTS: ' . $invoice->cancellation_reason],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $change, 'subject_name' => $invoice->invoice_number],
                $invoice,
            );
        });
    }

    /**
     * LTS entered a payment itself, or took back one it had accepted, which leaves the SSB owing again.
     */
    public function competitionPaymentAdjusted(string $paymentId): void
    {
        DB::afterCommit(function () use ($paymentId): void {
            $payment = CompetitionPayment::query()->with(['invoice.entry.category.competition'])->find($paymentId);
            $invoice = $payment?->invoice;
            $entry = $invoice?->entry;

            if (! $payment || ! $invoice || ! $entry || blank($entry->tenant_id)) {
                return;
            }

            $voided = $payment->voided_at !== null;
            $context = $invoice->invoice_number . ' · ' . $entry->category->competition->name . ' · ' . RupiahFormatter::format((int) $payment->amount);

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                $voided ? 'competition_payment_voided' : 'competition_payment_recorded',
                $voided
                    ? ['id' => 'Pembayaran kompetisi dibatalkan', 'en' => 'Competition payment voided']
                    : ['id' => 'Pembayaran kompetisi dicatat', 'en' => 'Competition payment recorded'],
                $voided
                    ? ['id' => $context . ' dibatalkan LTS: ' . $payment->void_reason . '. Tagihan ini kembali belum lunas.', 'en' => $context . ' was voided by LTS: ' . $payment->void_reason . '. This invoice is unpaid again.']
                    : ['id' => $context . ' sudah dicatat LTS.', 'en' => $context . ' was recorded by LTS.'],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $voided ? 'cancelled' : 'paid', 'subject_name' => $invoice->invoice_number],
                $payment,
            );
        });
    }

    /** @param  array<int, string>  $entryIds */
    public function competitionEntriesQualified(array $entryIds): void
    {
        $this->announceToEntries(
            $entryIds,
            'competition_entry_qualified',
            ['id' => 'Tim Anda lolos ke fase gugur', 'en' => 'Your team reached the knockout phase'],
            fn (string $context): array => ['id' => $context . ' lolos ke fase gugur.', 'en' => $context . ' reached the knockout phase.'],
        );
    }

    /** @param  1|2|3  $place */
    public function competitionPodiumDecided(string $entryId, int $place): void
    {
        $this->announceToEntries(
            [$entryId],
            'competition_entry_podium',
            ['id' => 'Tim Anda meraih juara ' . $place, 'en' => 'Your team finished in place ' . $place],
            fn (string $context): array => ['id' => $context . ' meraih juara ' . $place . '.', 'en' => $context . ' finished in place ' . $place . '.'],
        );
    }

    /**
     * @param  array<int, string>  $entryIds
     * @param  array{id: string, en: string}  $title
     * @param  Closure(string): array{id: string, en: string}  $message
     */
    private function announceToEntries(array $entryIds, string $type, array $title, Closure $message): void
    {
        DB::afterCommit(function () use ($entryIds, $type, $title, $message): void {
            $entries = CompetitionEntry::query()
                ->with(['category.competition', 'tenant', 'tournamentTeam'])
                ->whereKey($entryIds)
                ->whereNotNull('tenant_id')
                ->get();

            foreach ($entries as $entry) {
                $this->notifications->createForUsers(
                    $this->notifications->admins((string) $entry->tenant_id),
                    $type,
                    $title,
                    $message($this->entryContext($entry)),
                    ['competition_entry_id' => (string) $entry->getKey(), 'status' => 'completed'],
                    $entry,
                );
            }
        });
    }

    private function entryContext(CompetitionEntry $entry): string
    {
        return $entry->category->competition->name . ' · ' . $entry->category->name . ' · ' . $entry->participantLabel();
    }

    public function competitionPaymentReviewed(string $paymentId): void
    {
        DB::afterCommit(function () use ($paymentId): void {
            $payment = CompetitionPayment::query()->with(['invoice.entry.category.competition'])->find($paymentId);
            $invoice = $payment?->invoice;
            $entry = $invoice?->entry;

            if (! $payment || ! $invoice || ! $entry || blank($entry->tenant_id)) {
                return;
            }

            $verified = $payment->status === CompetitionPaymentStatus::Verified;
            $context = $invoice->invoice_number . ' · ' . $entry->category->competition->name . ' · ' . RupiahFormatter::format((int) $payment->amount);

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $entry->tenant_id),
                $verified ? 'competition_payment_verified' : 'competition_payment_rejected',
                $verified
                    ? ['id' => 'Pembayaran kompetisi terverifikasi', 'en' => 'Competition payment verified']
                    : ['id' => 'Bukti pembayaran kompetisi ditolak', 'en' => 'Competition payment proof rejected'],
                $verified
                    ? ['id' => $context . ' sudah diverifikasi LTS.', 'en' => $context . ' was verified by LTS.']
                    : ['id' => $context . ' ditolak LTS: ' . $payment->rejection_reason, 'en' => $context . ' was rejected by LTS: ' . $payment->rejection_reason],
                ['competition_entry_id' => (string) $entry->getKey(), 'status' => $verified ? 'paid' : 'rejected'],
                $payment,
            );
        });
    }

    public function subscriptionProofReviewed(string $proofId): void
    {
        DB::afterCommit(function () use ($proofId): void {
            $proof = SubscriptionPaymentProof::query()->with('invoice')->find($proofId);
            $invoice = $proof?->invoice;

            if (! $proof || ! $invoice) {
                return;
            }

            $approved = $proof->status === SubscriptionPaymentProof::STATUS_APPROVED;

            $this->notifications->createForUsers(
                $this->notifications->admins((string) $proof->tenant_id),
                $approved ? 'subscription_payment_approved' : 'subscription_payment_rejected',
                $approved
                    ? ['id' => 'Pembayaran langganan disetujui', 'en' => 'Subscription payment approved']
                    : ['id' => 'Bukti langganan ditolak', 'en' => 'Subscription proof rejected'],
                $approved
                    ? ['id' => 'Tagihan ' . $invoice->number . ' sudah lunas. Paket aktif diperbarui.', 'en' => 'Invoice ' . $invoice->number . ' is paid. Your plan is updated.']
                    : ['id' => 'Tagihan ' . $invoice->number . ' ditolak: ' . $proof->rejection_reason . '. Silakan unggah ulang.', 'en' => 'Invoice ' . $invoice->number . ' was rejected: ' . $proof->rejection_reason . '. Please upload again.'],
                ['invoice_id' => (string) $invoice->getKey(), 'status' => $approved ? 'approved' : 'rejected'],
                $proof,
            );
        });
    }

    /**
     * The bank confirmed a virtual-account payment on its own, so nobody at the SSB recorded it and nobody told the student.
     */
    public function studentBillPaidByBank(string $paymentId): void
    {
        DB::afterCommit(function () use ($paymentId): void {
            $payment = FinancePayment::query()->with(['financeBill.student.user'])->find($paymentId);
            $bill = $payment?->financeBill;

            if (! $payment || ! $bill) {
                return;
            }

            $studentName = $bill->student->name ?? 'Siswa';
            $amount = RupiahFormatter::format((int) round((float) $payment->amount_paid));

            if ($bill->student?->user instanceof User) {
                $this->notifications->create(
                    $bill->student->user,
                    'finance_payment_settled',
                    ['id' => 'Pembayaran berhasil', 'en' => 'Payment received'],
                    ['id' => 'Pembayaran untuk tagihan ' . $bill->title_id . ' sudah diterima.', 'en' => 'Payment for bill ' . $bill->title_id . ' has been received.'],
                    ['finance_bill_id' => (string) $bill->getKey(), 'payment_id' => (string) $payment->getKey(), 'status' => $bill->status],
                    $bill,
                );
            }

            $this->notifications->createForUsers(
                $this->notifications->financePaymentReviewers((string) $bill->tenant_id),
                'finance_payment_received',
                ['id' => 'Pembayaran masuk lewat bank', 'en' => 'Bank payment received'],
                ['id' => $studentName . ' · ' . $bill->title_id . ' · ' . $amount . ' sudah dikonfirmasi bank.', 'en' => $studentName . ' · ' . $bill->title_id . ' · ' . $amount . ' was confirmed by the bank.'],
                ['finance_bill_id' => (string) $bill->getKey(), 'payment_id' => (string) $payment->getKey(), 'status' => $bill->status, 'subject_name' => $studentName],
                $bill,
            );
        });
    }

    /**
     * Tells every SSB that fields a team in the match about a schedule change or the official result.
     *
     * @param  'scheduled'|'rescheduled'|'postponed'|'cancelled'|'completed'|'reopened'  $change
     * @param  string|null  $exceptEntryId  An entry whose SSB already knows, for example the one just disqualified.
     */
    public function competitionMatchChanged(string $matchId, string $change, ?string $exceptEntryId = null): void
    {
        DB::afterCommit(function () use ($matchId, $change, $exceptEntryId): void {
            $match = CompetitionMatch::query()
                ->with(['category.competition', 'homeEntry.tournamentTeam', 'awayEntry.tournamentTeam', 'venue', 'result'])
                ->find($matchId);

            if (! $match) {
                return;
            }

            $tenantIds = collect([$match->homeEntry, $match->awayEntry])
                ->filter(fn (?CompetitionEntry $entry): bool => $entry !== null && filled($entry->tenant_id) && (string) $entry->getKey() !== $exceptEntryId)
                ->map(fn (CompetitionEntry $entry): string => (string) $entry->tenant_id)
                ->unique()
                ->values();

            foreach ($tenantIds as $tenantId) {
                $this->notifications->createForUsers(
                    $this->notifications->admins($tenantId),
                    'competition_match_' . $change,
                    $this->matchChangeTitle($change),
                    $this->matchChangeMessage($match, $change, $tenantId),
                    ['competition_match_id' => (string) $match->getKey(), 'status' => $change],
                    $match,
                );
            }
        });
    }

    /** @return array{id: string, en: string} */
    private function matchChangeTitle(string $change): array
    {
        return match ($change) {
            'scheduled' => ['id' => 'Pertandingan dijadwalkan', 'en' => 'Match scheduled'],
            'rescheduled' => ['id' => 'Jadwal pertandingan diubah', 'en' => 'Match rescheduled'],
            'postponed' => ['id' => 'Pertandingan ditunda', 'en' => 'Match postponed'],
            'cancelled' => ['id' => 'Pertandingan dibatalkan', 'en' => 'Match cancelled'],
            'reopened' => ['id' => 'Hasil pertandingan dibuka kembali', 'en' => 'Match result reopened'],
            default => ['id' => 'Hasil pertandingan resmi', 'en' => 'Official match result'],
        };
    }

    /** @return array{id: string, en: string} */
    private function matchChangeMessage(CompetitionMatch $match, string $change, string $tenantId): array
    {
        $home = $match->homeEntry?->participantLabel() ?? 'TBD';
        $away = $match->awayEntry?->participantLabel() ?? 'TBD';
        $context = $home . ' vs ' . $away . ' · ' . $match->category->competition->name;
        $kickoff = $match->kickoff_at !== null
            ? $match->kickoff_at->setTimezone(TenantTimezone::forTenantId($tenantId))->format('d M Y H:i')
            : null;

        return match ($change) {
            'scheduled', 'rescheduled' => [
                'id' => $context . ($kickoff !== null ? ' · ' . $kickoff : '') . ($match->venue !== null ? ' · ' . $match->venue->name : ''),
                'en' => $context . ($kickoff !== null ? ' · ' . $kickoff : '') . ($match->venue !== null ? ' · ' . $match->venue->name : ''),
            ],
            'postponed', 'cancelled' => [
                'id' => $context . ': ' . $match->status_reason,
                'en' => $context . ': ' . $match->status_reason,
            ],
            'reopened' => [
                'id' => $context . ': ' . $match->result?->reopen_reason . '. Skor sebelumnya belum final.',
                'en' => $context . ': ' . $match->result?->reopen_reason . '. The previous score is not final.',
            ],
            default => [
                'id' => $context . ' · skor ' . ($match->result->home_score ?? '-') . '-' . ($match->result->away_score ?? '-'),
                'en' => $context . ' · score ' . ($match->result->home_score ?? '-') . '-' . ($match->result->away_score ?? '-'),
            ],
        };
    }

    public function studentProofReviewed(string $attemptId): void
    {
        DB::afterCommit(function () use ($attemptId): void {
            $attempt = FinancePaymentAttempt::query()->with(['financeBill.student'])->find($attemptId);
            $bill = $attempt?->financeBill;

            if (! $attempt || ! $bill) {
                return;
            }

            $approved = $attempt->status !== 'failed';
            $studentName = $bill->student->name ?? 'Siswa';
            $amount = RupiahFormatter::format((int) $attempt->grossAmount());

            $this->notifications->createForUsers(
                $this->notifications->financePaymentReviewers((string) $attempt->tenant_id),
                $approved ? 'finance_proof_approved' : 'finance_proof_rejected',
                $approved
                    ? ['id' => 'Pembayaran siswa terverifikasi', 'en' => 'Student payment verified']
                    : ['id' => 'Bukti pembayaran siswa ditolak', 'en' => 'Student payment proof rejected'],
                $approved
                    ? ['id' => $studentName . ' · ' . $bill->title_id . ' · ' . $amount . ' diverifikasi Platform dan masuk dompet SSB.', 'en' => $studentName . ' · ' . $bill->title_id . ' · ' . $amount . ' was verified by the Platform and added to the SSB wallet.']
                    : ['id' => $studentName . ' · ' . $bill->title_id . ' ditolak Platform: ' . $attempt->rejection_reason, 'en' => $studentName . ' · ' . $bill->title_id . ' was rejected by the Platform: ' . $attempt->rejection_reason],
                ['finance_bill_id' => (string) $bill->getKey(), 'status' => $approved ? 'approved' : 'rejected', 'subject_name' => $studentName],
                $attempt,
            );
        });
    }
}
