@props(['plans', 'months'])

@php
    use App\Models\SubscriptionPlan;
    use App\Support\RupiahFormatter;

    $columns = match (true) {
        $plans->count() === 1 => 'max-w-md',
        $plans->count() === 2 => 'max-w-3xl md:grid-cols-2',
        default => 'max-w-[1180px] md:grid-cols-2 lg:grid-cols-3',
    };
    $cycleOptions = $plans->flatMap->cycleMonths()->unique()->sort()->values();
    $previous = null;
@endphp

<form method="GET" action="{{ route('tenant-applications.create') }}" x-data="{ months: {{ $months }} }">
    <section class="relative isolate overflow-hidden pb-32 pt-28 text-white sm:pt-32" style="background: linear-gradient(112deg, #111d38 0%, #1E2A68 56%, #293B91 100%);">
        <svg class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 h-72 w-full text-white/10" viewBox="0 0 1200 288" preserveAspectRatio="xMidYMax slice" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M0 214h1200M600 214v74" />
            <circle cx="600" cy="214" r="190" />
            <circle cx="600" cy="214" r="5" fill="currentColor" />
        </svg>

        <div class="mx-auto max-w-[1320px] px-4 sm:px-7 lg:px-12">
            <nav class="flex items-center gap-2 text-sm text-white/90" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="hover:text-white">Beranda</a>
                <span aria-hidden="true">/</span>
                <span class="font-semibold text-white">Gabung sebagai SSB</span>
            </nav>

            <div class="mx-auto mt-8 max-w-2xl text-center">
                <h1 class="font-serif text-3xl font-bold tracking-tight text-balance sm:text-4xl lg:text-5xl">Pilih paket untuk akademi Anda</h1>
                <p class="mt-4 text-base leading-7 text-slate-200 sm:text-lg">
                    Pilih paket lebih dulu, lalu isi data SSB Anda. Paket bisa diganti kapan saja dari dashboard SSB.
                </p>

                @if ($cycleOptions->count() > 1)
                    <fieldset class="mt-8 inline-flex flex-wrap justify-center gap-1 rounded-3xl border border-white/15 bg-white/10 p-1">
                        <legend class="sr-only">Siklus pembayaran</legend>
                        @foreach ($cycleOptions as $option)
                            <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-full px-4 text-sm font-bold text-white transition sm:px-6 has-checked:bg-white has-checked:text-[#1E2A68] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-white">
                                <input type="radio" name="siklus" value="{{ $option }}" x-model.number="months" @checked($months === $option) class="sr-only">
                                {{ $option }} bulan
                            </label>
                        @endforeach
                    </fieldset>
                @endif
            </div>
        </div>
    </section>

    <section class="relative z-10 -mt-20 px-4 pb-16 sm:px-7 lg:px-12" aria-label="Daftar paket">
        @if ($errors->any())
            <div role="alert" class="mx-auto mb-6 max-w-3xl rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-bold">Pilih paket lagi untuk melanjutkan.</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <ul class="mx-auto grid items-stretch gap-x-6 gap-y-10 {{ $columns }}">
            @foreach ($plans as $plan)
                @php
                    $highlights = $plan->featureHighlights($previous);
                    $previous = $plan;
                @endphp

                <li x-data="{ allOpen: false }" @class([
                    'relative flex flex-col rounded-3xl bg-white shadow-xl shadow-slate-900/10',
                    'ring-2 ring-[#C91D2E]' => $plan->is_featured,
                    'ring-1 ring-slate-200' => ! $plan->is_featured,
                ])>
                    @if ($plan->is_featured)
                        <p class="absolute right-6 top-0 -translate-y-1/2 rounded-full bg-[#C91D2E] px-4 py-1 text-xs font-bold text-white shadow-md">Rekomendasi</p>
                    @endif

                    <div @class([
                        'rounded-t-3xl px-6 pb-12 pt-7 sm:px-7',
                        'bg-[#FDEBED]' => $plan->is_featured,
                        'bg-[#E8EEFF]' => ! $plan->is_featured,
                    ])>
                        <h2 class="text-xl font-extrabold text-[#1E2A68]">{{ $plan->name }}</h2>
                        @if (filled($plan->description))
                            <p class="mt-1 text-sm leading-6 text-slate-600">{{ $plan->description }}</p>
                        @endif

                        @foreach ($cycleOptions->isEmpty() ? [$months] : $cycleOptions as $option)
                            @php
                                $priced = $plan->offers($option) ? $option : $plan->cycleMonths()[0];
                            @endphp

                            <div x-show="months === {{ $option }}" @if ($option !== $months) x-cloak @endif>
                                <p class="mt-5 flex flex-wrap items-baseline gap-x-1.5">
                                    <span class="text-3xl font-extrabold tracking-tight text-[#172033] tabular-nums sm:text-4xl">{{ RupiahFormatter::format($plan->price($priced)) }}</span>
                                    <span class="text-sm font-semibold text-slate-600">{{ SubscriptionPlan::priceSuffix($priced) }}</span>
                                </p>
                                {{-- The line keeps its height when empty, so the buttons stay level across the cards. --}}
                                <p @class(['mt-1 min-h-5 text-sm', 'font-bold text-emerald-700' => $priced === $option, 'font-semibold text-amber-700' => $priced !== $option])>
                                    @if ($priced !== $option)
                                        Tidak ada siklus {{ $option }} bulan
                                    @elseif ($plan->cycleSaving($priced) > 0)
                                        {{ $plan->cycleNote($priced) }}
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>

                    <div class="-mt-6 px-6 sm:px-7">
                        <button type="submit" name="paket" value="{{ $plan->id }}" @class([
                            'min-h-12 w-full cursor-pointer rounded-xl px-5 text-sm font-bold text-white shadow-lg transition focus-visible:outline-2 focus-visible:outline-offset-2',
                            'bg-[#C91D2E] shadow-red-900/20 hover:bg-[#A91625] focus-visible:outline-[#C91D2E]' => $plan->is_featured,
                            'bg-[#293B91] shadow-blue-900/20 hover:bg-[#1E2A68] focus-visible:outline-[#293B91]' => ! $plan->is_featured,
                        ])>Pilih {{ $plan->name }}</button>
                    </div>

                    <div class="grow px-6 pb-7 pt-6 sm:px-7">
                        @if ($plan->trial_days > 0)
                            <p class="mb-5 rounded-xl bg-emerald-50 px-3 py-2 text-center text-sm font-bold text-emerald-800">Trial {{ $plan->trial_days }} hari sebelum tagihan pertama</p>
                        @endif

                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-extrabold leading-6 text-slate-900">
                                {{ $highlights['inherits'] === null ? 'Sudah termasuk' : 'Semua fitur ' . $highlights['inherits'] . ', ditambah' }}
                            </p>
                            @if ($highlights['features'] !== [])
                                <button type="button" class="shrink-0 cursor-pointer rounded text-xs font-bold leading-6 text-[#293B91] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]"
                                    x-on:click="const open = ! allOpen; $root.querySelectorAll('details').forEach((detail) => detail.open = open); allOpen = open"
                                    x-text="allOpen ? 'Tutup semua' : 'Buka semua'">Buka semua</button>
                            @endif
                        </div>

                        <div class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-2xl ring-1 ring-slate-200" x-on:toggle.capture="allOpen = Array.from($root.querySelectorAll('details')).every((detail) => detail.open)">
                            @foreach ($highlights['features'] as $feature)
                                <details class="group">
                                    <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 px-3 py-2.5 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#293B91] [&::-webkit-details-marker]:hidden">
                                        <span @class(['flex size-9 shrink-0 items-center justify-center rounded-xl', 'bg-[#FDEBED] text-[#C91D2E]' => $plan->is_featured, 'bg-[#E8EEFF] text-[#293B91]' => ! $plan->is_featured]) aria-hidden="true">
                                            @svg($feature->getIcon(), 'size-5')
                                        </span>
                                        <span class="grow text-sm font-semibold leading-5 text-slate-800">{{ $feature->getLabel() }}</span>
                                        <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180 motion-reduce:transition-none" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                        </svg>
                                    </summary>
                                    <ul class="space-y-1.5 pb-4 pl-15 pr-3 text-sm leading-6 text-slate-600">
                                        @foreach ($feature->getPoints() as $point)
                                            <li class="flex items-start gap-2">
                                                <svg class="mt-1 size-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                                </svg>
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
</form>
