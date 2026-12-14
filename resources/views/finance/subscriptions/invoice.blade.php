@php
    use App\Enums\SubscriptionInvoiceStatus;
    use App\Support\RupiahFormatter;
    use App\Support\TenantTimezone;

    $formatDate = fn ($date): string => $date->locale('id')->translatedFormat('j F Y');
    $localDate = fn ($moment): string => $formatDate($moment->copy()->setTimezone(TenantTimezone::DEFAULT));
    $tenant = $invoice->tenant;
    $tenantAddress = $tenant->address ?: $tenant->main_address;
    $stamp = match ($invoice->status) {
        SubscriptionInvoiceStatus::Paid => 'paid',
        SubscriptionInvoiceStatus::PendingVerification => 'pending',
        SubscriptionInvoiceStatus::Cancelled => 'cancelled',
        default => 'open',
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { background: #eef1f6; color: #172033; font: 14px/1.55 Inter, 'Segoe UI', system-ui, -apple-system, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { max-width: 210mm; margin: 24px auto 16px; padding: 0 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .toolbar a, .toolbar button { display: inline-flex; align-items: center; min-height: 42px; padding: 0 18px; border-radius: 10px; font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
        .toolbar a { background: #fff; border: 1px solid #d7ddea; color: #1e2a68; }
        .toolbar button { gap: 8px; background: #293b91; border: 1px solid #293b91; color: #fff; }
        .toolbar svg { width: 18px; height: 18px; flex-shrink: 0; }
        .sheet { position: relative; max-width: 210mm; min-height: 277mm; margin: 0 auto 32px; background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 20px 50px rgb(17 29 56 / 12%); display: flex; flex-direction: column; }
        .accent { height: 8px; background: linear-gradient(90deg, #111d38, #293b91 70%, #c91d2e); }
        .body { padding: 40px 48px; flex: 1; }
        .head { display: flex; justify-content: space-between; gap: 32px; padding-bottom: 28px; border-bottom: 1px solid #e5e9f2; }
        .issuer img { height: 56px; display: block; margin-bottom: 12px; }
        .issuer strong { display: block; font-size: 15px; }
        .muted { color: #64748b; }
        .small { font-size: 12.5px; }
        .doc { text-align: right; }
        .doc h1 { font-size: 34px; letter-spacing: .14em; color: #1e2a68; line-height: 1.1; }
        .doc .number { margin-top: 6px; font-weight: 700; font-variant-numeric: tabular-nums; }
        .stamp { display: inline-block; margin-top: 12px; padding: 5px 14px; border-radius: 999px; font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; border: 1.5px solid currentColor; }
        .stamp.paid { color: #047857; background: #ecfdf5; }
        .stamp.pending { color: #1d4ed8; background: #eff6ff; }
        .stamp.open { color: #b45309; background: #fffbeb; }
        .stamp.cancelled { color: #64748b; background: #f1f5f9; }
        .parties { display: flex; justify-content: space-between; gap: 32px; padding: 28px 0; }
        .label { font-size: 11px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: #64748b; margin-bottom: 8px; }
        .parties strong { font-size: 16px; }
        dl.dates { min-width: 280px; }
        dl.dates div { display: flex; justify-content: space-between; gap: 24px; padding: 4px 0; }
        dl.dates dd { font-weight: 600; text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        thead th { background: #1e2a68; color: #fff; text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; padding: 11px 16px; }
        thead th:first-child { border-radius: 8px 0 0 8px; }
        thead th:last-child { border-radius: 0 8px 8px 0; text-align: right; }
        tbody td { padding: 16px; border-bottom: 1px solid #e5e9f2; vertical-align: top; }
        tbody td:last-child { text-align: right; white-space: nowrap; font-weight: 600; font-variant-numeric: tabular-nums; }
        .totals { margin: 20px 0 0 auto; width: min(100%, 340px); }
        .totals div { display: flex; justify-content: space-between; gap: 24px; padding: 6px 16px; font-variant-numeric: tabular-nums; }
        .totals .grand { margin-top: 8px; padding: 14px 16px; border-radius: 10px; background: #e8eeff; color: #1e2a68; font-size: 18px; font-weight: 800; }
        .note { margin-top: 36px; padding: 16px 20px; border-radius: 10px; background: #f7f9fc; border-left: 4px solid #293b91; }
        .foot { padding: 20px 48px 28px; border-top: 1px solid #e5e9f2; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; font-size: 12px; color: #64748b; }
        .watermark { position: absolute; inset: 45% 0 auto; text-align: center; font-size: 84px; font-weight: 900; letter-spacing: .12em; color: rgb(100 116 139 / 12%); transform: rotate(-24deg); pointer-events: none; }
        @media screen and (max-width: 640px) {
            .body { padding: 24px 20px; }
            .foot { padding: 20px; }
            .head, .parties { flex-direction: column; }
            .doc { text-align: left; }
        }
        @page { size: A4; margin: 10mm; }
        @media print {
            body { background: #fff; font-size: 12.5px; }
            .toolbar { display: none; }
            .sheet { max-width: none; min-height: 0; margin: 0; border-radius: 0; box-shadow: none; }
            .body { padding: 28px 24px; }
            .foot { padding: 16px 24px; }
            tr, .totals, .note { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <nav class="toolbar">
        <a href="{{ route('filament.ssb.pages.paket') }}">&larr; Kembali ke Paket</a>
        <button type="button" onclick="window.print()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M7 14h10v7H7z" />
            </svg>
            Cetak invoice
        </button>
    </nav>

    <main class="sheet">
        <div class="accent"></div>
        @if ($invoice->status === SubscriptionInvoiceStatus::Cancelled)
            <div class="watermark" aria-hidden="true">DIBATALKAN</div>
        @endif

        <div class="body">
            <header class="head">
                <div class="issuer">
                    <img src="{{ asset('images/landing/logo-lts.png') }}" alt="Liga TopSkor">
                    <strong>Liga TopSkor Indonesia</strong>
                    <p class="muted small">Komplek Gelora Bung Karno, VIP Barat<br>Jl. Pintu Satu Senayan, Jakarta Pusat 10270<br>info@ligatopskor.id</p>
                </div>
                <div class="doc">
                    <h1>INVOICE</h1>
                    <p class="number">{{ $invoice->number }}</p>
                    <span class="stamp {{ $stamp }}">{{ $invoice->status->getLabel() }}</span>
                </div>
            </header>

            <section class="parties">
                <div>
                    <p class="label">Ditagihkan kepada</p>
                    <strong>{{ $tenant->name }}</strong>
                    <p class="muted small">
                        @if (filled($tenantAddress)){{ $tenantAddress }}<br>@endif
                        @if (filled($tenant->main_city)){{ $tenant->main_city }}<br>@endif
                        @if (filled($tenant->phone)){{ $tenant->phone }}<br>@endif
                        {{ $tenant->email }}
                    </p>
                </div>
                <dl class="dates">
                    <div><dt class="muted">Tanggal terbit</dt><dd>{{ $localDate($invoice->created_at) }}</dd></div>
                    <div><dt class="muted">Jatuh tempo</dt><dd>{{ $formatDate($invoice->due_on) }}</dd></div>
                    @if ($invoice->paid_at !== null)
                        <div><dt class="muted">Tanggal dibayar</dt><dd>{{ $localDate($invoice->paid_at) }}</dd></div>
                    @endif
                </dl>
            </section>

            <table>
                <thead>
                    <tr><th scope="col">Deskripsi</th><th scope="col">Jumlah</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong>Langganan paket {{ $invoice->plan_name }}, {{ $invoice->month_count }} bulan</strong>
                            <p class="muted small">{{ $invoice->type->getLabel() }}</p>
                            @if ($invoice->period_starts_on !== null)
                                <p class="muted small">Masa aktif {{ $formatDate($invoice->period_starts_on) }} sampai {{ $formatDate($invoice->period_ends_on) }}</p>
                            @endif
                            @if ($invoice->bonus_days > 0)
                                <p class="muted small">Termasuk bonus {{ $invoice->bonus_days }} hari</p>
                            @endif
                        </td>
                        <td>{{ RupiahFormatter::format($invoice->price_amount) }}</td>
                    </tr>
                    @if ($invoice->payer_fee_amount > 0)
                        <tr>
                            <td><strong>Biaya MDR QRIS</strong></td>
                            <td>{{ RupiahFormatter::format($invoice->payer_fee_amount) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>

            <div class="totals">
                <div><span class="muted">Harga paket</span><span>{{ RupiahFormatter::format($invoice->price_amount) }}</span></div>
                @if ($invoice->payer_fee_amount > 0)
                    <div><span class="muted">Biaya QRIS</span><span>{{ RupiahFormatter::format($invoice->payer_fee_amount) }}</span></div>
                @endif
                <div class="grand"><span>Total</span><span>{{ RupiahFormatter::format($invoice->total_amount) }}</span></div>
            </div>

            <div class="note">
                <p class="label">Keterangan</p>
                <p>{{ match ($invoice->status) {
                    SubscriptionInvoiceStatus::Paid => 'Pembayaran sudah diterima dan disetujui. Terima kasih.',
                    SubscriptionInvoiceStatus::PendingVerification => 'Bukti pembayaran sudah kami terima dan sedang diperiksa.',
                    SubscriptionInvoiceStatus::Cancelled => 'Invoice ini dibatalkan dan tidak perlu dibayar.',
                    default => 'Bayar tepat sesuai total lewat QRIS di menu Paket, lalu unggah bukti pembayarannya.',
                } }}</p>
            </div>
        </div>

        <footer class="foot">
            <span>Diterbitkan secara elektronik oleh sistem Liga TopSkor.</span>
            <span>{{ $invoice->number }}</span>
        </footer>
    </main>
</body>
</html>
