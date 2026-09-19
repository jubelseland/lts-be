<?php

namespace App\Http\Resources;

use App\Models\Announcement;
use App\Models\AnnouncementTarget;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Announcement */
class AnnouncementResource extends JsonResource
{
    use FormatsResourceDate;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'content' => RichEditorStorage::contentForApi($this->content),
            'target' => $this->targets
                ->map(fn (AnnouncementTarget $target): array => [
                    'target_type' => (string) $target->target_type,
                    'target_id' => $target->target_id === null
                        ? null
                        : (string) $target->target_id,
                ])
                ->values()
                ->all(),
            'attachment_path' => ImageStorage::temporaryUrl($this->attachment_path),
            'published_at' => $this->formatDateTime($this->published_at, $request),
            'expires_at' => $this->formatDateTime($this->expires_at, $request),
        ];
    }
}
