@php
    use App\Support\RupiahFormatter;
    use App\Support\TenantTimezone;

    $formatDate = fn ($date): string => $date->locale('id')->translatedFormat('j F Y');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; color: #172033; font-size: 12px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        td { padding: 8px 0; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.value { text-align: right; }
        tr.total td { font-size: 15px; font-weight: bold; border-bottom: 2px solid #172033; }
        .muted { color: #64748b; }
    </style>
</head>
<body>
    <h1>Invoice Langganan</h1>
    <div class="muted">{{ $invoice->number }} · {{ $invoice->status->getLabel() }}</div>

    <table>
        <tr><td>SSB</td><td class="value">{{ $invoice->tenant->name }}</td></tr>
        <tr><td>Paket</td><td class="value">{{ $invoice->plan_name }}</td></tr>
        <tr><td>Jenis</td><td class="value">{{ $invoice->type->getLabel() }}</td></tr>
        <tr><td>Durasi</td><td class="value">{{ $invoice->month_count }} bulan</td></tr>
        <tr><td>Diterbitkan</td><td class="value">{{ $formatDate($invoice->created_at->copy()->setTimezone(TenantTimezone::DEFAULT)) }}</td></tr>
        <tr><td>Jatuh tempo</td><td class="value">{{ $formatDate($invoice->due_on) }}</td></tr>
        @if ($invoice->period_starts_on !== null)
            <tr><td>Masa aktif</td><td class="value">{{ $formatDate($invoice->period_starts_on) }} – {{ $formatDate($invoice->period_ends_on) }}</td></tr>
        @endif
        @if ($invoice->bonus_days > 0)
            <tr><td>Termasuk bonus hari</td><td class="value">{{ $invoice->bonus_days }} hari</td></tr>
        @endif
        <tr><td>Harga paket</td><td class="value">{{ RupiahFormatter::format($invoice->price_amount) }}</td></tr>
        @if ($invoice->payer_fee_amount > 0)
            <tr><td>Biaya MDR QRIS</td><td class="value">{{ RupiahFormatter::format($invoice->payer_fee_amount) }}</td></tr>
        @endif
        <tr class="total"><td>Total</td><td class="value">{{ RupiahFormatter::format($invoice->total_amount) }}</td></tr>
        @if ($invoice->paid_at !== null)
            <tr><td>Dibayar</td><td class="value">{{ $formatDate($invoice->paid_at->setTimezone(TenantTimezone::DEFAULT)) }}</td></tr>
        @endif
    </table>
</body>
</html>
