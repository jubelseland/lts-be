<?php

namespace App\Exports;

use App\Models\MarketplaceProduct;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class MarketplaceProductExport implements Export, WithMultipleSheets
{
    /** @param Builder<MarketplaceProduct> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return array<int, Export> */
    public function sheets(): array
    {
        return [
            new MarketplaceProductVariantSheet(clone $this->query),
        ];
    }
}
