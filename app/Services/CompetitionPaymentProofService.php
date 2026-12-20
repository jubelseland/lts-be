<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\User;
use App\Support\ImageStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CompetitionPaymentProofService
{
    private const int MAX_FILE_SIZE = ImageStorage::MAX_SIZE_KB * 1024;

    /** @var list<string> */
    private const array ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /** @param  bool  $withRegistration  The proof is sent together with the registration, whose notification already covers it. */
    public function submit(
        CompetitionInvoice $invoice,
        User $submitter,
        UploadedFile $file,
        string $paidAt,
        ?string $reference = null,
        ?string $notes = null,
        CompetitionPaymentMethod $method = CompetitionPaymentMethod::BankTransfer,
        bool $withRegistration = false,
    ): CompetitionPayment {
        $this->authorizeSubmission($submitter);
        $validated = validator([
            'paid_at' => $paidAt,
            'reference' => $reference,
            'notes' => $notes,
        ], [
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'reference' => ['nullable', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        $mimeType = $file->getMimeType() ?: '';
        $fileSize = $file->getSize();

        if (! $file->isValid() || ! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['proof_file' => 'Gunakan foto bukti pembayaran berformat JPEG, PNG, atau WebP.']);
        }

        if ($fileSize === false || $fileSize < 1 || $fileSize > self::MAX_FILE_SIZE) {
            throw ValidationException::withMessages(['proof_file' => 'Ukuran foto bukti pembayaran maksimal 5 MB.']);
        }

        $storedPath = null;
        $disk = Storage::disk('s3');

        try {
            return DB::transaction(function () use ($invoice, $submitter, $file, $validated, $disk, $method, $withRegistration, &$storedPath): CompetitionPayment {
                $entry = CompetitionEntry::query()->lockForUpdate()
                    ->with('category.competition')
                    ->whereKey($invoice->competition_entry_id)
                    ->firstOrFail();
                $lockedInvoice = CompetitionInvoice::query()->lockForUpdate()
                    ->whereKey($invoice->getKey())
                    ->where('competition_entry_id', $entry->getKey())
                    ->firstOrFail();

                if ((string) $entry->tenant_id !== (string) $submitter->tenant_id) {
                    abort(404);
                }

                if (! in_array($entry->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true)) {
                    throw ValidationException::withMessages(['invoice' => 'Bukti pembayaran hanya dapat dikirim selama pendaftaran sedang diproses.']);
                }

                if ($entry->category->competition->status !== CompetitionStatus::Registration) {
                    throw ValidationException::withMessages(['invoice' => 'Kompetisi tidak sedang membuka pendaftaran.']);
                }

                if ($lockedInvoice->cancelled_at !== null || ($entry->category->registration_fee ?? 0) < 1) {
                    throw ValidationException::withMessages(['invoice' => 'Tagihan ini tidak dapat menerima bukti pembayaran.']);
                }

                if ($lockedInvoice->payments()->where('status', CompetitionPaymentStatus::PendingVerification)->exists()) {
                    throw ValidationException::withMessages(['proof_file' => 'Bukti pembayaran sebelumnya masih menunggu verifikasi.']);
                }

                $paid = (int) $lockedInvoice->payments()
                    ->where('status', CompetitionPaymentStatus::Verified)
                    ->whereNull('voided_at')
                    ->sum('amount');
                $outstanding = (int) $lockedInvoice->amount - $paid;

                if ($outstanding < 1) {
                    throw ValidationException::withMessages(['invoice' => 'Tagihan ini sudah lunas.']);
                }

                $directory = 'competition-payment-proofs/' . $lockedInvoice->getKey();
                $storedPath = ImageStorage::storeWithVisibility($file, $directory, 'private');

                if (! is_string($storedPath) || blank($storedPath)) {
                    throw ValidationException::withMessages(['proof_file' => 'Bukti pembayaran gagal disimpan. Silakan coba kembali.']);
                }

                $feeAttributes = $method === CompetitionPaymentMethod::Qris
                    ? app(CompetitionPaymentFeeQuoter::class)->quote($outstanding)->toPaymentAttributes()
                    : [];

                $payment = new CompetitionPayment([
                    ...$feeAttributes,
                    'competition_invoice_id' => $lockedInvoice->getKey(),
                    'amount' => $outstanding,
                    'method' => $method,
                    'status' => CompetitionPaymentStatus::PendingVerification,
                    'reference' => filled($validated['reference'] ?? null) ? trim($validated['reference']) : null,
                    'proof_path' => $storedPath,
                    'proof_original_name' => $this->webpName($file->getClientOriginalName()),
                    'proof_mime_type' => 'image/webp',
                    'proof_file_size' => $disk->size($storedPath),
                    'paid_at' => CarbonImmutable::parse($validated['paid_at'])->setTimezone(config('app.timezone')),
                    'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
                    'submitted_by_user_id' => $submitter->getKey(),
                ]);
                $payment->saveOrFail();
                app(LtsWorkflowNotificationService::class)->paymentProofSubmitted((string) $payment->getKey(), $withRegistration);

                return $payment->refresh();
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath)) {
                $disk->delete($storedPath);
            }

            throw $exception;
        }
    }

    private function authorizeSubmission(User $submitter): void
    {
        if (! $submitter->is_active || $submitter->tenant_id === null
            || (! $submitter->hasRole('admin') && ! $submitter->hasPermission('tournament.team.manage'))) {
            abort(403);
        }
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return Str::limit(trim($name) ?: 'bukti-transfer', 255, '');
    }

    private function webpName(string $name): string
    {
        $safeName = $this->safeOriginalName($name);
        $filename = pathinfo($safeName, PATHINFO_FILENAME);

        return Str::limit(($filename ?: 'bukti-transfer') . '.webp', 255, '');
    }
}
