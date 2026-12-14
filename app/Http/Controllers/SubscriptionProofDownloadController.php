<?php

namespace App\Http\Controllers;

use App\Models\PlatformUser;
use App\Models\SubscriptionPaymentProof;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionProofDownloadController extends Controller
{
    public const string VIEWER_SSB = 'ssb';

    public const string VIEWER_PLATFORM = 'platform';

    public function __invoke(SubscriptionPaymentProof $proof, string $viewer = self::VIEWER_SSB): Response
    {
        abort_unless($this->viewerMayOpen($proof, $viewer), 403);

        $expectedDirectory = 'subscription-payment-proofs/' . $proof->tenant_id . '/' . $proof->invoice_id . '/';
        $path = $proof->proof_path;

        abort_unless(Str::startsWith($path, $expectedDirectory) && ! Str::contains($path, ['..', '\\']), 404);

        $disk = Storage::disk('s3');

        abort_unless($disk->exists($path), 404);

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $headers = [
            'Content-Type' => $extension === 'webp' ? 'image/webp' : $proof->proof_mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (request()->boolean('inline')) {
            return response($disk->get($path) ?? '', 200, $headers);
        }

        return $disk->download($path, pathinfo($proof->proof_original_name, PATHINFO_FILENAME) . '.' . $extension, $headers);
    }

    private function viewerMayOpen(SubscriptionPaymentProof $proof, string $viewer): bool
    {
        if ($viewer === self::VIEWER_PLATFORM) {
            $user = auth('platform')->user();

            return $user instanceof PlatformUser && $user->is_active;
        }

        $user = auth('web')->user();

        return $viewer === self::VIEWER_SSB
            && $user instanceof User
            && $user->is_active
            && $user->tenant_id === $proof->tenant_id
            && $user->hasRole('admin');
    }
}
