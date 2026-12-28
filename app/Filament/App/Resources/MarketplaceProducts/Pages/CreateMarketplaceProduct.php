<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages;

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\Concerns\ReportsProductSaveRestrictions;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;
use LogicException;

class CreateMarketplaceProduct extends CreateRecord
{
    use ReportsProductSaveRestrictions;

    protected static string $resource = MarketplaceProductResource::class;

    protected static ?string $title = 'Tambah Produk';

    public function create(bool $another = false): void
    {
        try {
            parent::create($another);
        } catch (LogicException | ValidationException $exception) {
            if (! $this->reportProductSaveRestriction($exception)) {
                throw $exception;
            }

            $this->record = null;
            $this->form->model(MarketplaceProduct::class);
        }
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        abort_unless($user instanceof User && is_string($user->tenant_id) && $user->tenant_id !== '', 403);

        return [
            ...$data,
            'image_path' => MarketplaceProductResource::primaryImagePath($data['image_paths'] ?? null),
            'tenant_id' => $user->tenant_id,
        ];
    }
}
