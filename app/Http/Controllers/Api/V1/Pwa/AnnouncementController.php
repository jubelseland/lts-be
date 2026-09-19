<?php

namespace App\Http\Controllers\Api\V1\Pwa;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\AnnouncementIndexRequest;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AnnouncementController extends ApiController
{
    public function index(AnnouncementIndexRequest $request): JsonResponse
    {
        $user = $this->pwaUser($request);
        $announcements = $this->accessibleAnnouncements($user)
            ->latest('published_at')
            ->paginate($request->integer('per_page', 15));

        return $this->success(
            data: AnnouncementResource::collection($announcements)->resolve(),
            message: 'Data pengumuman berhasil diambil',
            meta: [
                'current_page' => $announcements->currentPage(),
                'per_page' => $announcements->perPage(),
                'total' => $announcements->total(),
                'last_page' => $announcements->lastPage(),
            ],
            links: [
                'first' => $announcements->url(1),
                'last' => $announcements->url($announcements->lastPage()),
                'prev' => $announcements->previousPageUrl(),
                'next' => $announcements->nextPageUrl(),
            ],
        );
    }

    public function show(Request $request, string $announcement): JsonResponse
    {
        $user = $this->pwaUser($request);
        $record = $this->accessibleAnnouncements($user)->whereKey($announcement)->first();

        if ($record === null) {
            throw $this->notFound('Pengumuman tidak ditemukan');
        }

        return $this->success(
            data: AnnouncementResource::make($record)->resolve(),
            message: 'Detail pengumuman berhasil diambil',
        );
    }

    /** @return Builder<Announcement> */
    private function accessibleAnnouncements(User $user): Builder
    {
        return Announcement::query()
            ->with('targets')
            ->where('announcements.tenant_id', $user->tenant_id)
            ->where('announcements.status', 'published')
            ->whereNotNull('announcements.published_at')
            ->where(function (Builder $query): void {
                $query
                    ->whereNull('announcements.expires_at')
                    ->orWhere('announcements.expires_at', '>=', now());
            })
            ->whereExists(function (QueryBuilder $query) use ($user): void {
                $query
                    ->selectRaw('1')
                    ->from('notifications')
                    ->whereColumn('notifications.source_id', 'announcements.id')
                    ->where('notifications.tenant_id', $user->tenant_id)
                    ->where('notifications.user_id', $user->id)
                    ->where('notifications.type', 'announcement')
                    ->where('notifications.source_type', Announcement::class);
            });
    }
}
