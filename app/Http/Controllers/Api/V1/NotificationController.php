<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\NotificationIndexRequest;
use App\Http\Resources\NotificationResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private NotificationService $notifications,
    ) {}

    public function index(NotificationIndexRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $notifications = $this->notifications->paginate($user, $request->validated());

        return $this->success(
            data: NotificationResource::collection($notifications)->resolve(),
            message: 'Data notifikasi berhasil diambil',
            meta: [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
            ],
            links: [
                'first' => $notifications->url(1),
                'last' => $notifications->url($notifications->lastPage()),
                'prev' => $notifications->previousPageUrl(),
                'next' => $notifications->nextPageUrl(),
            ],
        );
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->notifications->markAsRead($user, $id);

        return $this->success(message: 'Notifikasi ditandai sudah dibaca');
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(
            data: ['unread_count' => $this->notifications->unreadCount($user)],
            message: 'Jumlah notifikasi belum dibaca berhasil diambil',
        );
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->notifications->markAllAsRead($user);

        return $this->success(
            data: ['updated_count' => $updated],
            message: 'Semua notifikasi ditandai sudah dibaca',
        );
    }

    public function delete(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->notifications->delete($user, $id);

        return $this->success(message: 'Notifikasi berhasil dihapus');
    }

    public function deleteAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deleted = $this->notifications->deleteAll($user);

        return $this->success(
            data: ['deleted_count' => $deleted],
            message: 'Semua notifikasi berhasil dihapus',
        );
    }
}
