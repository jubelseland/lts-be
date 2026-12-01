@props(['match', 'showCompetition' => false])

@php
    $homeEntry = $match->homeEntry;
    $awayEntry = $match->awayEntry;
    $homeName = $homeEntry?->tournamentTeam?->name ?? $homeEntry?->display_name;
    $awayName = $awayEntry?->tournamentTeam?->name ?? $awayEntry?->display_name;

    if ($homeName === null) {
        $homeName = $match->homeSourceMatch
            ? (($match->home_source_type->value === 'winner' ? 'Pemenang' : 'Kalah') . ' Match #' . $match->homeSourceMatch->match_number)
            : 'Peserta belum ditentukan';
    }

    if ($awayName === null) {
        $awayName = $match->awaySourceMatch
            ? (($match->away_source_type->value === 'winner' ? 'Pemenang' : 'Kalah') . ' Match #' . $match->awaySourceMatch->match_number)
            : 'Peserta belum ditentukan';
    }

    $homeTenantName = $homeEntry?->tenant?->name;
    $awayTenantName = $awayEntry?->tenant?->name;
    $homeLogo = \App\Support\TenantLogoStorage::url($homeEntry?->tenant?->logo_path);
    $awayLogo = \App\Support\TenantLogoStorage::url($awayEntry?->tenant?->logo_path);
    $hasOfficialResult = $match->status->value === 'completed' && $match->result?->isOfficial();
    $needsOfficialResult = in_array($match->status->value, ['live', 'awaiting_result'], true);
@endphp

<article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 sm:px-5">
        <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
            @if ($showCompetition)
                <a href="{{ route('public.competitions.show', ['competition' => $match->category->competition->slug]) }}" class="max-w-full truncate text-sm font-bold text-[#293B91] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                    {{ $match->category->competition->name }}
                </a>
                <span aria-hidden="true" class="text-slate-300">/</span>
                <span class="max-w-full truncate text-sm text-slate-600">{{ $match->category->name }}</span>
            @endif
            <span class="text-xs font-medium text-slate-500">Laga #{{ $match->match_number }}</span>
        </div>
        <x-football.status-badge :status="$match->status" />
    </div>

    <a href="{{ route('public.matches.show', ['match' => $match->getKey()]) }}" class="block px-4 py-5 text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-[#293B91] sm:px-5 sm:py-6">
        <div class="grid grid-cols-[minmax(0,1fr)_4.5rem_minmax(0,1fr)] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_5rem_minmax(0,1fr)] sm:gap-4">
            <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                @if ($homeLogo)
                    <img src="{{ $homeLogo }}" alt="Logo {{ $homeTenantName ?? $homeName }}" loading="lazy" class="size-11 shrink-0 rounded-full border border-slate-200 bg-white object-contain p-1 sm:size-14">
                @else
                    <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#EEF1FA] text-sm font-extrabold text-[#293B91] sm:size-14 sm:text-base">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($homeTenantName ?? $homeName, 0, 2)) }}</span>
                @endif
                <span class="min-w-0">
                    <span class="block break-words text-sm font-extrabold leading-snug sm:text-base">{{ $homeName }}</span>
                    @if ($homeTenantName)
                        <span class="mt-1 block truncate text-xs text-slate-500">{{ $homeTenantName }}</span>
                    @endif
                </span>
            </div>

            <span class="text-center">
                @if ($hasOfficialResult)
                    <span class="block text-2xl font-black tabular-nums tracking-tight text-[#172033] sm:text-3xl" aria-label="Hasil resmi {{ $match->result->home_score }} lawan {{ $match->result->away_score }}">
                        {{ $match->result->home_score }}<span class="px-1 text-slate-300">–</span>{{ $match->result->away_score }}
                    </span>
                    <span class="mt-1 block text-[10px] font-bold uppercase tracking-wide text-emerald-700">Hasil resmi</span>
                @elseif ($needsOfficialResult)
                    <span class="block text-xs font-bold leading-tight text-slate-500">Hasil<br>menunggu</span>
                @else
                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">VS</span>
                @endif
            </span>

            <div class="flex min-w-0 items-center justify-end gap-2.5 text-right sm:gap-3">
                <span class="min-w-0">
                    <span class="block break-words text-sm font-extrabold leading-snug sm:text-base">{{ $awayName }}</span>
                    @if ($awayTenantName)
                        <span class="mt-1 block truncate text-xs text-slate-500">{{ $awayTenantName }}</span>
                    @endif
                </span>
                @if ($awayLogo)
                    <img src="{{ $awayLogo }}" alt="Logo {{ $awayTenantName ?? $awayName }}" loading="lazy" class="size-11 shrink-0 rounded-full border border-slate-200 bg-white object-contain p-1 sm:size-14">
                @else
                    <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#EEF1FA] text-sm font-extrabold text-[#293B91] sm:size-14 sm:text-base">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($awayTenantName ?? $awayName, 0, 2)) }}</span>
                @endif
            </div>
        </div>
    </a>

    @if ($hasOfficialResult && $match->result->decision_method->value === 'penalties')
        <p class="px-4 pb-3 text-center text-xs font-semibold text-slate-600 sm:px-5">Adu penalti {{ $match->result->home_penalty_score }}–{{ $match->result->away_penalty_score }}</p>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-slate-100 bg-slate-50/70 px-4 py-3 text-xs text-slate-600 sm:px-5 sm:text-sm">
        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
            @if ($match->kickoff_at)
                <time class="font-semibold text-[#172033]" datetime="{{ $match->kickoff_at->toIso8601String() }}">{{ $match->kickoff_at->locale('id')->translatedFormat('d M Y, H:i') }}</time>
            @else
                <span>Jadwal belum ditentukan</span>
            @endif
            @if ($match->venue)
                <span class="truncate">{{ $match->venue->name }}</span>
            @endif
        </div>
        @if ($match->group)
            <span class="shrink-0 font-medium">{{ $match->group->name }}</span>
        @elseif ($match->round)
            <span class="shrink-0 font-medium">{{ $match->round->name }}</span>
        @endif
    </div>
</article>
