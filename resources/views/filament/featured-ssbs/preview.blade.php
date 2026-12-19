@php
    /** @var array{items: list<array<string, mixed>>, limit: int, hidden_count: int} $preview */
    $statePath = $statePath ?? null;
    $interactive = filled($statePath);
    $items = $preview['items'];
    $itemIds = array_map(fn (array $item): string => $item['tenant_id'], $items);
    $onLandingCount = count(array_filter($items, fn (array $item): bool => $item['on_landing']));
@endphp

<div style="border:1px solid #e2e8f0;border-radius:.9rem;background:#f8fafc;padding:1rem;">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;align-items:baseline;">
        <strong style="font-size:.95rem;color:#0f172a;">Pratinjau di halaman utama</strong>
        <span style="font-size:.8rem;color:#64748b;">{{ $onLandingCount }} dari maksimal {{ $preview['limit'] }} SSB</span>
    </div>

    @if ($interactive && $items !== [])
        <p style="margin:.4rem 0 0;font-size:.78rem;color:#64748b;">Seret kartu untuk mengubah urutan, klik × untuk menghapus. Semua perubahan tersimpan otomatis.</p>
    @endif

    @if ($items === [])
        <p style="margin:.75rem 0 0;font-size:.85rem;color:#64748b;">
            Belum ada SSB pilihan. Centang SSB di bawah untuk menampilkannya; selama kosong, halaman utama menampilkan SSB terbaru secara otomatis.
        </p>
    @else
        <div
            @if ($interactive)
                x-data
                x-sortable
                data-sortable-animation-duration="150"
                x-on:end.stop="$wire.$set(@js($statePath), $event.target.sortable.toArray())"
            @endif
            style="margin-top:.9rem;display:grid;grid-template-columns:repeat(auto-fill,minmax(11rem,1fr));gap:.7rem;"
        >
            @foreach ($items as $item)
                <div
                    wire:key="featured-card-{{ $item['tenant_id'] }}"
                    @if ($interactive) x-sortable-item="{{ $item['tenant_id'] }}" @endif
                    style="position:relative;display:flex;gap:.4rem;align-items:center;background:#fff;border-radius:.7rem;padding:.55rem .5rem .55rem .6rem;border:1.5px {{ $item['on_landing'] ? 'solid #e2e8f0' : 'dashed #cbd5e1' }};opacity:{{ $item['on_landing'] ? '1' : '.55' }};"
                >
                    @if ($item['position'] !== null)
                        <span style="position:absolute;top:-.45rem;left:-.35rem;min-width:1.3rem;height:1.3rem;padding:0 .3rem;border-radius:999px;background:{{ $item['on_landing'] ? '#0f2a6b' : '#64748b' }};color:#fff;font-size:.68rem;font-weight:700;display:flex;align-items:center;justify-content:center;">{{ $item['position'] }}</span>
                    @endif
                    <span
                        @if ($interactive) x-sortable-handle title="Seret untuk mengubah urutan" @endif
                        style="display:flex;flex:1;min-width:0;gap:.55rem;align-items:center;{{ $interactive ? 'cursor:grab;' : '' }}"
                    >
                        @if ($item['logo'])
                            <img src="{{ $item['logo'] }}" alt="" draggable="false" style="width:2.2rem;height:2.2rem;border-radius:999px;object-fit:cover;background:#e2e8f0;flex:none;">
                        @else
                            <span aria-hidden="true" style="width:2.2rem;height:2.2rem;border-radius:999px;background:#293b91;color:#fff;font-size:.78rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex:none;">{{ $item['initials'] }}</span>
                        @endif
                        <span style="min-width:0;">
                            <span style="display:block;font-size:.8rem;font-weight:600;color:#0f172a;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $item['name'] }}">{{ $item['name'] }}</span>
                            <span style="display:block;font-size:.72rem;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $item['is_active'] ? ($item['city'] ?? 'Indonesia') : 'Nonaktif · tidak tampil' }}</span>
                        </span>
                    </span>
                    @if ($interactive)
                        <button
                            type="button"
                            title="Hapus dari landing"
                            aria-label="Hapus {{ $item['name'] }} dari landing"
                            x-on:click.prevent="$wire.$set(@js($statePath), @js(array_values(array_diff($itemIds, [$item['tenant_id']]))))"
                            style="flex:none;width:1.4rem;height:1.4rem;border-radius:999px;border:0;background:#fee2e2;color:#b91c1c;font-size:.95rem;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;"
                        >&times;</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($preview['hidden_count'] > 0)
        <p style="margin:.75rem 0 0;font-size:.78rem;color:#b45309;">
            {{ $preview['hidden_count'] }} SSB lain berada di luar {{ $preview['limit'] }} teratas (kartu pudar bergaris putus) dan baru muncul saat urutannya dinaikkan.
        </p>
    @endif
</div>
