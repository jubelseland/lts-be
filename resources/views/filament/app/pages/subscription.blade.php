@php
    use App\Models\SubscriptionPlan;
    use App\Enums\SubscriptionInvoiceStatus;
    use App\Support\RupiahFormatter;

    $formatDate = fn ($date): string => $date->locale('id')->translatedFormat('j F Y');
    $previous = null;
@endphp

<x-filament-panels::page>
    <section class="relative isolate overflow-hidden rounded-3xl px-6 py-7 text-white shadow-lg sm:px-9 sm:py-9" style="background: linear-gradient(112deg, #111d38 0%, #1E2A68 56%, #293B91 100%);">
        <svg class="pointer-events-none absolute inset-y-0 right-0 -z-10 h-full w-80 text-white/10" viewBox="0 0 320 240" preserveAspectRatio="xMaxYMid slice" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M200 0v240M320 55h-60v130h60" />
            <circle cx="200" cy="120" r="72" />
            <circle cx="200" cy="120" r="4" fill="currentColor" />
        </svg>

        @if ($subscription === null)
            <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">SSB ini belum diberi paket</h2>
            <p class="mt-2 max-w-xl text-sm leading-6 text-blue-100">Belum ada tagihan. Hubungi admin Platform untuk memilih paket.</p>
        @else
            @php
                $running = $daysLeft !== null && $daysLeft >= 0;
                $remaining = $running && $periodDays ? min(100, (int) round(($daysLeft + 1) / $periodDays * 100)) : 0;
            @endphp

            <div class="flex flex-wrap items-center justify-between gap-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-200">Paket Anda</p>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <h2 class="text-3xl font-extrabold tracking-tight sm:text-4xl">{{ $subscription->plan->name }}</h2>
                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold',
                            'bg-emerald-400/20 text-emerald-100' => $running,
                            'bg-amber-400/20 text-amber-100' => ! $running,
                        ])>
                            <span @class(['size-1.5 rounded-full', 'bg-emerald-300' => $running, 'bg-amber-300' => ! $running])></span>
                            {{ match (true) {
                                $running && $subscription->trial_ends_on !== null => 'Masa trial',
                                $running => 'Aktif',
                                $subscription->active_until === null => 'Menunggu pembayaran',
                                default => 'Berakhir',
                            } }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm text-blue-100">Siklus tagihan {{ $subscription->month_count }} bulan</p>
                </div>

                <div class="w-full rounded-2xl bg-white/10 p-5 ring-1 ring-white/15 sm:w-80">
                    <dl class="flex items-end justify-between gap-4">
                        <div>
                            <dt class="text-xs text-blue-200">{{ $subscription->trial_ends_on !== null ? 'Trial sampai' : 'Aktif sampai' }}</dt>
                            <dd class="mt-1 text-lg font-bold">{{ $subscription->active_until !== null ? $formatDate($subscription->active_until) : 'Belum aktif' }}</dd>
                        </div>
                        @if ($daysLeft !== null)
                            <div class="text-right">
                                <dt class="sr-only">Sisa waktu</dt>
                                <dd class="text-sm font-bold tabular-nums text-blue-100">{{ match (true) {
                                    $daysLeft > 0 => $daysLeft . ' hari lagi',
                                    $daysLeft === 0 => 'Berakhir hari ini',
                                    default => 'Sudah berakhir',
                                } }}</dd>
                            </div>
                        @endif
                    </dl>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/15" aria-hidden="true">
                        <div class="h-full rounded-full bg-gradient-to-r from-sky-300 to-white" style="width: {{ $remaining }}%"></div>
                    </div>
                </div>
            </div>
        @endif

        @if ($invoice !== null)
            <div class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-white px-5 py-4 text-gray-900 shadow-md">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-500">Tagihan {{ $invoice->number }}, {{ $invoice->plan_name }} {{ $invoice->month_count }} bulan</p>
                    <p class="mt-1 text-2xl font-extrabold tabular-nums text-[#1E2A68]">{{ RupiahFormatter::format($invoice->total_amount) }}</p>
                    <p class="mt-1 text-sm text-gray-600">
                        @if ($invoice->payer_fee_amount > 0)
                            Termasuk biaya QRIS {{ RupiahFormatter::format($invoice->payer_fee_amount) }}.
                        @endif
                        Jatuh tempo {{ $formatDate($invoice->due_on) }}.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('app.subscription-invoices.show', $invoice) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-bold text-[#293B91] ring-1 ring-[#293B91]/25 transition hover:bg-[#E8EEFF] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat invoice</a>

                    @if ($invoice->status === SubscriptionInvoiceStatus::PendingVerification)
                        <p class="max-w-xs rounded-xl bg-blue-50 px-4 py-2 text-sm text-blue-900"><span class="font-bold">Menunggu verifikasi.</span> Platform sedang memeriksa pembayaran Anda.</p>
                    @elseif (! $hasQris)
                        <p class="max-w-xs text-sm text-gray-600">QRIS pembayaran belum tersedia. Hubungi admin Platform.</p>
                    @else
                        <button type="button" wire:click="mountAction('payInvoice', @js(['invoice' => $invoice->getKey()]))" class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-[#C91D2E] px-5 text-sm font-bold text-white shadow-md transition hover:bg-[#A81726] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C91D2E]">Bayar tagihan</button>
                    @endif
                </div>
            </div>

            @if ($rejectionReason !== null)
                <p class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-red-900">Bukti sebelumnya ditolak: {{ $rejectionReason }}</p>
            @endif
        @endif

        @unless ($isAdmin)
            <p class="mt-5 text-sm text-blue-100">Hubungi admin SSB untuk urusan tagihan dan pembayaran.</p>
        @endunless
    </section>

    @if ($plans->isNotEmpty())
        <section aria-labelledby="plan-list-heading" x-data="{ allOpen: false }">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="plan-list-heading" class="text-xl font-extrabold text-gray-900">Pilihan paket</h2>
                    <p class="mt-1 text-sm text-gray-600">Upgrade aktif setelah dibayar. Turun paket dan ganti siklus berlaku setelah masa aktif sekarang habis.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" class="min-h-10 cursor-pointer rounded-full px-4 text-sm font-bold text-[#293B91] ring-1 ring-[#293B91]/25 transition hover:bg-[#E8EEFF] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]"
                        x-on:click="allOpen = ! allOpen; $root.querySelectorAll('details').forEach((detail) => detail.open = allOpen)"
                        x-text="allOpen ? 'Tutup semua rincian' : 'Tampilkan semua rincian'">Tampilkan semua rincian</button>

                    @if ($cycleOptions->count() > 1)
                        <div class="inline-flex flex-wrap gap-1 rounded-full bg-white p-1 shadow-sm ring-1 ring-gray-200" role="group" aria-label="Siklus pembayaran">
                            @foreach ($cycleOptions as $option)
                                <button type="button" wire:click="$set('shownMonths', {{ $option }})" aria-pressed="{{ $shownMonths === $option ? 'true' : 'false' }}" @class([
                                    'min-h-9 cursor-pointer rounded-full px-4 text-sm font-bold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]',
                                    'bg-[#293B91] text-white shadow-sm' => $shownMonths === $option,
                                    'text-gray-600 hover:bg-gray-100' => $shownMonths !== $option,
                                ])>{{ $option }} bulan</button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <ul class="mt-6 grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($plans as $plan)
                    @php
                        $highlights = $plan->featureHighlights($previous);
                        $previous = $plan;
                        $isCurrent = $plan->id === $subscription?->plan_id;
                        $isScheduled = $plan->id === $subscription?->next_plan_id;
                        $isUpgrading = $plan->id === $upgradeInvoice?->plan_id;
                        $paidChange = $subscription?->lastPaidChange();
                        $isPaidAhead = $plan->id === ($paidChange['plan_id'] ?? null);
                        $isMarked = ! $isCurrent && ($isScheduled || $isUpgrading || $isPaidAhead);
                        $isFeatured = ! $isCurrent && ! $isMarked && $plan->is_featured;
                        $months = $plan->offers($shownMonths) ? $shownMonths : ($plan->cycleMonths()[0] ?? null);
                        $isRunning = $isCurrent && $daysLeft !== null && $daysLeft >= 0;
                    @endphp

                    <li wire:key="plan-{{ $plan->id }}" @class([
                        'flex flex-col overflow-hidden rounded-2xl bg-white transition',
                        'shadow-lg ring-2 ring-[#293B91]' => $isCurrent,
                        'shadow-lg ring-2 ring-[#C91D2E]' => $isFeatured,
                        'shadow-lg ring-2 ring-amber-500' => $isMarked,
                        'shadow-sm ring-1 ring-gray-200 hover:shadow-md' => ! $isCurrent && ! $isFeatured && ! $isMarked,
                    ])>
                        <div @class(['h-1.5', 'bg-[#293B91]' => $isCurrent, 'bg-[#C91D2E]' => $isFeatured, 'bg-amber-500' => $isMarked, 'bg-gray-200' => ! $isCurrent && ! $isFeatured && ! $isMarked])></div>

                        <div class="px-6 pb-6 pt-5">
                            <div class="flex min-h-7 items-center justify-between gap-3">
                                <h3 class="text-lg font-extrabold text-[#1E2A68]">{{ $plan->name }}</h3>
                                @if ($isCurrent)
                                    <span @class([
                                        'rounded-full px-3 py-1 text-xs font-bold',
                                        'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-600/20' => $isRunning,
                                        'bg-[#E8EEFF] text-[#293B91]' => ! $isRunning,
                                    ])>{{ match (true) {
                                        $isRunning && $subscription->trial_ends_on !== null => 'Trial berjalan',
                                        $isRunning => 'Paket aktif',
                                        $subscription->active_until === null => 'Paket Anda, belum aktif',
                                        default => 'Paket Anda, sudah berakhir',
                                    } }}</span>
                                @elseif ($isMarked)
                                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">{{ $isPaidAhead ? 'Berikutnya, sudah dibayar' : ($isScheduled ? 'Dijadwalkan' : 'Menunggu pembayaran') }}</span>
                                @elseif ($isFeatured)
                                    <span class="rounded-full bg-[#C91D2E] px-3 py-1 text-xs font-bold text-white">Rekomendasi</span>
                                @endif
                            </div>

                            @if (filled($plan->description))
                                <p class="mt-1 text-sm leading-6 text-gray-600">{{ $plan->description }}</p>
                            @endif

                            @if ($months === null)
                                <p class="mt-4 text-sm font-semibold text-gray-600">Harga belum diatur.</p>
                            @else
                                <p class="mt-4 flex flex-wrap items-baseline gap-x-1.5">
                                    <span class="text-4xl font-extrabold tracking-tight text-gray-950 tabular-nums">{{ RupiahFormatter::format($plan->price($months)) }}</span>
                                    <span class="text-sm font-semibold text-gray-500">{{ SubscriptionPlan::priceSuffix($months) }}</span>
                                </p>
                                <div class="mt-2 min-h-11 text-xs leading-5 text-gray-500">
                                    @if ($months === $shownMonths)
                                        <p @class(['font-bold text-emerald-700' => $plan->cycleSaving($months) > 0])>{{ $plan->cycleNote($months) }}</p>
                                    @else
                                        <p class="font-semibold text-amber-700">Tidak ada siklus {{ $shownMonths }} bulan</p>
                                    @endif
                                    @if (($note = $feeNote($plan->price($months))) !== null)
                                        <p>{{ $note }}</p>
                                    @endif
                                </div>
                            @endif

                            @if ($isCurrent || $subscription !== null)
                                <div class="mt-4">
                                    @if ($isCurrent && ($shownMonths === $subscription->month_count || ! $plan->offers($shownMonths)))
                                        <p class="flex min-h-10 items-center justify-center rounded-lg bg-[#E8EEFF] text-sm font-bold text-[#293B91]">Paket Anda sekarang</p>
                                    @elseif (! ($isScheduled && $months === $subscription->next_month_count)
                                        && ! ($isPaidAhead && $subscription->next_plan_id === null && $months === $paidChange['month_count']))
                                        <div class="grid">{{ ($this->changePlanAction)(['plan' => $plan->id, 'month_count' => $months, 'total' => $totalOf($plan->price($months))]) }}</div>
                                    @endif
                                </div>
                            @endif

                            @if ($isPaidAhead)
                                <div class="mt-4 rounded-xl bg-emerald-50 p-4 ring-1 ring-emerald-600/20">
                                    <p class="text-sm font-bold text-emerald-900">Sudah dibayar: {{ $plan->name }}, siklus {{ $paidChange['month_count'] }} bulan.</p>
                                    <p class="mt-1 text-xs leading-5 text-emerald-800">Aktif mulai {{ $formatDate(\Carbon\CarbonImmutable::parse($paidChange['starts_on'])) }}. Sampai itu, paket yang sekarang tetap berjalan.</p>
                                </div>
                            @endif

                            @if ($isScheduled)
                                <div class="mt-4 rounded-xl bg-amber-50 p-4 ring-1 ring-amber-600/20">
                                    <p class="text-sm font-bold text-amber-900">Mulai tagihan berikutnya: {{ $plan->name }}, siklus {{ $subscription->next_month_count }} bulan.</p>
                                    <p class="mt-1 text-xs leading-5 text-amber-800">
                                        {{ $scheduledStartsOn === null ? 'Berlaku setelah pembayaran tagihan berikutnya disetujui.' : 'Berlaku mulai ' . $formatDate($scheduledStartsOn) . '. Sampai itu, paket yang sekarang tetap berjalan.' }}
                                    </p>
                                    <div class="mt-3 grid">{{ $this->cancelScheduledChangeAction }}</div>
                                </div>
                            @endif

                            @if ($isUpgrading)
                                <div class="mt-4 rounded-xl bg-amber-50 p-4 ring-1 ring-amber-600/20">
                                    <p class="text-sm font-bold text-amber-900">
                                        {{ $upgradeInvoice->status === SubscriptionInvoiceStatus::PendingVerification ? 'Pembayaran upgrade sedang diverifikasi.' : 'Upgrade menunggu pembayaran.' }}
                                    </p>
                                    <p class="mt-1 text-xs leading-5 text-amber-800">Tagihan {{ $upgradeInvoice->number }}, {{ RupiahFormatter::format($upgradeInvoice->total_amount) }}.</p>
                                    @if ($upgradeInvoice->status === SubscriptionInvoiceStatus::Open)
                                        <div class="mt-3 grid">{{ $this->cancelUpgradeAction }}</div>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="border-t border-gray-100 bg-gray-50/60 px-4 py-4">
                            <p class="px-2 text-xs font-bold uppercase tracking-wider text-gray-500">
                                {{ $highlights['inherits'] === null ? 'Sudah termasuk' : 'Semua fitur ' . $highlights['inherits'] . ', ditambah' }}
                            </p>
                            <div class="mt-2 space-y-1.5">
                                @foreach ($highlights['features'] as $feature)
                                    <details wire:key="plan-{{ $plan->id }}-{{ $feature->value }}" wire:ignore.self class="group rounded-xl bg-white ring-1 ring-gray-200 open:shadow-sm">
                                        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-xl px-3 py-2 focus-visible:outline-2 focus-visible:outline-[#293B91] [&::-webkit-details-marker]:hidden">
                                            <span @class(['flex size-8 shrink-0 items-center justify-center rounded-lg', 'bg-red-50 text-[#C91D2E]' => $isFeatured, 'bg-[#E8EEFF] text-[#293B91]' => ! $isFeatured])>
                                                <x-filament::icon :icon="$feature->getIcon()" class="size-4.5" />
                                            </span>
                                            <span class="grow text-sm font-semibold text-gray-800">{{ $feature->getLabel() }}</span>
                                            <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0 text-gray-400 transition group-open:rotate-180" />
                                        </summary>
                                        <ul class="space-y-1.5 pb-3 pl-14 pr-3 text-xs leading-5 text-gray-600">
                                            @foreach ($feature->getPoints() as $point)
                                                <li class="flex items-start gap-2">
                                                    <x-filament::icon icon="heroicon-m-check" class="mt-0.5 size-3.5 shrink-0 text-emerald-600" />
                                                    <span>{{ $point }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endforeach
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($isAdmin)
        {{ $this->table }}
    @endif
</x-filament-panels::page>
