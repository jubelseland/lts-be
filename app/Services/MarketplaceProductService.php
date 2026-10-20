<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MarketplaceProductService
{
    public function updateStock(User $user, MarketplaceProduct $product, int $stockQuantity): MarketplaceProduct
    {
        if ($user->tenant_id === null || (string) $product->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Produk tidak ditemukan', 404);
        }

        if (! $user->hasRole('admin') && ! $user->hasPermission('marketplace.product.stock_update')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah stok produk', 403);
        }

        if ($stockQuantity < 0) {
            throw new ApiException('INVALID_STOCK', 'Stok produk tidak boleh negatif', 422);
        }

        $product->update(['stock_quantity' => $stockQuantity]);

        return $product->refresh();
    }

    public function addStock(User $user, MarketplaceProduct $product, int $quantity): MarketplaceProduct
    {
        if ($quantity < 1) {
            throw new ApiException('INVALID_STOCK', 'Jumlah stok tambahan harus lebih besar dari nol', 422);
        }

        return DB::transaction(function () use ($user, $product, $quantity): MarketplaceProduct {
            $product = MarketplaceProduct::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanUpdateStock($user, $product);
            $product->increment('stock_quantity', $quantity);

            return $product->refresh();
        });
    }

    public function addProductSizeStock(User $user, MarketplaceProductSize $productSize, int $quantity): MarketplaceProductSize
    {
        if ($quantity < 1) {
            throw new ApiException('INVALID_STOCK', 'Jumlah stok tambahan harus lebih besar dari nol', 422);
        }

        return DB::transaction(function () use ($user, $productSize, $quantity): MarketplaceProductSize {
            $productSize = MarketplaceProductSize::query()
                ->whereKey($productSize->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanUpdateStock($user, $productSize);
            $productSize->increment('stock_quantity', $quantity);

            return $productSize->refresh();
        });
    }

    public function updateVariantSizeStock(User $user, MarketplaceProductVariantSize $variantSize, int $stockQuantity): MarketplaceProductVariantSize
    {
        if ($user->tenant_id === null || (string) $variantSize->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Ukuran varian produk tidak ditemukan', 404);
        }

        if (! $user->hasRole('admin') && ! $user->hasPermission('marketplace.product.stock_update')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah stok produk', 403);
        }

        if ($stockQuantity < 0) {
            throw new ApiException('INVALID_STOCK', 'Stok ukuran produk tidak boleh negatif', 422);
        }

        $variantSize->update(['stock_quantity' => $stockQuantity]);

        return $variantSize->refresh();
    }

    public function addVariantSizeStock(User $user, MarketplaceProductVariantSize $variantSize, int $quantity): MarketplaceProductVariantSize
    {
        if ($quantity < 1) {
            throw new ApiException('INVALID_STOCK', 'Jumlah stok tambahan harus lebih besar dari nol', 422);
        }

        return DB::transaction(function () use ($user, $variantSize, $quantity): MarketplaceProductVariantSize {
            $variantSize = MarketplaceProductVariantSize::query()->whereKey($variantSize->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanUpdateStock($user, $variantSize);
            $variantSize->increment('stock_quantity', $quantity);

            return $variantSize->refresh();
        });
    }

    private function assertCanUpdateStock(User $user, MarketplaceProduct | MarketplaceProductSize | MarketplaceProductVariantSize $stockable): void
    {
        if ($user->tenant_id === null || (string) $stockable->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Produk tidak ditemukan', 404);
        }

        if (! $user->hasRole('admin') && ! $user->hasPermission('marketplace.product.stock_update')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah stok produk', 403);
        }
    }
}
