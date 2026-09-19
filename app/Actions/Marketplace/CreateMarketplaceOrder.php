<?php

namespace App\Actions\Marketplace;

use App\Exceptions\ApiException;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use App\Services\MarketplaceCartService;
use App\Services\MarketplaceOrderService;
use App\Services\NotificationService;
use App\Support\TenantTimezone;
use Illuminate\Support\Facades\DB;

final class CreateMarketplaceOrder
{
    public function __construct(
        private readonly MarketplaceOrderService $orderService,
        private readonly MarketplaceCartService $cartService,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array{items: array<int, array{product_id: string, variant_id?: string|null, variant_size_id?: string|null, quantity: int}>}  $data
     */
    public function __invoke(User $buyer, array $data): MarketplaceOrder
    {
        return DB::transaction(function () use ($buyer, $data): MarketplaceOrder {
            $normalizedLines = $this->normalizeLines($data['items']);
            $items = [];

            foreach ($normalizedLines as $line) {
                $product = MarketplaceProduct::query()
                    ->where('tenant_id', $buyer->tenant_id)
                    ->where('is_active', true)
                    ->whereKey($line['product_id'])
                    ->lockForUpdate()
                    ->first();

                if ($product === null) {
                    throw new ApiException('RESOURCE_NOT_FOUND', 'Produk tidak ditemukan', 404);
                }

                $variant = null;
                $variantSize = null;

                if (filled($line['variant_id'] ?? null)) {
                    $variant = MarketplaceProductVariant::query()
                        ->where('tenant_id', $buyer->tenant_id)
                        ->where('marketplace_product_id', $product->id)
                        ->where('is_active', true)
                        ->whereKey($line['variant_id'])
                        ->lockForUpdate()
                        ->first();

                    if ($variant === null) {
                        throw new ApiException('RESOURCE_NOT_FOUND', 'Varian produk tidak ditemukan', 404);
                    }

                    $variantSize = MarketplaceProductVariantSize::query()
                        ->where('tenant_id', $buyer->tenant_id)
                        ->where('marketplace_product_variant_id', $variant->id)
                        ->where('is_active', true)
                        ->whereKey($line['variant_size_id'] ?? null)
                        ->lockForUpdate()
                        ->first();

                    if ($variantSize === null) {
                        throw new ApiException('RESOURCE_NOT_FOUND', 'Ukuran varian tidak ditemukan', 404);
                    }

                    if ($variantSize->stock_quantity < $line['quantity']) {
                        throw new ApiException('ORDER_OUT_OF_STOCK', 'Stok ukuran varian tidak mencukupi', 422);
                    }

                    $variantSize->decrement('stock_quantity', $line['quantity']);
                } else {
                    if ($product->variants()->where('is_active', true)->exists()) {
                        throw new ApiException('VARIANT_REQUIRED', 'Varian produk wajib dipilih', 422);
                    }

                    if ($product->stock_quantity < $line['quantity']) {
                        throw new ApiException('ORDER_OUT_OF_STOCK', 'Stok produk tidak mencukupi', 422);
                    }

                    $product->decrement('stock_quantity', $line['quantity']);
                }

                $items[] = [$product, $variant, $variantSize, $line['quantity']];
            }

            $order = MarketplaceOrder::query()->create([
                'tenant_id' => $buyer->tenant_id,
                'order_number' => $this->orderService->nextNumber((string) $buyer->tenant_id, TenantTimezone::forUser($buyer)),
                'buyer_user_id' => $buyer->id,
                'status' => 'pending',
            ]);

            foreach ($items as [$product, $variant, $variantSize, $quantity]) {
                $order->orderItems()->create([
                    'tenant_id' => $buyer->tenant_id,
                    'marketplace_product_id' => $product->id,
                    'marketplace_product_variant_id' => $variant?->id,
                    'marketplace_product_variant_size_id' => $variantSize?->id,
                    'product_name_snapshot' => $product->translationPayload('name'),
                    'variant_name_snapshot' => $variant?->name,
                    'size_snapshot' => $variantSize?->size,
                    'unit_price_snapshot' => $variantSize?->getRawOriginal('price') ?? $product->getRawOriginal('price'),
                    'quantity' => $quantity,
                    'created_at' => now(),
                ]);
            }

            $this->cartService->removeCheckedOutItems($buyer, $normalizedLines);

            return $order->load(['orderItems.product', 'orderItems.variant', 'orderItems.variantSize']);
        });

        $buyer->loadMissing('student');
        $buyerName = $buyer->student?->name ?? $buyer->getFilamentName();
        $itemSummary = $order->orderItems
            ->map(fn ($item): string => ($item->product_name_snapshot['id'] ?? 'Produk') . ' x' . $item->quantity)
            ->implode(', ');

        $this->notifications->createForUsers(
            $this->notifications->admins((string) $buyer->tenant_id),
            'marketplace_order_created',
            ['id' => 'Pesanan baru · ' . $buyerName, 'en' => 'New order · ' . $buyerName],
            ['id' => 'Siswa ' . $buyerName . ' membuat pesanan ' . $order->order_number . '. Isi pesanan: ' . $itemSummary . '.', 'en' => 'Student ' . $buyerName . ' placed order ' . $order->order_number . '. Order items: ' . $itemSummary . '.'],
            [
                'order_id' => (string) $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'subject_name' => $buyerName,
                'subject_label' => 'Siswa/pemesan',
                'order_items' => $itemSummary,
                'context' => 'Isi pesanan: ' . $itemSummary . '.',
            ],
            $order,
        );

        return $order;
    }

    /**
     * @param  array<int, array{product_id: string, variant_id?: string|null, variant_size_id?: string|null, quantity: int}>  $lines
     * @return array<int, array{product_id: string, variant_id?: string|null, variant_size_id?: string|null, quantity: int}>
     */
    private function normalizeLines(array $lines): array
    {
        $normalized = [];
        $modes = [];

        foreach ($lines as $line) {
            $variantId = $line['variant_id'] ?? null;
            $variantSizeId = $line['variant_size_id'] ?? null;
            $key = $line['product_id'] . '|' . ($variantId ?? 'base') . '|' . ($variantSizeId ?? 'base');
            $mode = filled($variantId) ? 'variant' : 'base';
            $modes[$line['product_id']][$mode] = true;

            if (! isset($normalized[$key])) {
                $normalized[$key] = [
                    'product_id' => $line['product_id'],
                    'variant_id' => $variantId,
                    'variant_size_id' => $variantSizeId,
                    'quantity' => $line['quantity'],
                ];

                continue;
            }

            $normalized[$key]['quantity'] += $line['quantity'];
        }

        foreach ($modes as $productModes) {
            if (isset($productModes['base'], $productModes['variant'])) {
                throw new ApiException('MIXED_PRODUCT_VARIANTS', 'Produk dasar dan varian tidak dapat dibeli bersamaan', 422);
            }
        }

        return array_values($normalized);
    }
}
