<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserPushToken;
use App\Services\PushRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FilamentPushTokenController extends Controller
{
    public function store(Request $request, PushRegistrationService $registrations): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'fid' => ['required', 'string', 'max:500'],
            'platform' => ['required', 'string', 'max:20'],
        ]);
        $requiresFirebaseRefresh = $registrations->requiresFirebaseRefresh(
            $user,
            $data['fid'],
            UserPushToken::CLIENT_FILAMENT,
        );

        return response()->json([
            'success' => true,
            'requires_firebase_refresh' => $requiresFirebaseRefresh,
            'data' => $registrations->registerFirebaseInstallation(
                $user,
                $data['fid'],
                $data['platform'],
                UserPushToken::CLIENT_FILAMENT,
            )->toArray(),
        ]);
    }

    public function destroy(Request $request, string $registration, PushRegistrationService $registrations): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $registrations->deactivateByIdentifier($user, $registration, UserPushToken::CLIENT_FILAMENT);

        return response()->json([
            'success' => true,
            'message' => 'Push token dinonaktifkan',
        ]);
    }
}
