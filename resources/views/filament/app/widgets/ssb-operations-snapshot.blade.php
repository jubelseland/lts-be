<x-filament-widgets::widget class="fi-wi-operations-snapshot">
    <div class="ssb-operations-snapshot">
        <div class="ssb-operations-snapshot__header">
            <div class="ssb-operations-snapshot__heading">
                <span class="ssb-operations-snapshot__heading-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChartBarSquare" class="h-6 w-6" />
                </span>
                <div>
                    <span class="ssb-operations-snapshot__eyebrow">Dashboard Direksi</span>
                    <h2>Ringkasan Eksekutif &amp; Operasional</h2>
                    <p>Data utama Akademi, antrean kerja, dan pembaruan terbaru untuk mendukung keputusan Direksi.</p>
                </div>
            </div>

            <div class="ssb-operations-snapshot__header-tools">
                <span class="ssb-operations-snapshot__live-status"><i></i>Data aktif</span>
                <div class="ssb-operations-snapshot__range-switcher" role="group" aria-label="Rentang dashboard">
                    @foreach ($rangeOptions as $rangeKey => $rangeOption)
                        <button type="button" wire:click="setRange('{{ $rangeKey }}')" wire:loading.attr="disabled"
                            class="{{ $range === $rangeKey ? 'is-active' : '' }}">
                            {{ $rangeOption }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="ssb-operations-snapshot__context-line">
            <span><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCalendarDays" class="h-4 w-4" /> Menampilkan data {{ $rangeLabel }}</span>
            <span class="ssb-operations-snapshot__period-badge">{{ $periodLabel }}</span>
        </div>

        @php
            $metricGroups = [
                [
                    'class' => 'ssb-operations-snapshot__metrics--overview',
                    'labels' => ['Siswa aktif', 'Tim aktif', 'Sesi latihan'],
                ],
                [
                    'class' => 'ssb-operations-snapshot__metrics--attendance',
                    'labels' => ['Tingkat kehadiran siswa', 'Tingkat kehadiran official', 'Tingkat kehadiran pelatih'],
                ],
            ];
            $metricsByLabel = collect($metrics)->keyBy('label');
        @endphp
        <div class="ssb-operations-snapshot__metric-groups">
            @foreach ($metricGroups as $metricGroup)
                <div class="ssb-operations-snapshot__metrics {{ $metricGroup['class'] }}">
                    @foreach ($metricGroup['labels'] as $metricLabel)
                        @php
                            $metric = $metricsByLabel->get($metricLabel);
                            $metricColor = match ($metric['color']) {
                                'primary' => 'text-primary-600 dark:text-primary-400',
                                'success' => 'text-success-600 dark:text-success-400',
                                'warning' => 'text-warning-600 dark:text-warning-400',
                                'danger' => 'text-danger-600 dark:text-danger-400',
                                default => 'text-info-600 dark:text-info-400',
                            };
                            $metricIcon = match ($metric['label']) {
                                'Siswa aktif' => \Filament\Support\Icons\Heroicon::OutlinedUserGroup,
                                'Tim aktif' => \Filament\Support\Icons\Heroicon::OutlinedUserGroup,
                                'Tingkat kehadiran siswa',
                                'Tingkat kehadiran official',
                                'Tingkat kehadiran pelatih' => \Filament\Support\Icons\Heroicon::OutlinedChartBar,
                                'Sesi latihan' => \Filament\Support\Icons\Heroicon::OutlinedCalendarDays,
                                'Tagihan belum lunas' => \Filament\Support\Icons\Heroicon::OutlinedReceiptPercent,
                                default => \Filament\Support\Icons\Heroicon::OutlinedBanknotes,
                            };
                        @endphp
                        <div class="ssb-operations-snapshot__metric">
                            <div class="ssb-operations-snapshot__metric-topline">
                                <span class="ssb-operations-snapshot__metric-icon {{ $metricColor }}">
                                    <x-filament::icon :icon="$metricIcon" class="h-4 w-4" />
                                </span>
                                <span class="ssb-operations-snapshot__metric-label">{{ $metric['label'] }}</span>
                            </div>
                            <p class="ssb-operations-snapshot__metric-value">{{ $metric['value'] }}</p>
                            <p class="ssb-operations-snapshot__metric-description {{ $metricColor }}">{{ $metric['description'] }}</p>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <section class="ssb-operations-snapshot__finance-summary ssb-operations-snapshot__registration-summary">
            <div class="ssb-operations-snapshot__section-heading ssb-operations-snapshot__section-heading--finance">
                <span class="ssb-operations-snapshot__section-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUserPlus" class="h-5 w-5" />
                </span>
                <div class="ssb-operations-snapshot__section-copy">
                    <span class="ssb-operations-snapshot__section-eyebrow">Pendaftaran siswa</span>
                    <h3>Ringkasan kuota akademi</h3>
                    <p>Slot dihitung dari pendaftaran melalui landing page akademi.</p>
                </div>
            </div>
            <div class="ssb-operations-snapshot__finance-card-grid">
                <article class="ssb-operations-snapshot__finance-card">
                    <div class="ssb-operations-snapshot__finance-card-header">
                        <span>Sisa slot pendaftaran</span>
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUsers" class="h-5 w-5 text-info-500" />
                    </div>
                    <strong>{{ $registrationQuota['remaining'] === null ? '—' : number_format($registrationQuota['remaining'], 0, ',', '.') }}</strong>
                    <small>
                        @if ($registrationQuota['total'] === null)
                            Kuota belum ditentukan
                        @else
                            Dari total {{ number_format($registrationQuota['total'], 0, ',', '.') }} slot
                        @endif
                    </small>
                </article>
                <article class="ssb-operations-snapshot__finance-card">
                    <div class="ssb-operations-snapshot__finance-card-header">
                        <span>Pendaftar melalui landing page</span>
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocumentCheck" class="h-5 w-5 text-primary-500" />
                    </div>
                    <strong>{{ number_format($registrationQuota['applicants'], 0, ',', '.') }}</strong>
                    <small>Mengurangi slot kuota pendaftaran</small>
                </article>
            </div>
        </section>

        <section class="ssb-operations-snapshot__finance-summary">
            <div class="ssb-operations-snapshot__section-heading ssb-operations-snapshot__section-heading--finance">
                <span class="ssb-operations-snapshot__section-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBanknotes" class="h-5 w-5" />
                </span>
                <div class="ssb-operations-snapshot__section-copy">
                    <span class="ssb-operations-snapshot__section-eyebrow">Keuangan</span>
                    <h3>Ringkasan keuangan</h3>
                    <p>Posisi tagihan dan pembayaran terbaru.</p>
                </div>
                <div class="ssb-operations-snapshot__section-meta">
                    <span>Data {{ $rangeLabel }}</span>
                    <small>{{ $periodLabel }}</small>
                </div>
            </div>
            <div class="ssb-operations-snapshot__finance-card-grid">
                <article class="ssb-operations-snapshot__finance-card">
                    <div class="ssb-operations-snapshot__finance-card-header">
                        <span>Tagihan belum lunas</span>
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedReceiptPercent" class="h-5 w-5 text-warning-500" />
                    </div>
                    <strong>{{ $finance['outstanding'] }}</strong>
                    <small>{{ $finance['outstandingCount'] }} tagihan aktif</small>
                </article>
                <article class="ssb-operations-snapshot__finance-card">
                    <div class="ssb-operations-snapshot__finance-card-header">
                        <span>Pembayaran diterima</span>
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBanknotes" class="h-5 w-5 text-info-500" />
                    </div>
                    <strong>{{ $finance['payments'] }}</strong>
                    <small>Tercatat pada {{ $rangeLabel }}</small>
                </article>
            </div>
        </section>

        <section class="ssb-operations-snapshot__attendance-trends">
            <div class="ssb-operations-snapshot__section-heading ssb-operations-snapshot__section-heading--attendance">
                <span class="ssb-operations-snapshot__section-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChartBar" class="h-5 w-5" />
                </span>
                <div class="ssb-operations-snapshot__section-copy">
                    <span class="ssb-operations-snapshot__section-eyebrow">Monitoring kehadiran</span>
                    <h3>Tren kehadiran</h3>
                    <p>Hadir dan terlambat dihitung sebagai kehadiran.</p>
                </div>
                <div class="ssb-operations-snapshot__section-meta">
                    <span>Data {{ $rangeLabel }}</span>
                    <small>{{ $periodLabel }}</small>
                </div>
            </div>
            <section class="ssb-operations-snapshot__panel">
                <div class="ssb-operations-snapshot__panel-header">
                    <div>
                        <h3>Tren absensi siswa</h3>
                        <p>Hadir dan terlambat dihitung sebagai kehadiran.</p>
                    </div>
                    <span class="ssb-operations-snapshot__panel-value">{{ $attendance['rate'] }}</span>
                </div>
                <div class="ssb-operations-snapshot__attendance-summary">
                    <span><i class="is-present"></i>Hadir <b>{{ $attendance['present'] }}</b></span>
                    <span><i class="is-late"></i>Terlambat <b>{{ $attendance['late'] }}</b></span>
                    <span><i class="is-absent"></i>Tidak hadir <b>{{ $attendance['absent'] }}</b></span>
                </div>
                @php
                    $attendanceMax = max(1, max(array_column($attendance['trend'], 'total') ?: [0]));
                @endphp
                <div wire:key="dashboard-student-attendance-chart-{{ $range }}" class="ssb-operations-snapshot__chart" aria-label="Grafik tren kehadiran">
                    @forelse ($attendance['trend'] as $point)
                        @php
                            $attendancePointTotal = max(1, $point['total']);
                        @endphp
                        <div class="ssb-operations-snapshot__chart-column ssb-operations-snapshot__data-point"
                            tabindex="0"
                            role="img"
                            aria-label="{{ $point['label'] }}: {{ $point['rate'] }}. Hadir {{ $point['present'] }}, terlambat {{ $point['late'] }}, tidak hadir {{ $point['absent'] }}."
                            data-tooltip="{{ $point['label'] }} · {{ $point['rate'] }} | Hadir: {{ $point['present'] }} · Terlambat: {{ $point['late'] }} · Tidak hadir: {{ $point['absent'] }}">
                            <div class="ssb-operations-snapshot__chart-bar"
                                style="height: {{ max(4, round(($point['total'] / $attendanceMax) * 100)) }}%">
                                <span class="is-present"
                                    style="height: {{ round(($point['present'] / $attendancePointTotal) * 100, 2) }}%"></span>
                                <span class="is-late"
                                    style="height: {{ round(($point['late'] / $attendancePointTotal) * 100, 2) }}%"></span>
                                <span class="is-absent"
                                    style="height: {{ round(($point['absent'] / $attendancePointTotal) * 100, 2) }}%"></span>
                            </div>
                            <small>{{ $point['label'] }}</small>
                        </div>
                    @empty
                        <p class="ssb-operations-snapshot__empty">Belum ada data kehadiran pada rentang ini.</p>
                    @endforelse
                </div>
            </section>

        <div class="ssb-operations-snapshot__attendance-trends-grid">
            @foreach ([
                ['title' => 'Tren absensi official', 'description' => 'Kehadiran official per ' . ($range === 'period' ? 'pekan' : 'hari') . '.', 'summary' => $officialAttendance, 'aria' => 'Grafik tren absensi official'],
                ['title' => 'Tren absensi pelatih', 'description' => 'Kehadiran pelatih per ' . ($range === 'period' ? 'pekan' : 'hari') . '.', 'summary' => $coachAttendance, 'aria' => 'Grafik tren absensi pelatih'],
            ] as $personnelChart)
                @php
                    $personnelAttendance = $personnelChart['summary'];
                    $personnelMax = max(1, max(array_column($personnelAttendance['trend'], 'total') ?: [0]));
                @endphp
                <section class="ssb-operations-snapshot__panel ssb-operations-snapshot__chart-panel">
                    <div class="ssb-operations-snapshot__panel-header">
                        <div>
                            <h3>{{ $personnelChart['title'] }}</h3>
                            <p>{{ $personnelChart['description'] }}</p>
                        </div>
                        <span class="ssb-operations-snapshot__panel-value">{{ $personnelAttendance['rate'] }}</span>
                    </div>
                    <div class="ssb-operations-snapshot__attendance-summary">
                        <span><i class="is-present"></i>Hadir <b>{{ $personnelAttendance['present'] }}</b></span>
                        <span><i class="is-late"></i>Terlambat <b>{{ $personnelAttendance['late'] }}</b></span>
                        <span><i class="is-absent"></i>Tidak hadir <b>{{ $personnelAttendance['absent'] }}</b></span>
                    </div>
                    <div wire:key="dashboard-personnel-attendance-chart-{{ $loop->index }}-{{ $range }}" class="ssb-operations-snapshot__chart" aria-label="{{ $personnelChart['aria'] }}">
                        @forelse ($personnelAttendance['trend'] as $point)
                            @php
                                $personnelPointTotal = max(1, $point['total']);
                            @endphp
                            <div class="ssb-operations-snapshot__chart-column ssb-operations-snapshot__data-point"
                                tabindex="0"
                                role="img"
                                aria-label="{{ $point['label'] }}: {{ $point['rate'] }}. Hadir {{ $point['present'] }}, terlambat {{ $point['late'] }}, tidak hadir {{ $point['absent'] }}."
                                data-tooltip="{{ $point['label'] }} · {{ $point['rate'] }} | Hadir: {{ $point['present'] }} · Terlambat: {{ $point['late'] }} · Tidak hadir: {{ $point['absent'] }}">
                                <div class="ssb-operations-snapshot__chart-bar" style="height: {{ max(4, round(($point['total'] / $personnelMax) * 100)) }}%">
                                    <span class="is-present" style="height: {{ round(($point['present'] / $personnelPointTotal) * 100, 2) }}%"></span>
                                    <span class="is-late" style="height: {{ round(($point['late'] / $personnelPointTotal) * 100, 2) }}%"></span>
                                    <span class="is-absent" style="height: {{ round(($point['absent'] / $personnelPointTotal) * 100, 2) }}%"></span>
                                </div>
                                <small>{{ $point['label'] }}</small>
                            </div>
                        @empty
                            <p class="ssb-operations-snapshot__empty">Belum ada data absensi pada rentang ini.</p>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
        </section>

        @php
            $sessionTrend = collect($sessionAnalytics['trend'])->values();
            $sessionMax = max(1, (int) ($sessionTrend->max('total') ?? 0));
            $lineChartWidth = 640;
            $lineChartHeight = 220;
            $lineChartLeft = 36;
            $lineChartRight = 12;
            $lineChartTop = 16;
            $lineChartBottom = 192;
            $lineChartDenominator = max(1, $sessionTrend->count() - 1);
            $lineChartPoints = $sessionTrend
                ->map(function (array $point, int $index) use ($sessionMax, $lineChartDenominator, $lineChartLeft, $lineChartRight, $lineChartWidth, $lineChartTop, $lineChartBottom): string {
                    $x = $lineChartLeft + (($lineChartWidth - $lineChartLeft - $lineChartRight) * $index / $lineChartDenominator);
                    $y = $lineChartBottom - (($lineChartBottom - $lineChartTop) * $point['total'] / $sessionMax);

                    return round($x, 2) . ',' . round($y, 2);
                })
                ->implode(' ');
            $lineChartAreaPoints = $lineChartPoints === ''
                ? ''
                : $lineChartLeft . ',' . $lineChartBottom . ' ' . $lineChartPoints . ' ' . ($lineChartWidth - $lineChartRight) . ',' . $lineChartBottom;
            $sessionStatusTotal = array_sum(array_column($sessionAnalytics['statuses'], 'value'));
            $pieStops = [];
            $pieOffset = 0;

            foreach ($sessionAnalytics['statuses'] as $status) {
                $statusPercentage = $sessionStatusTotal > 0 ? ($status['value'] / $sessionStatusTotal) * 100 : 0;
                $nextOffset = $pieOffset + $statusPercentage;
                $pieStops[] = $status['color'] . ' ' . $pieOffset . '% ' . $nextOffset . '%';
                $pieOffset = $nextOffset;
            }

            $pieBackground = $sessionStatusTotal > 0
                ? 'conic-gradient(' . implode(', ', $pieStops) . ')'
                : 'conic-gradient(#e2e8f0 0 100%)';
        @endphp

        <div class="ssb-operations-snapshot__chart-grid">
            <section class="ssb-operations-snapshot__panel ssb-operations-snapshot__chart-panel">
                <div class="ssb-operations-snapshot__panel-header">
                    <div>
                        <h3>Tren sesi latihan</h3>
                        <p>Jumlah sesi aktif per {{ $range === 'period' ? 'pekan' : 'hari' }}.</p>
                    </div>
                    <span class="ssb-operations-snapshot__chart-badge">{{ number_format($sessionAnalytics['total'], 0, ',', '.') }} sesi aktif</span>
                </div>
                <div wire:key="dashboard-session-line-chart-{{ $range }}" class="ssb-operations-snapshot__line-chart" wire:loading.class="is-loading" aria-label="Grafik garis sesi latihan">
                    @if ($lineChartPoints !== '')
                        <svg viewBox="0 0 {{ $lineChartWidth }} {{ $lineChartHeight }}" role="img" aria-labelledby="session-line-chart-title">
                            <title id="session-line-chart-title">Tren sesi latihan {{ $rangeLabel }}</title>
                            <defs>
                                <linearGradient id="session-line-fill" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stop-color="#2563eb" stop-opacity="0.22" />
                                    <stop offset="100%" stop-color="#2563eb" stop-opacity="0" />
                                </linearGradient>
                            </defs>
                            @foreach ([0, 0.25, 0.5, 0.75, 1] as $tick)
                                @php
                                    $tickY = $lineChartBottom - (($lineChartBottom - $lineChartTop) * $tick);
                                @endphp
                                <line x1="{{ $lineChartLeft }}" x2="{{ $lineChartWidth - $lineChartRight }}" y1="{{ $tickY }}" y2="{{ $tickY }}" class="ssb-operations-snapshot__line-grid" />
                                <text x="0" y="{{ $tickY + 3 }}" class="ssb-operations-snapshot__line-axis">{{ round($sessionMax * $tick) }}</text>
                            @endforeach
                            <polygon points="{{ $lineChartAreaPoints }}" fill="url(#session-line-fill)" />
                            <polyline points="{{ $lineChartPoints }}" class="ssb-operations-snapshot__line-path" />
                            @foreach ($sessionTrend as $index => $point)
                                @php
                                    $pointX = $lineChartLeft + (($lineChartWidth - $lineChartLeft - $lineChartRight) * $index / $lineChartDenominator);
                                    $pointY = $lineChartBottom - (($lineChartBottom - $lineChartTop) * $point['total'] / $sessionMax);
                                @endphp
                                <g class="ssb-operations-snapshot__line-point" tabindex="0" role="img"
                                    aria-label="{{ $point['label'] }}: {{ $point['total'] }} sesi"
                                    data-tooltip="{{ $point['label'] }} · {{ $point['total'] }} sesi">
                                    <title>{{ $point['label'] }}: {{ $point['total'] }} sesi</title>
                                    <circle cx="{{ round($pointX, 2) }}" cy="{{ round($pointY, 2) }}" r="12" class="ssb-operations-snapshot__line-point-hit" />
                                    <circle cx="{{ round($pointX, 2) }}" cy="{{ round($pointY, 2) }}" r="3.5" class="ssb-operations-snapshot__line-point-visible" />
                                    <foreignObject x="{{ max(0, round($pointX - 80, 2)) }}" y="{{ max(0, round($pointY - 58, 2)) }}" width="160" height="48" class="ssb-operations-snapshot__line-tooltip" aria-hidden="true">
                                        <div xmlns="http://www.w3.org/1999/xhtml">{{ $point['label'] }} · {{ $point['total'] }} sesi</div>
                                    </foreignObject>
                                </g>
                            @endforeach
                        </svg>
                        <div class="ssb-operations-snapshot__line-labels">
                            @foreach ($sessionTrend as $point)
                                <span>{{ $point['label'] }}</span>
                            @endforeach
                        </div>
                    @else
                        <p class="ssb-operations-snapshot__empty">Belum ada sesi latihan pada rentang ini.</p>
                    @endif
                </div>
            </section>

            <section class="ssb-operations-snapshot__panel ssb-operations-snapshot__chart-panel">
                <div class="ssb-operations-snapshot__panel-header">
                    <div>
                        <h3>Status sesi latihan</h3>
                        <p>Distribusi sesi pada {{ $rangeLabel }}.</p>
                    </div>
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChartPie" class="h-5 w-5 text-gray-400" />
                </div>
                <div wire:key="dashboard-session-status-chart-{{ $range }}" class="ssb-operations-snapshot__pie-chart-layout" wire:loading.class="is-loading">
                    <div class="ssb-operations-snapshot__pie-chart" style="background: {{ $pieBackground }}" role="img" aria-label="Status sesi latihan pada {{ $rangeLabel }}: {{ number_format($sessionStatusTotal, 0, ',', '.') }} total sesi" title="Status sesi latihan pada {{ $rangeLabel }}: {{ number_format($sessionStatusTotal, 0, ',', '.') }} total sesi">
                        <div>
                            <strong>{{ number_format($sessionStatusTotal, 0, ',', '.') }}</strong>
                            <span>Total sesi</span>
                        </div>
                    </div>
                    <div class="ssb-operations-snapshot__chart-legend">
                        @foreach ($sessionAnalytics['statuses'] as $legend)
                            <div class="ssb-operations-snapshot__data-point"
                                tabindex="0"
                                role="img"
                                aria-label="{{ $legend['label'] }}: {{ number_format($legend['value'], 0, ',', '.') }} sesi ({{ number_format($sessionStatusTotal > 0 ? ($legend['value'] / $sessionStatusTotal) * 100 : 0, 1, ',', '.') }}%)"
                                data-tooltip="{{ $legend['label'] }} · {{ number_format($legend['value'], 0, ',', '.') }} sesi ({{ number_format($sessionStatusTotal > 0 ? ($legend['value'] / $sessionStatusTotal) * 100 : 0, 1, ',', '.') }}%)">
                                <span class="ssb-operations-snapshot__legend-label"><i style="background: {{ $legend['color'] }}"></i>{{ $legend['label'] }}</span>
                                <strong>{{ number_format($legend['value'], 0, ',', '.') }} <small>({{ number_format($sessionStatusTotal > 0 ? ($legend['value'] / $sessionStatusTotal) * 100 : 0, 1, ',', '.') }}%)</small></strong>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>

        <div class="ssb-operations-snapshot__panels">
            <section class="ssb-operations-snapshot__panel">
                <div class="ssb-operations-snapshot__panel-header">
                    <div>
                        <h3>Agenda latihan hari ini dan 7 hari ke depan</h3>
                        <p>Jadwal sesi latihan yang perlu dipersiapkan.</p>
                    </div>
                    <span class="ssb-operations-snapshot__date">{{ $scheduleDate }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="ssb-operations-snapshot__table">
                        <thead>
                            <tr>
                                <th>Hari</th>
                                <th>Waktu</th>
                                <th>Tim</th>
                                <th>Pelatih</th>
                                <th>Lokasi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($schedule as $item)
                                <tr>
                                    <td class="ssb-operations-snapshot__table-time">{{ $item['date'] }}</td>
                                    <td>{{ $item['time'] }}</td>
                                    <td class="ssb-operations-snapshot__table-primary">{{ $item['group'] }}</td>
                                    <td>{{ $item['coach'] }}</td>
                                    <td>{{ $item['field'] }}</td>
                                    <td><span class="ssb-operations-snapshot__status">{{ $item['status'] }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-sm text-gray-500 dark:text-gray-400">
                                        Belum ada jadwal latihan dalam 7 hari ke depan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="ssb-operations-snapshot__panel">
                <div class="ssb-operations-snapshot__panel-header">
                    <div>
                        <h3>Perlu diperhatikan</h3>
                        <p>Antrean kerja yang membutuhkan tindak lanjut.</p>
                    </div>
                    @php
                        $attentionCount = count(
                            array_filter($attention, static fn(array $item): bool => $item['count'] !== '0'),
                        );
                    @endphp
                    <span class="ssb-operations-snapshot__activity-count">{{ $attentionCount }}</span>
                </div>
                <div class="ssb-operations-snapshot__attention-list">
                    @forelse ($attention as $item)
                        @php
                            $attentionColor = match ($item['color']) {
                                'danger' => 'is-danger',
                                'warning' => 'is-warning',
                                default => 'is-ok',
                            };
                        @endphp
                        <a href="{{ $attentionUrls[$item['type']] ?? '#' }}"
                            class="ssb-operations-snapshot__attention-item">
                            <span class="ssb-operations-snapshot__attention-dot {{ $attentionColor }}"></span>
                            <span class="ssb-operations-snapshot__attention-copy">
                                <span>{{ $item['label'] }}</span>
                                <small>{{ $item['description'] }}</small>
                            </span>
                            <strong>{{ $item['count'] }}</strong>
                        </a>
                    @empty
                        <p class="ssb-operations-snapshot__empty">Tidak ada antrean yang perlu diproses.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="ssb-operations-snapshot__panel">
            <div class="ssb-operations-snapshot__panel-header">
                <div>
                    <h3>Pembaruan untuk Direksi</h3>
                    <p>Perubahan terbaru yang dikirim dari modul Akademi dan perlu diketahui.</p>
                </div>
                <span class="ssb-operations-snapshot__activity-count">{{ count($activities) }}</span>
            </div>
            <div class="ssb-operations-snapshot__activity-list">
                @forelse ($activities as $activity)
                    @php
                        $dotColor = match ($activity['color']) {
                            'success' => 'bg-success-500',
                            'info' => 'bg-info-500',
                            'primary' => 'bg-primary-500',
                            default => 'bg-warning-500',
                        };
                    @endphp
                    <div class="ssb-operations-snapshot__activity">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dotColor }}"></span>
                        <div class="ssb-operations-snapshot__activity-copy">
                            <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $activity['title'] }}</p>
                            <p class="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                                {{ $activity['detail'] }}</p>
                        </div>
                        <span class="ssb-operations-snapshot__activity-time">{{ $activity['time'] }}</span>
                    </div>
                @empty
                    <p class="ssb-operations-snapshot__empty">Belum ada aktivitas terbaru.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-filament-widgets::widget>
