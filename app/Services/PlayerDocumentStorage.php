<?php

namespace App\Services;

use App\Enums\PlayerDocumentType;
use App\Models\LtsUser;
use App\Models\Player;
use App\Models\PlayerDocument;
use App\Support\ImageOptimizer;
use App\Support\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PlayerDocumentStorage
{
    private const int MAX_FILE_SIZE = 10 * 1024 * 1024;

    /** @var array<string, string> */
    private const array ALLOWED_MIME_TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function store(
        Player $player,
        LtsUser $actor,
        PlayerDocumentType $type,
        UploadedFile $file,
        ?string $label = null,
        ?string $issuedAt = null,
        ?string $expiresAt = null,
        ?string $notes = null,
    ): PlayerDocument {
        if (! $actor->is_active || ! $actor->hasPermission('players.verify')) {
            abort(403);
        }

        $mimeType = $file->getMimeType() ?: '';
        $fileSize = $file->getSize();

        if (! isset(self::ALLOWED_MIME_TYPES[$mimeType])) {
            throw ValidationException::withMessages(['file' => 'Gunakan file PDF, JPEG, PNG, atau WebP.']);
        }

        if ($fileSize === false || $fileSize < 1 || $fileSize > self::MAX_FILE_SIZE) {
            throw ValidationException::withMessages(['file' => 'Ukuran file maksimal 10 MB.']);
        }

        $originalName = $this->safeOriginalName($file->getClientOriginalName());
        $extension = self::ALLOWED_MIME_TYPES[$mimeType];
        $webpContents = null;

        if (ImageStorage::isImage($file)) {
            $webpContents = ImageOptimizer::optimizeToWebp((string) $file->getRealPath());
            $mimeType = 'image/webp';
            $extension = 'webp';
            $fileSize = strlen($webpContents);
            $originalName = pathinfo($originalName, PATHINFO_FILENAME) . '.webp';
        }

        $path = 'players/' . $player->getKey() . '/' . Str::uuid() . '.' . $extension;
        $disk = Storage::disk('lts-private');
        $stored = $webpContents === null
            ? $disk->putFileAs(dirname($path), $file, basename($path))
            : $disk->put($path, $webpContents);

        if (! $stored) {
            throw ValidationException::withMessages(['file' => 'Dokumen tidak dapat disimpan. Silakan coba kembali.']);
        }

        try {
            return $player->documents()->create([
                'type' => $type,
                'label' => filled($label) ? trim($label) : null,
                'original_name' => $originalName,
                'file_path' => $path,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
                'notes' => $notes,
                'created_by_lts_user_id' => $actor->getKey(),
            ]);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return Str::limit(trim($name) ?: 'dokumen-pemain', 250, '');
    }
}
