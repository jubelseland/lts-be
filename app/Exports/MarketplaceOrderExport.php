<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Models\MarketplaceOrder;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class MarketplaceOrderExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<MarketplaceOrder> $query */
    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with(['buyer.student', 'orderItems'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (MarketplaceOrder $order): array => [
                $order->order_number,
                $this->formatDate($order->created_at),
                $order->buyer?->student?->student_code,
                $order->buyer?->student?->name ?? $order->buyer?->email,
                $order->orderItems->sum('quantity'),
                $order->orderItems->sum(fn (mixed $item): float => (float) $item->unit_price_snapshot * $item->quantity),
                MarketplaceOrderResource::statusLabels()[$order->status] ?? $order->status,
                MarketplaceOrderResource::paymentMethodLabels()[$order->payment_method] ?? '-',
                $this->formatDate($order->completed_at),
                $this->formatDate($order->cancelled_at),
                $order->sale_note,
            ]);
    }

    public function headings(): array
    {
        return ['Nomor pesanan', 'Tanggal pesanan', 'Kode siswa', 'Siswa', 'Jumlah item', 'Total', 'Status pesanan', 'Metode pembayaran', 'Tanggal selesai', 'Tanggal dibatalkan', 'Catatan penjualan'];
    }

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date === null
            ? null
            : CarbonImmutable::instance($date)->setTimezone(TenantTimezone::forUser($this->actor))->format('Y-m-d H:i:s');
    }
}
