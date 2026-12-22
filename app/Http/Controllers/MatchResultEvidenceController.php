<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\MatchResult;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class MatchResultEvidenceController extends Controller
{
    public function __invoke(MatchResult $result): Response
    {
        $user = auth('lts')->user();

        abort_unless($user instanceof LtsUser && $user->hasAnyPermission('matches.view', 'matches.manage'), 403);

        $path = $result->evidence_path;

        abort_unless(is_string($path)
            && Str::startsWith($path, 'competition-match-evidence/')
            && ! Str::contains($path, ['..', '\\'])
            && Storage::disk('lts-private')->exists($path), 404);

        return response()->file(Storage::disk('lts-private')->path($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
