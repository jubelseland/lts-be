<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Support\TenantLogoStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class DeleteTenantLogo implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $tenantId,
        public readonly string $path,
    ) {}

    public function handle(): void
    {
        $currentPath = Tenant::query()->whereKey($this->tenantId)->value('logo_path');

        if ($currentPath !== $this->path) {
            TenantLogoStorage::delete($this->path);
        }
    }
}
