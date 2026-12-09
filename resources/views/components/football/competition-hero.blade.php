@props(['competition', 'heading' => 'h2', 'categoriesCount', 'teamsCount', 'matchesCount' => null, 'eyebrow' => null])

@php
    $isRegistration = $competition->status === \App\Enums\CompetitionStatus::Registration;
    $dateFormat = $heading === 'h1' ? 'd F Y' : 'd M Y';
    $location = $competition->zone?->name ?? $competition->region?->name ?? 'Terbuka untuk semua wilayah';
    $statusDot = match ($competition->status->getColor()) {
        'success' => 'bg-emerald-400',
        'info' => 'bg-sky-400',
        'primary' => 'bg-indigo-300',
        default => 'bg-slate-400',
    };
@endphp

<article data-fx-card {{ $attributes->class(['relative overflow-hidden rounded-3xl bg-[#101B45] text-white']) }}>
    <div aria-hidden="true" class="absolute inset-y-0 left-0 w-1.5 bg-[#C91D2E]"></div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_23rem]">
        <div class="flex min-w-0 flex-col items-start px-7 py-8 sm:px-10 sm:py-10 lg:py-12 lg:pl-14">
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-bold uppercase tracking-[0.14em] text-blue-200">
                @if ($eyebrow)
                    <span class="text-amber-300">{{ $eyebrow }}</span>
                    <span aria-hidden="true" class="text-blue-200/40">/</span>
                @endif
                <span>{{ $competition->type->getLabel() }}</span>
                @if ($competition->season_label)
                    <span aria-hidden="true" class="text-blue-200/40">/</span>
                    <span title="Musim {{ $competition->season_label }}" class="max-w-[16rem] truncate sm:max-w-sm">Musim {{ $competition->season_label }}</span>
                @endif
                <span aria-hidden="true" class="text-blue-200/40">/</span>
                <span class="inline-flex items-center gap-2">
                    <span class="relative flex size-2">
                        @if ($isRegistration)
                            <span class="absolute inline-flex size-full animate-ping rounded-full {{ $statusDot }} opacity-60"></span>
                        @endif
                        <span class="relative inline-flex size-2 rounded-full {{ $statusDot }}"></span>
                    </span>
                    {{ $competition->status->getLabel() }}
                </span>
            </p>

            <{{ $heading }} class="mt-5 max-w-3xl break-words text-balance text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">{{ $competition->name }}</{{ $heading }}>

            @php($description = $competition->plainDescription(200))
            @if ($description !== null)
                <p class="mt-5 max-w-xl text-base leading-7 text-blue-100/80">{{ $description }}</p>
            @endif

            @isset($actions)
                <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-4">
                    {{ $actions }}
                </div>
            @endisset
        </div>

        <dl class="border-t border-white/10 bg-black/15 lg:border-l lg:border-t-0">
            <div class="grid grid-cols-2 divide-x divide-white/10 border-b border-white/10">
                <div class="px-7 py-6 sm:px-8">
                    <dd class="text-5xl font-extrabold tabular-nums tracking-tight">{{ $categoriesCount }}</dd>
                    <dt class="mt-1 text-sm text-blue-200">Kategori tersedia</dt>
                </div>
                <div class="px-7 py-6 sm:px-8">
                    <dd class="text-5xl font-extrabold tabular-nums tracking-tight">{{ $teamsCount }}</dd>
                    <dt class="mt-1 text-sm text-blue-200">Tim terdaftar</dt>
                </div>
            </div>
            <div class="space-y-5 px-7 py-6 sm:px-8">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-blue-200/80">Tanggal pelaksanaan</dt>
                    <dd class="mt-1 font-bold">
                        @if ($competition->starts_on)
                            {{ $competition->starts_on->locale('id')->translatedFormat($dateFormat) }}
                            @if ($competition->ends_on)
                                <span aria-hidden="true">&ndash;</span> {{ $competition->ends_on->locale('id')->translatedFormat($dateFormat) }}
                            @endif
                        @else
                            Jadwal menyusul
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-blue-200/80">Wilayah</dt>
                    <dd class="mt-1 font-bold">{{ $location }}</dd>
                </div>
                @if ($matchesCount !== null)
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-blue-200/80">Pertandingan</dt>
                        <dd class="mt-1 font-bold">{{ $matchesCount }} pertandingan dipublikasikan</dd>
                    </div>
                @endif
            </div>
            <div class="px-7 pb-7 sm:px-8" aria-hidden="true">
                <svg data-fx-pitch viewBox="0 0 300 176" fill="none" stroke="currentColor" stroke-width="1.4" class="w-full text-white/25">
                    <rect data-fx-line x="4" y="4" width="292" height="168" rx="3"/>
                    <path data-fx-line d="M150 4v168"/>
                    <circle data-fx-line cx="150" cy="88" r="26"/>
                    <path data-fx-line d="M4 40h46v96H4M296 40h-46v96h46"/>
                    <path data-fx-line d="M4 66h18v44H4M296 66h-18v44h18"/>
                    <path data-fx-line d="M50 70a26 26 0 010 36M250 70a26 26 0 000 36"/>
                    <path data-fx-pass d="M56 128C96 52 142 128 188 70S246 40 262 78" stroke="#FBBF24" stroke-opacity=".55" stroke-dasharray="3 5"/>
                    <circle data-fx-ball cx="56" cy="128" r="5" fill="#FBBF24" stroke="none"/>
                </svg>
            </div>
        </dl>
    </div>
</article>
