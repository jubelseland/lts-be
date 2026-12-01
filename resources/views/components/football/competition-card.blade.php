@props(['competition'])

@php
    $descriptionExcerpt = filled($competition->description)
        ? str($competition->description)->stripTags()->squish()->limit(180)->toString()
        : null;
@endphp

<article class="group flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:border-[#293B91]/40 hover:shadow-md sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-bold text-[#C91D2E]">{{ $competition->type->getLabel() }}</p>
        <x-football.status-badge :status="$competition->status" />
    </div>

    <div class="mt-4">
        <h2 class="text-xl font-extrabold leading-snug text-[#172033] sm:text-2xl">
            <a href="{{ route('public.competitions.show', ['competition' => $competition->slug]) }}" class="rounded-sm hover:text-[#293B91] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                {{ $competition->name }}
            </a>
        </h2>
        @if ($competition->season_label)
            <p class="mt-1 text-sm font-medium text-slate-600">Musim {{ $competition->season_label }}</p>
        @endif
    </div>

    @if ($descriptionExcerpt)
        <p class="mt-4 line-clamp-3 text-sm leading-6 text-slate-600">{{ $descriptionExcerpt }}</p>
    @endif

    <dl class="mt-6 grid grid-cols-2 gap-x-5 gap-y-4 border-y border-slate-100 py-5 text-sm">
        <div>
            <dt class="text-xs font-semibold text-slate-500">Tanggal</dt>
            <dd class="mt-1 font-semibold text-[#172033]">
                @if ($competition->starts_on)
                    {{ $competition->starts_on->locale('id')->translatedFormat('d M Y') }}
                    @if ($competition->ends_on)
                        <span aria-hidden="true">-</span> {{ $competition->ends_on->locale('id')->translatedFormat('d M Y') }}
                    @endif
                @else
                    Belum ditentukan
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-xs font-semibold text-slate-500">Kategori</dt>
            <dd class="mt-1 font-semibold text-[#172033]">{{ $competition->categories_count }} tersedia</dd>
        </div>
        <div>
            <dt class="text-xs font-semibold text-slate-500">Tim terdaftar</dt>
            <dd class="mt-1 font-semibold text-[#172033]">{{ $competition->approved_entries_count }} tim</dd>
        </div>
        @if ($competition->zone || $competition->region)
            <div>
                <dt class="text-xs font-semibold text-slate-500">Wilayah</dt>
                <dd class="mt-1 font-semibold text-[#172033]">
                    {{ $competition->zone?->name ?? $competition->region?->name }}
                    @if ($competition->zone && $competition->region)
                        <span class="font-normal text-slate-500">({{ $competition->region->name }})</span>
                    @endif
                </dd>
            </div>
        @endif
    </dl>

    <div class="mt-auto flex flex-wrap items-center justify-between gap-3 pt-5">
        <a href="{{ route('public.competitions.show', ['competition' => $competition->slug]) }}" class="inline-flex min-h-11 items-center rounded-full px-3 text-sm font-bold text-[#293B91] transition-colors hover:bg-[#E8EEFF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
            Lihat detail
        </a>
        @if ($competition->status === \App\Enums\CompetitionStatus::Registration)
            <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#293B91] px-5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                Daftar
            </a>
        @endif
    </div>
</article>
