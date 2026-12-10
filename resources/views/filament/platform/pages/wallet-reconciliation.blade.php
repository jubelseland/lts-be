@php
    $report = $this->report();
    $money = fn (int $amount): string => \App\Support\RupiahFormatter::format($amount);
    $totals = $report['totals'];
    $rows = $this->visibleRows($report['rows']);
    $activePreset = $this->activePreset();
    $problemTenants = count(array_filter($report['rows'], fn (array $row): bool => $row['issues'] !== []));
    $isClean = $report['issues_count'] === 0;
    $bannerStyle = $isClean
        ? 'border:1px solid rgba(22,163,74,.45);background:rgba(22,163,74,.10);'
        : 'border:1px solid rgba(220,38,38,.45);background:rgba(220,38,38,.10);';
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Periode laporan</x-slot>
        <x-slot name="description">Arus dana dihitung pada periode yang dipilih. Saldo dan pemeriksaan integritas selalu dihitung dari seluruh riwayat.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem;" data-testid="reconciliation-presets">
            @foreach ($this->presetOptions() as $preset => $label)
                <x-filament::button
                    size="sm"
                    :color="$activePreset === $preset ? 'primary' : 'gray'"
                    :outlined="$activePreset !== $preset"
                    wire:click="applyPreset('{{ $preset }}')"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <label class="text-sm">
                <span class="mb-1 block font-medium">Dari tanggal</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="from" />
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium">Sampai tanggal</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="until" />
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium">SSB</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="tenantId">
                        <option value="">Semua SSB</option>
                        @foreach ($this->tenantOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>

        @if ($this->hasInvalidPeriod())
            <p style="margin-top:.75rem;color:#b91c1c;font-size:.875rem;">Tanggal awal lebih besar dari tanggal akhir, sehingga arus dana periode kosong. Perbaiki rentang tanggalnya.</p>
        @endif
    </x-filament::section>

    <div style="{{ $bannerStyle }}border-radius:.75rem;padding:1rem 1.25rem;" data-testid="reconciliation-banner">
        <div style="font-weight:600;">
            @if ($isClean)
                Semua sesuai
            @else
                {{ $report['issues_count'] }} temuan perlu ditinjau pada {{ $problemTenants }} SSB
            @endif
        </div>
        <div style="font-size:.875rem;opacity:.85;margin-top:.25rem;">
            @if ($isClean)
                Saldo dompet, buku besar, pembayaran terverifikasi, dan penarikan {{ count($report['rows']) }} SSB cocok satu sama lain.
            @else
                Saldo, buku besar, pembayaran, dan penarikan tidak cocok. Aktifkan "Hanya yang bermasalah" pada tabel di bawah untuk melihat rinciannya.
            @endif
        </div>
    </div>

    <div data-testid="reconciliation-summary" style="display:flex;flex-direction:column;gap:1.25rem;">
        @foreach ($this->summaryGroups($report) as $heading => $cards)
            <section>
                <h3 style="font-weight:600;margin-bottom:.5rem;">{{ $heading }}</h3>
                <div class="ssb-student-summary">
                    <div class="ssb-student-summary__grid">
                        @foreach ($cards as $card)
                            <article class="ssb-student-summary__card ssb-student-summary__card--{{ $card['tone'] }}">
                                <div class="ssb-student-summary__card-topline">
                                    <span class="ssb-student-summary__card-icon" aria-hidden="true">
                                        <x-filament::icon :icon="$card['icon']" class="h-5 w-5" />
                                    </span>
                                    <span class="ssb-student-summary__card-label">{{ $card['label'] }}</span>
                                </div>
                                <p class="ssb-student-summary__card-value">{{ $card['value'] }}</p>
                                <p class="ssb-student-summary__card-description">{{ $card['description'] }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">Rincian per SSB</x-slot>
        <x-slot name="description">{{ count($rows) }} dari {{ count($report['rows']) }} SSB ditampilkan.</x-slot>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:1rem;margin-bottom:1rem;">
            <div style="flex:1 1 16rem;max-width:24rem;">
                <x-filament::input.wrapper>
                    <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama SSB..." />
                </x-filament::input.wrapper>
            </div>
            <label style="display:flex;align-items:center;gap:.5rem;font-size:.875rem;">
                <x-filament::input.checkbox wire:model.live="onlyIssues" />
                <span>Hanya yang bermasalah</span>
            </label>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm" data-testid="reconciliation-table">
                <thead>
                    <tr class="border-b text-gray-500">
                        <th class="py-2 pr-4">SSB</th>
                        <th class="py-2 pr-4">Pembayaran</th>
                        <th class="py-2 pr-4">Bruto</th>
                        <th class="py-2 pr-4">MDR</th>
                        <th class="py-2 pr-4">Fee platform</th>
                        <th class="py-2 pr-4">Kredit dompet</th>
                        <th class="py-2 pr-4">Ditransfer</th>
                        <th class="py-2 pr-4">Tertahan</th>
                        <th class="py-2 pr-4">Saldo</th>
                        <th class="py-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($walletUrl = $this->walletUrl($row['wallet_id'] ?? null))
                        <tr class="border-b align-top" @if ($row['issues'] !== []) style="background:rgba(220,38,38,.07);" @endif>
                            <td class="py-2 pr-4 font-medium">
                                @if ($walletUrl)
                                    <a href="{{ $walletUrl }}" style="text-decoration:underline;">{{ $row['tenant_name'] }}</a>
                                @else
                                    {{ $row['tenant_name'] }}
                                @endif
                            </td>
                            <td class="py-2 pr-4">{{ $row['payments_count'] }}</td>
                            <td class="py-2 pr-4">{{ $money($row['gross_amount']) }}</td>
                            <td class="py-2 pr-4">{{ $money($row['mdr_amount']) }}</td>
                            <td class="py-2 pr-4">{{ $money($row['platform_fee_amount']) }}</td>
                            <td class="py-2 pr-4">{{ $money($row['net_credited']) }}</td>
                            <td class="py-2 pr-4">{{ $money($row['withdrawals_paid']) }}</td>
                            <td class="py-2 pr-4">{{ $money($row['withdrawals_held']) }}</td>
                            <td class="py-2 pr-4 font-medium">{{ $money($row['balance']) }}</td>
                            <td class="py-2">
                                @if ($row['issues'] === [])
                                    <x-filament::badge color="success">Sesuai</x-filament::badge>
                                @else
                                    <x-filament::badge color="danger">{{ count($row['issues']) }} temuan</x-filament::badge>
                                    <ul class="list-disc pl-4 text-danger-600" style="margin-top:.35rem;">
                                        @foreach ($row['issues'] as $issue)
                                            <li>{{ $issue }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-6 text-center text-gray-500">
                                @if ($this->onlyIssues || filled($this->search))
                                    Tidak ada SSB yang cocok dengan pencarian atau filter ini.
                                @else
                                    Belum ada transaksi dompet.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows !== [])
                    <tfoot>
                        <tr style="font-weight:600;">
                            <td class="py-2 pr-4">Total ({{ count($rows) }} SSB)</td>
                            <td class="py-2 pr-4">{{ array_sum(array_column($rows, 'payments_count')) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'gross_amount'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'mdr_amount'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'platform_fee_amount'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'net_credited'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'withdrawals_paid'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'withdrawals_held'))) }}</td>
                            <td class="py-2 pr-4">{{ $money(array_sum(array_column($rows, 'balance'))) }}</td>
                            <td class="py-2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
