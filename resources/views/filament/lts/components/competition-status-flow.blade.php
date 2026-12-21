@php
    use App\Enums\CompetitionStatus;

    $statuses = [CompetitionStatus::Draft, CompetitionStatus::Registration, CompetitionStatus::Active, CompetitionStatus::Completed];
    $current = $competition->status;
    $currentIndex = array_search($current, $statuses, true);
    $currentIndex = $currentIndex === false ? -1 : $currentIndex;
    $next = $current->nextStep();
    $overview = $current === CompetitionStatus::Registration ? $this->startOverview($competition) : null;
    $requirement = match ($next) {
        CompetitionStatus::Registration => 'Membuka pendaftaran peserta. Untuk CUP, setiap kelompok usia aktif harus punya format pertandingan dan batas tim.',
        CompetitionStatus::Active => 'Semua pendaftaran dan roster harus sudah ditinjau. Untuk CUP, bagan atau grup setiap kelompok usia harus siap.',
        CompetitionStatus::Completed => 'Semua pertandingan harus punya hasil resmi dan setiap kelompok usia sudah punya juara.',
        default => null,
    };
@endphp

<x-filament::section>
    <x-slot name="heading">Status kompetisi</x-slot>
    <x-slot name="description">{{ $competition->name }} · berlaku untuk semua kelompok usia.</x-slot>

    <ol class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center" aria-label="Alur status kompetisi">
        @foreach ($statuses as $index => $status)
            <li @class([
                'flex flex-1 items-center justify-center gap-2 rounded-xl border p-3 text-sm font-semibold',
                'border-emerald-200 bg-emerald-50/60 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300' => $index < $currentIndex,
                'border-primary-300 bg-primary-50 text-primary-700 ring-2 ring-primary-500/20 dark:border-primary-700 dark:bg-primary-950/40 dark:text-primary-300' => $index === $currentIndex,
                'border-gray-200 bg-white text-gray-500 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400' => $index > $currentIndex,
            ]) @if ($index === $currentIndex) aria-current="step" @endif>
                @if ($index < $currentIndex)
                    <x-filament::icon icon="heroicon-m-check-circle" class="size-5 shrink-0" />
                @endif
                <span>{{ $status->getLabel() }}</span>
            </li>

            @unless ($loop->last)
                <li aria-hidden="true" class="flex shrink-0 justify-center text-gray-400 dark:text-gray-500">
                    <x-filament::icon icon="heroicon-m-arrow-long-right" class="size-6 rotate-90 sm:rotate-0" />
                </li>
            @endunless
        @endforeach
    </ol>

    <div class="mt-4 flex flex-col gap-3 rounded-xl bg-gray-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:bg-white/5">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $overview['title'] ?? 'Status saat ini: ' . $current->getLabel() }}</p>
            @if ($overview)
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $overview['message'] }}</p>
                @if ($overview['hint'])
                    <p class="mt-1 text-sm font-medium text-primary-700 dark:text-primary-300">{{ $overview['hint'] }}</p>
                @endif
            @elseif ($requirement)
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Syarat ke {{ $next->getLabel() }}: {{ $requirement }}</p>
            @endif
        </div>

        @if ($overview && $overview['button'])
            <x-filament::button tag="a" :href="$overview['button']['url']" icon="heroicon-m-arrow-right" icon-position="after">
                {{ $overview['button']['label'] }}
            </x-filament::button>
        @endif

        @if ($this->advanceCompetitionStatusAction->isVisible())
            {{ $this->advanceCompetitionStatusAction }}
        @endif
    </div>
</x-filament::section>
