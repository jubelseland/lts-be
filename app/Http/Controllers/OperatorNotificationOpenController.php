<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Opened from a device push: marks the operator's own notification read, then lands on the page it is about.
 *
 * The route name decides which guard signs the request, the same way the push token routes do.
 */
final class OperatorNotificationOpenController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $guard = str_starts_with((string) $request->route()?->getName(), 'platform.') ? 'platform' : 'lts';
        $operator = $request->user($guard);
        abort_unless(($operator instanceof LtsUser || $operator instanceof PlatformUser) && Str::isUuid($notification), 404);

        $record = $operator->notifications()->whereKey($notification)->firstOrFail();

        if ($record->unread()) {
            $record->markAsRead();
        }

        $url = $record->data['actions'][0]['url'] ?? null;

        return redirect()->to($this->isLocalPath($url) ? $url : '/' . $guard);
    }

    private function isLocalPath(mixed $url): bool
    {
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\');
    }
}
