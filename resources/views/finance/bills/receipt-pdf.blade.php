<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>Kwitansi {{ $tenant?->name ?? 'Akademi' }} — {{ $receiptNumber }}</title>
    <style>
        @page {
            size: 210mm 130mm;
            margin: 0;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            color: #0f172a;
            background: #ffffff;
            font-family: "DejaVu Sans", sans-serif;
        }

        .paper {
            position: relative;
            width: 185mm;
            height: 109mm;
            overflow: hidden;
            padding: 10mm 12mm;
            background: #ffffff;
        }

        .content {
            position: relative;
            z-index: 1;
            width: 185mm;
            height: 109mm;
        }

        .watermark {
            position: absolute;
            top: 50mm;
            left: 28mm;
            width: 110mm;
            color: rgba(15, 23, 42, 0.045);
            font-family: "DejaVu Sans", sans-serif;
            font-size: 28pt;
            font-weight: bold;
            letter-spacing: 5px;
            line-height: 1;
            text-align: left;
            text-transform: uppercase;
            transform: rotate(-18deg);
            white-space: nowrap;
        }

        table {
            border-collapse: collapse;
        }

        .header {
            width: 100%;
            border-bottom: 0.7mm solid #0f172a;
            table-layout: fixed;
        }

        .identity-column {
            padding: 0 6mm 3mm 0;
            vertical-align: top;
        }

        .heading-column {
            padding: 0 0 3mm;
            vertical-align: top;
        }

        .identity {
            width: 100%;
            table-layout: auto;
        }

        .logo-cell {
            width: 17mm;
            padding: 3mm 2mm 0 0;
            vertical-align: top;
            white-space: nowrap;
        }

        .logo {
            width: 17mm;
            height: 17mm;
            overflow: hidden;
            color: #64748b;
            font-size: 7pt;
            font-weight: bold;
            line-height: 17mm;
            text-align: center;
            text-transform: uppercase;
            border: 0.3mm solid #cbd5e1;
            border-radius: 2mm;
        }

        .logo img {
            display: block;
            width: 15.5mm;
            height: 17mm;
        }

        .tenant-cell {
            padding: 1.5mm 0 0;
            text-align: left;
            vertical-align: top;
        }

        .tenant-name {
            color: #0f172a;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 12.5pt;
            font-weight: bold;
            letter-spacing: 0.2px;
            line-height: 1.15;
            text-transform: uppercase;
        }

        .tenant-contact {
            margin-top: 1mm;
            color: #64748b;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 7.5pt;
            line-height: 1.3;
            text-align: left;
        }

        .receipt-heading {
            text-align: right;
        }

        .receipt-title {
            display: inline-block;
            color: #0f172a;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 19pt;
            font-weight: bold;
            letter-spacing: 2.4px;
            text-transform: uppercase;
        }

        .receipt-number {
            display: inline-block;
            margin-top: 1mm;
            padding-top: 1mm;
            color: #475569;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 8pt;
            letter-spacing: 0.35px;
            border-top: 0.8mm solid #0f172a;
        }

        .details {
            width: 100%;
            margin-top: 7mm;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9.5pt;
            table-layout: auto;
        }

        .details td {
            padding: 0 0 5.5mm;
            vertical-align: middle;
        }

        .detail-label {
            width: 1%;
            padding-right: 1.5mm;
            color: #64748b;
            font-size: 8.75pt;
            font-weight: normal;
            line-height: 1.3;
            text-align: left;
            white-space: nowrap;
        }

        .detail-separator {
            width: 1%;
            padding-right: 0;
            color: #0f172a;
            font-weight: bold;
            text-align: left;
            white-space: nowrap;
        }

        .detail-value {
            color: #0f172a;
            font-size: 9.5pt;
            font-weight: bold;
            line-height: 1.35;
            text-align: left;
            word-wrap: break-word;
        }

        .amount {
            display: inline-block;
            padding: 1.2mm 3mm;
            color: #1e3a8a;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 12pt;
            font-weight: bold;
            letter-spacing: 0.15px;
            background: #f1f5f9;
            border: 0.3mm solid #cbd5e1;
            border-radius: 2mm;
        }

        .paid-stamp {
            position: absolute;
            top: 43mm;
            right: auto;
            left: 108mm;
            padding: 1mm 5mm;
            color: rgba(34, 197, 94, 0.18);
            font-size: 38pt;
            font-weight: bold;
            letter-spacing: 3px;
            border: 1.5mm solid rgba(34, 197, 94, 0.18);
            border-radius: 3mm;
            transform: rotate(-12deg);
            white-space: nowrap;
        }

        .footer {
            position: absolute;
            right: 0;
            top: 83mm;
            left: 0;
            width: 100%;
            table-layout: fixed;
        }

        .note-cell {
            padding: 0 8mm 0 0;
            color: #94a3b8;
            font-family: "DejaVu Serif", serif;
            font-size: 7.5pt;
            font-style: italic;
            line-height: 1.35;
            vertical-align: bottom;
        }

        .signature-cell {
            padding: 0;
            color: #475569;
            font-family: "DejaVu Serif", serif;
            text-align: right;
            vertical-align: bottom;
        }

        .signature-date {
            width: 55mm;
            margin-bottom: 10mm;
            margin-left: auto;
            font-size: 8.5pt;
            text-align: center;
        }

        .signature-line {
            width: 55mm;
            margin-left: auto;
            border-top: 0.3mm solid #0f172a;
        }

        .signature-title {
            display: inline-block;
            width: 55mm;
            padding-top: 1mm;
            color: #0f172a;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10pt;
            font-weight: bold;
            letter-spacing: 1px;
            text-align: center;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    <main class="paper">
        <div class="watermark">{{ $tenant?->name ?? 'Akademi' }}</div>

        <div class="content">
            <table class="header">
                <colgroup>
                    <col style="width: 57%;">
                    <col style="width: 43%;">
                </colgroup>
                <tr>
                    <td class="identity-column">
                        <table class="identity">
                            <tr>
                                <td class="logo-cell">
                                    <div class="logo">
                                        @if (filled($logoDataUri ?: $logoUrl))
                                            <img src="{{ $logoDataUri ?: $logoUrl }}" alt="Logo {{ $tenant?->name ?? 'Akademi' }}">
                                        @else
                                            {{ \Illuminate\Support\Str::limit($tenant?->name ?? 'Akademi', 12, '') }}
                                        @endif
                                    </div>
                                </td>
                                <td class="tenant-cell">
                                    <div class="tenant-name">{{ $tenant?->name ?? 'Akademi' }}</div>
                                    <div class="tenant-contact">
                                        {{ $headerAddress ?: 'Alamat Akademi belum diatur' }}
                                        @if (filled($tenant?->phone))
                                            · Telp. {{ $tenant->phone }}
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td class="heading-column">
                        <div class="receipt-heading">
                            <div class="receipt-title">Kwitansi</div>
                            <div class="receipt-number">NO: {{ $receiptNumber }}</div>
                        </div>
                    </td>
                </tr>
            </table>

            <table class="details">
                <tr>
                    <td class="detail-label">Telah Terima Dari</td>
                    <td class="detail-separator">:&nbsp;</td>
                    <td class="detail-value">
                        {{ $student?->name ?? '-' }}
                        @if ($ageClass?->name || $squad?->name)
                            ({{ collect([$ageClass?->name, $squad?->name])->filter()->implode(' / ') }})
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="detail-label">Uang Sejumlah</td>
                    <td class="detail-separator">:&nbsp;</td>
                    <td><span class="amount">{{ $paidAmount }}</span></td>
                </tr>
                <tr>
                    <td class="detail-label">Untuk Pembayaran</td>
                    <td class="detail-separator">:&nbsp;</td>
                    <td class="detail-value">
                        {{ $bill->title_id }}
                        @if ($billType?->name)
                            ({{ $billType->name }})
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="detail-label">Metode Bayar</td>
                    <td class="detail-separator">:&nbsp;</td>
                    <td class="detail-value">{{ $paymentMethod }}</td>
                </tr>
                @if (filled($paymentReference))
                    <tr>
                        <td class="detail-label">Referensi Bayar</td>
                        <td class="detail-separator">:&nbsp;</td>
                        <td class="detail-value">{{ $paymentReference }}</td>
                    </tr>
                @endif
            </table>

            <div class="paid-stamp">LUNAS</div>

            <table class="footer">
                <colgroup>
                    <col style="width: 66%;">
                    <col style="width: 34%;">
                </colgroup>
                <tr>
                    <td class="note-cell">
                        <em>Bukti pembayaran ini sah dan diterbitkan secara elektronik. Simpan sebagai bukti transaksi yang valid.</em>
                    </td>
                    <td class="signature-cell">
                        <div class="signature-date">{{ $receiptPlace }}, {{ $paidAt ?? '-' }}</div>
                        <div class="signature-line"></div>
                        <div class="signature-title">Bendahara Akademi</div>
                    </td>
                </tr>
            </table>
        </div>
    </main>
</body>
</html>
