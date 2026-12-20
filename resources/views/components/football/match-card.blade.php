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
    $outcome = $hasOfficialResult ? $match->result->outcome()->value : null;
    $homeWon = $outcome === 'home_win';
    $awayWon = $outcome === 'away_win';
    $isDraw = $outcome === 'draw';
    $decidedByPenalties = $hasOfficialResult && $match->result->decision_method->value === 'penalties';
    $winnerName = $homeWon ? $homeName : ($awayWon ? $awayName : null);
@endphp

<article data-fx-card class="group overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:border-[#293B91]/30 hover:shadow-lg focus-within:border-[#293B91]/40">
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

    <a href="{{ route('public.matches.show', ['match' => $match->getKey()]) }}" class="block text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#293B91]" aria-label="Lihat detail pertandingan {{ $homeName }} lawan {{ $awayName }}">
        <div class="px-4 py-5 sm:px-5 sm:py-6">
        <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-start gap-2 sm:gap-4">
            <div class="flex min-w-0 flex-col items-center text-center">
                @if ($homeLogo)
                    <img src="{{ $homeLogo }}" alt="Logo {{ $homeTenantName ?? $homeName }}" loading="lazy" @class(['size-14 shrink-0 rounded-full border bg-white object-contain p-1 sm:size-16', 'border-slate-200' => ! $homeWon, 'border-emerald-300 ring-2 ring-emerald-100' => $homeWon, 'opacity-60' => $awayWon])>
                @else
                    <span aria-hidden="true" @class(['flex size-14 shrink-0 items-center justify-center rounded-full bg-[#EEF1FA] text-base font-extrabold text-[#293B91] sm:size-16 sm:text-lg', 'opacity-60' => $awayWon, 'ring-2 ring-emerald-300' => $homeWon])>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($homeTenantName ?? $homeName, 0, 2)) }}</span>
                @endif
                <span @class(['mt-2.5 block break-words text-sm font-extrabold leading-snug sm:text-base', 'text-slate-500' => $awayWon])>{{ $homeName }}</span>
                @if ($homeTenantName)
                    <span class="mt-0.5 block max-w-full truncate text-xs text-slate-500">{{ $homeTenantName }}</span>
                @endif
                @if ($homeWon)
                    <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-emerald-800">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-3"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
                        Pemenang
                    </span>
                @elseif ($awayWon)
                    <span class="sr-only">Kalah</span>
                @endif
            </div>
            <span class="order-2 flex flex-col items-center text-center sm:h-16 sm:justify-center">
                @if ($hasOfficialResult)
                    <span class="block text-2xl font-black tabular-nums tracking-tight text-[#172033] sm:text-3xl" aria-label="Hasil resmi {{ $match->result->home_score }} lawan {{ $match->result->away_score }}">
                        <span @class(['text-slate-400' => $awayWon])>{{ $match->result->home_score }}</span><span class="px-1 text-slate-300">–</span><span @class(['text-slate-400' => $homeWon])>{{ $match->result->away_score }}</span>
                    </span>
                    <span class="mt-1 block text-[10px] font-bold uppercase tracking-wide text-emerald-700">Hasil resmi</span>
                    @if ($isDraw)
                        <span class="mt-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-slate-600">Seri</span>
                    @endif
                    @if ($match->result->is_walkover)
                        <span class="mt-1 inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-rose-700">Menang WO</span>
                    @endif
                @elseif ($needsOfficialResult)
                    <span class="block text-xs font-bold leading-tight text-slate-500">Hasil<br>menunggu</span>
                @else
                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">VS</span>
                @endif
            </span>
            <div class="order-3 flex min-w-0 flex-col items-center text-center">
                @if ($awayLogo)
                    <img src="{{ $awayLogo }}" alt="Logo {{ $awayTenantName ?? $awayName }}" loading="lazy" @class(['size-14 shrink-0 rounded-full border bg-white object-contain p-1 sm:size-16', 'border-slate-200' => ! $awayWon, 'border-emerald-300 ring-2 ring-emerald-100' => $awayWon, 'opacity-60' => $homeWon])>
                @else
                    <span aria-hidden="true" @class(['flex size-14 shrink-0 items-center justify-center rounded-full bg-[#EEF1FA] text-base font-extrabold text-[#293B91] sm:size-16 sm:text-lg', 'opacity-60' => $homeWon, 'ring-2 ring-emerald-300' => $awayWon])>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($awayTenantName ?? $awayName, 0, 2)) }}</span>
                @endif
                <span @class(['mt-2.5 block break-words text-sm font-extrabold leading-snug sm:text-base', 'text-slate-500' => $homeWon])>{{ $awayName }}</span>
                @if ($awayTenantName)
                    <span class="mt-0.5 block max-w-full truncate text-xs text-slate-500">{{ $awayTenantName }}</span>
                @endif
                @if ($awayWon)
                    <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-emerald-800">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-3"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
                        Pemenang
                    </span>
                @elseif ($homeWon)
                    <span class="sr-only">Kalah</span>
                @endif
            </div>
        </div>
        </div>

    @if ($decidedByPenalties)
        <p class="px-4 pb-3 text-center text-xs font-semibold text-slate-600 sm:px-5">
            @if ($winnerName)
                <span class="font-bold text-emerald-800">{{ $winnerName }}</span> menang adu penalti
            @else
                Adu penalti
            @endif
            {{ $match->result->home_penalty_score }}–{{ $match->result->away_penalty_score }}
        </p>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-slate-100 bg-slate-50/70 px-4 py-3 text-xs text-slate-600 sm:px-5 sm:text-sm">
        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
            @if ($match->kickoff_at)
                <time class="font-semibold text-[#172033]" datetime="{{ $match->kickoff_at->toIso8601String() }}">{{ \App\Support\TenantTimezone::local($match->kickoff_at)->locale('id')->translatedFormat('d M Y, H:i') }} WIB</time>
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

        <div class="flex items-center justify-center gap-2 border-t border-slate-100 bg-white px-4 py-3 text-sm font-bold text-[#293B91] transition-colors duration-300 group-hover:bg-[#293B91] group-hover:text-white">
            <span>Lihat detail pertandingan</span>
            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-4 transition-transform duration-300 group-hover:translate-x-1"><path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.69l-3.22-3.22a.75.75 0 111.06-1.06l4.5 4.5a.75.75 0 010 1.06l-4.5 4.5a.75.75 0 11-1.06-1.06l3.22-3.22H3.75A.75.75 0 013 10z" clip-rule="evenodd"/></svg>
        </div>
    </a>
</article>
