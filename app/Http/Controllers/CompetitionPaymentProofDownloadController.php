<?php

namespace App\Http\Controllers;

use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CompetitionPaymentProofDownloadController extends Controller
{
    public const string VIEWER_LTS = 'lts';

    public const string VIEWER_SSB = 'ssb';

    public const string VIEWER_PLATFORM = 'platform';

    public function __invoke(CompetitionPayment $payment, string $viewer = self::VIEWER_LTS): Response
    {
        abort_unless($this->viewerMayOpen($payment, $viewer), 403);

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

    private function viewerMayOpen(CompetitionPayment $payment, string $viewer): bool
    {
        return match ($viewer) {
            self::VIEWER_LTS => $this->ltsUserMayOpen(),
            self::VIEWER_SSB => $this->ssbUserMayOpen($payment),
            self::VIEWER_PLATFORM => $this->platformUserMayOpen(),
            default => false,
        };
    }

    private function ltsUserMayOpen(): bool
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser && $user->is_active
            && $user->hasAnyPermission('entries.view', 'competition-finance.view', 'competition-finance.manage');
    }

    private function ssbUserMayOpen(CompetitionPayment $payment): bool
    {
        $user = auth('web')->user();

        if (! $user instanceof User || ! $user->is_active || $user->tenant_id === null) {
            return false;
        }

        $payment->loadMissing('invoice.entry');

        return (string) $payment->invoice?->entry?->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('tournament.team.manage'));
    }

    private function platformUserMayOpen(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->is_active;
    }
}
