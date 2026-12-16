<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionPayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Student;
use App\Models\SubscriptionPaymentProof;
use App\Support\RupiahFormatter;
use Illuminate\Support\Facades\DB;

/**
 * Tells an SSB about things decided or submitted outside its own dashboard: by the public site, LTS or the Platform.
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
                $this->notifications->admins((string) $student->tenant_id),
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
                    ? ['id' => 'Tagihan ' . $invoice->invoice_number . ' sudah lunas. Paket aktif diperbarui.', 'en' => 'Invoice ' . $invoice->invoice_number . ' is paid. Your plan is updated.']
                    : ['id' => 'Tagihan ' . $invoice->invoice_number . ' ditolak: ' . $proof->rejection_reason . '. Silakan unggah ulang.', 'en' => 'Invoice ' . $invoice->invoice_number . ' was rejected: ' . $proof->rejection_reason . '. Please upload again.'],
                ['invoice_id' => (string) $invoice->getKey(), 'status' => $approved ? 'approved' : 'rejected'],
                $proof,
            );
        });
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
            $studentName = $bill->student?->name ?? 'Siswa';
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
