@props(['competition'])

@php
    $descriptionExcerpt = $competition->plainDescription(150);
    $isRegistration = $competition->status === \App\Enums\CompetitionStatus::Registration;
    $tone = match ($competition->status->getColor()) {
        'success' => ['bar' => 'bg-emerald-500', 'pill' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/15', 'dot' => 'bg-emerald-500'],
        'info' => ['bar' => 'bg-sky-500', 'pill' => 'bg-sky-50 text-sky-700 ring-sky-600/15', 'dot' => 'bg-sky-500'],
        'primary' => ['bar' => 'bg-[#293B91]', 'pill' => 'bg-indigo-50 text-[#293B91] ring-[#293B91]/15', 'dot' => 'bg-[#293B91]'],
        default => ['bar' => 'bg-slate-300', 'pill' => 'bg-slate-100 text-slate-600 ring-slate-500/15', 'dot' => 'bg-slate-400'],
    };
    $location = $competition->zone?->name ?? $competition->region?->name;
@endphp

<article data-fx-card class="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm shadow-slate-900/[0.03] transition duration-300 hover:-translate-y-1 hover:border-[#293B91]/30 hover:shadow-xl hover:shadow-[#101B45]/10 focus-within:border-[#293B91]/50">
    <div aria-hidden="true" class="absolute inset-y-0 left-0 w-1.5 {{ $tone['bar'] }}"></div>

    <div class="relative flex flex-1 flex-col py-6 pl-8 pr-6">
        <div class="flex items-center justify-between gap-3">
            <p class="flex min-w-0 items-center gap-2 text-xs font-extrabold uppercase tracking-[0.12em]">
                <span class="shrink-0 rounded-md bg-[#C91D2E]/10 px-2 py-1 text-[#C91D2E]">{{ $competition->type->getLabel() }}</span>
                @if ($competition->season_label)
                    <span title="{{ $competition->season_label }}" class="min-w-0 truncate text-slate-500">{{ $competition->season_label }}</span>
                @endif
            </p>
            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold ring-1 ring-inset {{ $tone['pill'] }}">
                <span class="relative flex size-1.5">
                    @if ($isRegistration)
                        <span class="absolute inline-flex size-full animate-ping rounded-full {{ $tone['dot'] }} opacity-60"></span>
                    @endif
                    <span class="relative inline-flex size-1.5 rounded-full {{ $tone['dot'] }}"></span>
                </span>
                {{ $competition->status->getLabel() }}
            </span>
        </div>

        <h2 class="mt-5 break-words text-balance text-xl font-extrabold leading-tight tracking-tight text-[#172033] sm:text-2xl">
            <a href="{{ route('public.competitions.show', ['competition' => $competition->slug]) }}" class="rounded-sm after:absolute after:inset-0 after:content-[''] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                {{ $competition->name }}
            </a>
        </h2>

        <ul class="mt-3 space-y-1.5 text-sm text-slate-600">
            <li class="flex items-center gap-2">
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-4 shrink-0 text-slate-400"><path d="M5.75 2a.75.75 0 01.75.75V4h7V2.75a.75.75 0 011.5 0V4h.25A2.75 2.75 0 0118 6.75v8.5A2.75 2.75 0 0115.25 18H4.75A2.75 2.75 0 012 15.25v-8.5A2.75 2.75 0 014.75 4H5V2.75A.75.75 0 015.75 2zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75z"/></svg>
                <span class="font-semibold text-[#172033]">
                    @if ($competition->starts_on)
                        {{ $competition->starts_on->locale('id')->translatedFormat('d M Y') }}
                        @if ($competition->ends_on)
                            <span aria-hidden="true">&ndash;</span> {{ $competition->ends_on->locale('id')->translatedFormat('d M Y') }}
                        @endif
                    @else
                        Tanggal belum ditentukan
                    @endif
                </span>
            </li>
            @if ($location)
                <li class="flex items-center gap-2">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-4 shrink-0 text-slate-400"><path fill-rule="evenodd" d="M9.69 18.93l.01.01.02.01a.75.75 0 00.56 0l.02-.01.01-.01c.1-.06.24-.15.4-.27a16.3 16.3 0 002.12-1.95C14.4 14.9 16 12.6 16 9.75a6 6 0 10-12 0c0 2.85 1.6 5.15 2.97 6.72a16.3 16.3 0 002.31 2.1l.41.36zM10 12a2.25 2.25 0 100-4.5A2.25 2.25 0 0010 12z" clip-rule="evenodd"/></svg>
                    <span class="truncate">{{ $location }}</span>
                </li>
            @endif
        </ul>

        @if ($descriptionExcerpt)
            <p class="mt-4 line-clamp-2 text-sm leading-6 text-slate-500">{{ $descriptionExcerpt }}</p>
        @endif

        <dl class="mt-6 grid grid-cols-2 gap-3 border-t border-slate-100 pt-5">
            <div class="flex items-center gap-3">
                <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91]/8 text-[#293B91] transition-colors duration-300 group-hover:bg-[#293B91] group-hover:text-white">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="size-5"><path d="M2 4.75C2 3.78 2.78 3 3.75 3h3.5C8.22 3 9 3.78 9 4.75v3.5C9 9.22 8.22 10 7.25 10h-3.5C2.78 10 2 9.22 2 8.25v-3.5zM11 4.75c0-.97.78-1.75 1.75-1.75h3.5c.97 0 1.75.78 1.75 1.75v3.5c0 .97-.78 1.75-1.75 1.75h-3.5C11.78 10 11 9.22 11 8.25v-3.5zM2 13.75c0-.97.78-1.75 1.75-1.75h3.5c.97 0 1.75.78 1.75 1.75v2.5c0 .97-.78 1.75-1.75 1.75h-3.5C2.78 18 2 17.22 2 16.25v-2.5zM11 13.75c0-.97.78-1.75 1.75-1.75h3.5c.97 0 1.75.78 1.75 1.75v2.5c0 .97-.78 1.75-1.75 1.75h-3.5c-.97 0-1.75-.78-1.75-1.75v-2.5z"/></svg>
                </span>
                <div>
                    <dd class="text-xl font-extrabold leading-none tabular-nums tracking-tight text-[#172033]">{{ $competition->categories_count }}</dd>
                    <dt class="mt-1 text-xs font-semibold text-slate-500">Kategori</dt>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#C91D2E]/8 text-[#C91D2E] transition-colors duration-300 group-hover:bg-[#C91D2E] group-hover:text-white">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="size-5"><path d="M7 8a3 3 0 100-6 3 3 0 000 6zM14.5 9a2.5 2.5 0 100-5 2.5 2.5 0 000 5zM1.6 16.2A5.5 5.5 0 017 12.5a5.5 5.5 0 015.4 3.7c.12.45-.2.8-.65.8H2.25c-.45 0-.77-.35-.65-.8zM14.5 11a4.5 4.5 0 014.4 3.4c.1.4-.2.6-.55.6h-3.9a6.7 6.7 0 00-1.45-3.27c.4-.4 1-.73 1.5-.73z"/></svg>
                </span>
                <div>
                    <dd class="text-xl font-extrabold leading-none tabular-nums tracking-tight text-[#172033]">{{ $competition->approved_entries_count }}</dd>
                    <dt class="mt-1 text-xs font-semibold text-slate-500">Tim terdaftar</dt>
                </div>
            </div>
        </dl>

        <div class="mt-auto flex items-center justify-between gap-3 pt-6">
            <span class="relative z-10 inline-flex items-center gap-2 text-sm font-bold text-[#293B91]">
                Lihat detail
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-4 transition-transform duration-300 group-hover:translate-x-1"><path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.69l-3.22-3.22a.75.75 0 111.06-1.06l4.5 4.5a.75.75 0 010 1.06l-4.5 4.5a.75.75 0 11-1.06-1.06l3.22-3.22H3.75A.75.75 0 013 10z" clip-rule="evenodd"/></svg>
            </span>
            @if ($isRegistration)
                <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="relative z-10 inline-flex min-h-10 items-center justify-center rounded-xl bg-amber-400 px-5 text-sm font-extrabold text-[#101B45] transition-colors hover:bg-amber-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Daftar</a>
            @endif
        </div>
    </div>
</article>
