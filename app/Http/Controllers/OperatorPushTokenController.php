<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\OperatorPushToken;
use App\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stores the browser registration of an LTS or Platform operator. The route decides which guard signs the request.
 */
final class OperatorPushTokenController extends Controller
{
    /** The session remembers which browser registered, so any logout can release exactly that one. */
    public const string SESSION_KEY = 'operator_push_fid';

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fid' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_:-]+$/'],
        ]);
        $operator = $this->operator($request);
        $token = $operator->pushTokens()->firstOrNew(['firebase_installation_id' => $data['fid']]);
        $requiresFirebaseRefresh = $token->exists && ! $token->is_active && $token->last_error_code === 'NotFound';

        // A browser passed from one operator to another must stop receiving the previous one's pushes.
        OperatorPushToken::query()
            ->where('owner_type', $operator->getMorphClass())
            ->where('owner_id', '!=', $operator->getKey())
            ->where('firebase_installation_id', $data['fid'])
            ->delete();

        $token->fill(['is_active' => true, 'last_used_at' => now(), 'last_error_code' => null])->save();
        $request->session()->put(self::SESSION_KEY, $data['fid']);

        return response()->json(['success' => true, 'requires_firebase_refresh' => $requiresFirebaseRefresh]);
    }

    public function destroy(Request $request, string $registration): JsonResponse
    {
        $this->operator($request)->pushTokens()
            ->where('firebase_installation_id', $registration)
            ->update(['is_active' => false]);

        return response()->json(['success' => true]);
    }

    private function operator(Request $request): LtsUser | PlatformUser
    {
        $user = $request->user();
        abort_unless(($user instanceof LtsUser || $user instanceof PlatformUser) && $user->is_active, 403);

        return $user;
    }
}
