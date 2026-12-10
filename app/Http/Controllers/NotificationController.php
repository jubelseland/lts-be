<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationDestinationResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class NotificationController extends Controller
{
    public function open(Request $request, string $notification, NotificationDestinationResolver $destinations): RedirectResponse
    {
        $record = $this->notificationForUser($request, $notification);

        if ($record->unread()) {
            $record->forceFill(['read_at' => now()])->save();
        }

        $url = $destinations->forFilament($record);

        return redirect()->to($url ?? route('filament.ssb.pages.dashboard'));
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $record = $this->notificationForUser($request, $notification);

        if ($record->unread()) {
            $record->forceFill(['read_at' => now()])->save();
        }

        return response()->json([
            'data' => [
                'id' => (string) $record->getKey(),
                'read_at' => $record->read_at?->toISOString(),
            ],
        ]);
    }

    public function destroy(Request $request, string $notification): JsonResponse
    {
        $record = $this->notificationForUser($request, $notification);
        $id = (string) $record->getKey();

        $record->delete();

        return response()->json(['data' => ['id' => $id]]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $updatedCount = Notification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['updated_count' => $updatedCount]]);
    }

    private function notificationForUser(Request $request, string $notification): Notification
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Str::isUuid($notification), 404);

        return Notification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->getKey())
            ->whereKey($notification)
            ->firstOrFail();
    }
}
