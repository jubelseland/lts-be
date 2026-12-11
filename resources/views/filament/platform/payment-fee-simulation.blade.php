@php
    use App\Support\BasisPointFormatter;
    use App\Support\RupiahFormatter;

    $cardStyle = 'border:1px solid rgba(250,204,21,.55);background:rgba(250,204,21,.12);border-radius:.75rem;padding:1rem;font-size:.875rem;';
    $gridStyle = 'display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem 1rem;margin-top:.75rem;';
    $labelStyle = 'font-size:.75rem;opacity:.75;';
    $valueStyle = 'font-weight:600;';
@endphp

<div style="{{ $cardStyle }}">
    <div style="font-weight:600;">Simulasi / estimasi berdasarkan konfigurasi yang belum tersimpan</div>

    @if ($error !== null)
        <p style="color:#b91c1c;margin-top:.5rem;">{{ $error }}</p>
    @else
        <div style="{{ $gridStyle }}">
            <div><div style="{{ $labelStyle }}">Nominal pokok</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->principalAmount) }}</div></div>
            <div><div style="{{ $labelStyle }}">Total yang dibayar {{ $payerLabel }}</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->grossAmount) }}</div></div>
            @if ($showPlatformFee)
                <div><div style="{{ $labelStyle }}">Biaya platform</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->platformFeeAmount) }}</div></div>
            @endif
            <div><div style="{{ $labelStyle }}">MDR QRIS ({{ BasisPointFormatter::format($breakdown->mdrBasisPoints) }} dari total dibayar)</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->mdrAmount) }}</div></div>
            <div><div style="{{ $labelStyle }}">Biaya ditanggung {{ $payerLabel }} ({{ BasisPointFormatter::format($breakdown->payerShareBasisPoints) }})</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->payerFeeAmount) }}</div></div>
            <div><div style="{{ $labelStyle }}">Biaya ditanggung {{ $receiverLabel }} ({{ BasisPointFormatter::format(10000 - $breakdown->payerShareBasisPoints) }})</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->receiverBurdenAmount) }}</div></div>
            <div><div style="{{ $labelStyle }}">Diterima bersih {{ $receiverLabel }}</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->receiverNetAmount) }}</div></div>
            @if ($showPlatformFee)
                <div><div style="{{ $labelStyle }}">Pendapatan platform</div><div style="{{ $valueStyle }}">{{ RupiahFormatter::format($breakdown->platformFeeAmount) }}</div></div>
            @endif
        </div>
    @endif
</div>
