<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>Kwitansi {{ $tenant?->name ?? 'Akademi' }} — {{ $receiptNumber }}</title>
    <style>
        @page {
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
            font-size: 8.5pt;
            line-height: 1.3;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td,
        th {
            padding: 0;
            vertical-align: top;
            text-align: left;
        }

        .paper {
            position: relative;
            width: 186mm;
            padding: 8mm 12mm 0;
        }

        .watermark {
            position: absolute;
            top: 66mm;
            left: 20mm;
            width: 170mm;
            color: rgba(15, 23, 42, 0.045);
            font-size: 26pt;
            font-weight: bold;
            letter-spacing: 5px;
            text-align: center;
            text-transform: uppercase;
            transform: rotate(-16deg);
            white-space: nowrap;
        }

        .paid-stamp {
            position: absolute;
            top: 66mm;
            left: 112mm;
            padding: 0 5mm;
            color: rgba(34, 197, 94, 0.18);
            font-size: 36pt;
            font-weight: bold;
            letter-spacing: 3px;
            border: 1.5mm solid rgba(34, 197, 94, 0.18);
            border-radius: 3mm;
            transform: rotate(-12deg);
            white-space: nowrap;
        }

        .header {
            border-bottom: 0.6mm solid #0f172a;
        }

        .header td {
            padding-bottom: 3mm;
        }

        .header .logo-cell {
            width: 18mm;
        }

        .logo {
            width: 15mm;
            height: 15mm;
            overflow: hidden;
            color: #94a3b8;
            font-size: 7pt;
            text-align: center;
            border: 0.3mm dashed #cbd5e1;
        }

        .logo-empty {
            display: block;
            padding-top: 5.5mm;
        }

        .logo img {
            display: block;
            width: 15mm;
            height: 15mm;
        }

        .tenant-name {
            padding-top: 1.5mm;
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .tenant-contact {
            margin-top: 0.8mm;
            color: #64748b;
            font-size: 7.5pt;
        }

        .header .heading-cell {
            width: 68mm;
            text-align: right;
        }

        .receipt-title {
            display: inline-block;
            font-size: 19pt;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
            border-bottom: 0.8mm solid #0f172a;
        }

        .receipt-number {
            margin-top: 1mm;
            color: #475569;
            font-size: 8pt;
            letter-spacing: 0.5px;
        }

        .meta {
            margin-top: 3mm;
            background: #f8fafc;
            border: 0.3mm solid #e2e8f0;
        }

        .meta td {
            width: 50%;
            padding: 1.2mm 4mm;
        }

        .meta-label {
            color: #64748b;
            font-size: 7pt;
        }

        .meta-value {
            font-weight: bold;
        }

        .detail-title {
            margin: 3mm 0 1mm;
            font-weight: bold;
        }

        .detail th,
        .detail td {
            padding: 1.6mm 2mm;
            border-bottom: 0.3mm solid #e2e8f0;
        }

        .detail th {
            color: #64748b;
            font-size: 7pt;
        }

        .detail .amount {
            width: 40mm;
            text-align: right;
            white-space: nowrap;
            font-weight: bold;
        }

        .fee-note {
            color: #64748b;
            font-size: 7pt;
        }

        .detail .total-row td {
            font-size: 10pt;
            font-weight: bold;
            border-top: 0.6mm solid #0f172a;
            border-bottom: 0;
        }

        .receipt-note {
            color: #64748b;
            font-size: 7pt;
        }

        .footer {
            margin-top: 4mm;
        }

        .note-cell {
            padding-right: 8mm;
            color: #94a3b8;
            font-size: 7pt;
            font-style: italic;
            vertical-align: bottom;
        }

        .footer .signature-cell {
            width: 52mm;
            text-align: center;
        }

        .signature-date {
            margin-bottom: 8mm;
            color: #475569;
            font-size: 8pt;
        }

        .signature-title {
            padding-top: 1mm;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-top: 0.3mm solid #0f172a;
        }
    </style>
</head>
<body>
    <main class="paper">
        <div class="watermark">{{ $tenant?->name ?? 'Akademi' }}</div>
        <div class="paid-stamp">LUNAS</div>

        <table class="header">
            <tr>
                <td class="logo-cell">
                    <div class="logo">
                        @if (filled($logoDataUri ?: $logoUrl))
                            <img src="{{ $logoDataUri ?: $logoUrl }}" alt="LOGO">
                        @else
                            <span class="logo-empty">LOGO</span>
                        @endif
                    </div>
                </td>
                <td>
                    <div class="tenant-name">{{ $tenant?->name ?? 'Akademi' }}</div>
                    <div class="tenant-contact">
                        {{ $headerAddress ?: 'Alamat Akademi belum diatur' }}
                        @if (filled($tenant?->phone))
                            · Telp. {{ $tenant->phone }}
                        @endif
                    </div>
                </td>
                <td class="heading-cell">
                    <div class="receipt-title">Kwitansi</div>
                    <div class="receipt-number">NO: {{ $receiptNumber }}</div>
                </td>
            </tr>
        </table>

        @php
            $recipient = $student?->name ?? '-';
            $group = collect([$ageClass?->name, $squad?->name])->filter()->implode(' / ');

            $metaItems = array_values(array_filter([
                ['Diterima dari', filled($group) ? "{$recipient} ({$group})" : $recipient],
                ['Nomor kwitansi', $receiptNumber],
                ['Tanggal pembayaran', $paidAtDetail ?? '-'],
                ['Nomor tagihan', $invoiceNumber],
                ['Metode pembayaran', $paymentMethod],
                filled($student?->student_code) ? ['Kode siswa', $student->student_code] : null,
                filled($paymentReference) ? ['Referensi bayar', $paymentReference] : null,
            ]));
        @endphp

        <table class="meta">
            @foreach (array_chunk($metaItems, 2) as $row)
                <tr>
                    @foreach ($row as [$label, $value])
                        <td>
                            <div class="meta-label">{{ $label }}</div>
                            <div class="meta-value">{{ $value }}</div>
                        </td>
                    @endforeach
                    @if (count($row) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>

        <div class="detail-title">Rincian pembayaran</div>
        <table class="detail">
            <tr>
                <th>Deskripsi</th>
                <th class="amount">Jumlah</th>
            </tr>
            <tr>
                <td>
                    {{ $bill->title_id }}
                    @if ($billType?->name)
                        ({{ $billType->name }})
                    @endif
                </td>
                <td class="amount">{{ $billAmount }}</td>
            </tr>
            @if ($adminFee)
                <tr>
                    <td>
                        Biaya admin
                        <div class="fee-note">Dibayar siswa dan ditambahkan ke total</div>
                    </td>
                    <td class="amount">{{ $adminFee }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td>Total dibayar</td>
                <td class="amount">{{ $paidAmount }}</td>
            </tr>
        </table>

        @if ($feeBorneByAcademy)
            <div class="receipt-note">Biaya admin pembayaran ditanggung SSB, sehingga tidak menambah jumlah yang dibayar siswa.</div>
        @endif

        <table class="footer">
            <tr>
                <td class="note-cell">
                    Bukti pembayaran ini sah dan diterbitkan secara elektronik. Simpan sebagai bukti transaksi yang valid.
                </td>
                <td class="signature-cell">
                    <div class="signature-date">{{ $receiptPlace }}, {{ $paidAt ?? '-' }}</div>
                    <div class="signature-title">Bag. Keuangan</div>
                </td>
            </tr>
        </table>
    </main>
</body>
</html>
