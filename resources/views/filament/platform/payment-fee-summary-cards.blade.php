@php
    $total = $distribution['total'];
    $cards = [
        ['label' => 'Ditanggung Siswa', 'count' => $distribution['payer'], 'color' => '#16a34a'],
        ['label' => 'Ditanggung SSB', 'count' => $distribution['receiver'], 'color' => '#d97706'],
        ['label' => 'Dibagi (campuran)', 'count' => $distribution['shared'], 'color' => '#2563eb'],
    ];
    $cardStyle = 'border:1px solid rgba(128,128,128,.3);border-radius:.75rem;padding:1rem 1.25rem;';
@endphp

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:1rem;">
    @foreach ($cards as $card)
        <div style="{{ $cardStyle }}border-left:4px solid {{ $card['color'] }};">
            <div style="font-size:.8rem;opacity:.75;">{{ $card['label'] }}</div>
            <div style="font-size:1.75rem;font-weight:700;line-height:1.2;">{{ $card['count'] }}</div>
            <div style="font-size:.75rem;opacity:.75;">dari {{ $total }} SSB aktif</div>
        </div>
    @endforeach
</div>
