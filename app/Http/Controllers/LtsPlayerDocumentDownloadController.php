<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\PlayerDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LtsPlayerDocumentDownloadController
{
    public function __invoke(PlayerDocument $document): BinaryFileResponse
    {
        $user = auth('lts')->user();

        abort_unless(
            $user instanceof LtsUser
                && $user->is_active
                && $user->hasAnyPermission('players.verify', 'rosters.verify'),
            403,
        );

        abort_unless(Storage::disk('lts-private')->exists($document->file_path), 404);

        return response()->download(
            Storage::disk('lts-private')->path($document->file_path),
            $document->original_name,
            [
                'Content-Type' => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
