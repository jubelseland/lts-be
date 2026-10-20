<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

/** @implements FromCollection<int, array<int, mixed>> */
final class MarketplaceProductVariantSheet extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles, WithTitle
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<MarketplaceProduct> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with([
                'category:id,name',
                'sizes:id,marketplace_product_id,size,price,stock_quantity,is_active',
                'variants:id,marketplace_product_id,name,sku,is_active',
                'variants.sizes:id,marketplace_product_variant_id,size,price,stock_quantity,is_active',
            ])
            ->orderBy('marketplace_products.created_at')
            ->get()
            ->flatMap(fn (MarketplaceProduct $product): array => $this->rowsForProduct($product))
            ->values();
    }

    public function headings(): array
    {
        return [
            'Nama produk',
            'SKU produk',
            'Kategori',
            'Status produk',
            'Jenis konfigurasi',
            'Nama varian',
            'SKU varian',
            'Ukuran',
            'Harga dasar produk',
            'Harga khusus ukuran',
            'Harga efektif',
            'Stok',
            'Status varian',
            'Status ukuran',
        ];
    }

    public function title(): string
    {
        return 'Produk';
    }

    /** @return array<int, array<int, mixed>> */
    private function rowsForProduct(MarketplaceProduct $product): array
    {
        $rows = [];

        if ($product->sizes->isEmpty() && $product->variants->where('is_active', true)->isEmpty()) {
            $rows[] = $this->productRow($product);
        } elseif ($product->sizes->isNotEmpty()) {
            foreach ($product->sizes as $size) {
                $rows[] = $this->baseSizeRow($product, $size);
            }
        }

        foreach ($product->variants as $variant) {
            if ($variant->sizes->isEmpty()) {
                $rows[] = $this->variantWithoutSizeRow($product, $variant);

                continue;
            }

            foreach ($variant->sizes as $size) {
                $rows[] = $this->variantSizeRow($product, $variant, $size);
            }
        }

        return $rows;
    }

    /** @return array<int, mixed> */
    private function productRow(MarketplaceProduct $product): array
    {
        return [
            $product->name_id,
            $product->sku,
            $product->category?->name_id,
            $this->statusLabel($product->is_active),
            'Produk utama',
            null,
            null,
            'All Size',
            $product->price,
            null,
            $product->price,
            $product->stock_quantity,
            null,
            null,
        ];
    }

    /** @return array<int, mixed> */
    private function baseSizeRow(MarketplaceProduct $product, MarketplaceProductSize $size): array
    {
        return [
            $product->name_id,
            $product->sku,
            $product->category?->name_id,
            $this->statusLabel($product->is_active),
            'Produk utama',
            null,
            null,
            $this->sizeLabel($size->size),
            $product->price,
            $size->getRawOriginal('price'),
            $size->getRawOriginal('price') ?? $product->price,
            $size->stock_quantity,
            null,
            $this->statusLabel($size->is_active),
        ];
    }

    /** @return array<int, mixed> */
    private function variantWithoutSizeRow(MarketplaceProduct $product, MarketplaceProductVariant $variant): array
    {
        return [
            $product->name_id,
            $product->sku,
            $product->category?->name_id,
            $this->statusLabel($product->is_active),
            'Varian',
            $variant->name,
            $variant->sku,
            'All Size',
            $product->price,
            null,
            $product->price,
            0,
            $this->statusLabel($variant->is_active),
            null,
        ];
    }

    /** @return array<int, mixed> */
    private function variantSizeRow(
        MarketplaceProduct $product,
        MarketplaceProductVariant $variant,
        MarketplaceProductVariantSize $size,
    ): array {
        return [
            $product->name_id,
            $product->sku,
            $product->category?->name_id,
            $this->statusLabel($product->is_active),
            'Varian',
            $variant->name,
            $variant->sku,
            $this->sizeLabel($size->size),
            $product->price,
            $size->getRawOriginal('price'),
            $size->getRawOriginal('price') ?? $product->price,
            $size->stock_quantity,
            $this->statusLabel($variant->is_active),
            $this->statusLabel($size->is_active),
        ];
    }

    private function sizeLabel(string $size): string
    {
        return $size === 'ALL_SIZE' ? 'All Size' : $size;
    }

    private function statusLabel(bool $isActive): string
    {
        return $isActive ? 'Aktif' : 'Nonaktif';
    }
}
