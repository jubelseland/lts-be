<?php

namespace App\Http\Controllers;

use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CompetitionPaymentProofDownloadController extends Controller
{
    public function __invoke(CompetitionPayment $payment): Response
    {
        $user = auth('lts')->user();

        abort_unless($user instanceof LtsUser && $user->is_active
            && $user->hasAnyPermission('entries.view', 'competition-finance.view', 'competition-finance.manage'), 403);

        $expectedDirectory = 'competition-payment-proofs/' . $payment->competition_invoice_id . '/';
        $path = $payment->proof_path;

        abort_unless(is_string($path)
            && Str::startsWith($path, $expectedDirectory)
            && ! Str::contains($path, ['..', '\\']), 404);

        $s3Disk = Storage::disk('s3');
        $s3FileExists = $s3Disk->exists($path);

        abort_unless($s3FileExists || Storage::disk('lts-private')->exists($path), 404);

        $isInline = request()->boolean('inline');
        $headers = [
            'Content-Type' => $payment->proof_mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($s3FileExists) {
            if ($isInline) {
                return response($s3Disk->get($path) ?? '', 200, $headers);
            }

            return $s3Disk->download($path, $payment->proof_original_name ?: basename($path), $headers);
        }

        if ($isInline) {
            return response()->file(Storage::disk('lts-private')->path($path), $headers);
        }

        return response()->download(
            Storage::disk('lts-private')->path($path),
            $payment->proof_original_name ?: basename($path),
            $headers,
        );
    }
}
