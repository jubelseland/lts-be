<?php

namespace App\Http\Controllers;

use App\Models\FinancePaymentAttempt;
use App\Models\PlatformUser;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class FinancePaymentProofDownloadController extends Controller
{
    public const string VIEWER_SSB = 'ssb';

    public const string VIEWER_PLATFORM = 'platform';

    public function __invoke(FinancePaymentAttempt $attempt, string $viewer = self::VIEWER_SSB): Response
    {
        abort_unless($attempt->isPlatformQris() && $this->viewerMayOpen($attempt, $viewer), 403);

        $expectedDirectory = 'finance-payment-proofs/' . $attempt->tenant_id . '/' . $attempt->finance_bill_id . '/';
        $path = $attempt->proof_path;

        abort_unless(is_string($path)
            && Str::startsWith($path, $expectedDirectory)
            && ! Str::contains($path, ['..', '\\']), 404);

        $disk = Storage::disk('s3');

        abort_unless($disk->exists($path), 404);

        // Stored proofs are WebP, but older rows still carry the type and name of the upload.
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $headers = [
            'Content-Type' => $extension === 'webp' ? 'image/webp' : ($attempt->proof_mime_type ?: 'application/octet-stream'),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (request()->boolean('inline')) {
            return response($disk->get($path) ?? '', 200, $headers);
        }

        return $disk->download($path, pathinfo($attempt->proof_original_name ?: basename($path), PATHINFO_FILENAME) . '.' . $extension, $headers);
    }

    private function viewerMayOpen(FinancePaymentAttempt $attempt, string $viewer): bool
    {
        return match ($viewer) {
            self::VIEWER_SSB => $this->ssbUserMayOpen($attempt),
            self::VIEWER_PLATFORM => $this->platformUserMayOpen(),
            default => false,
        };
    }

    private function ssbUserMayOpen(FinancePaymentAttempt $attempt): bool
    {
        $user = auth('web')->user();

        return $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null
            && (string) $attempt->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('finance_payment.view') || $user->hasPermission('finance_payment.record'));
    }

    private function platformUserMayOpen(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->is_active;
    }
}
