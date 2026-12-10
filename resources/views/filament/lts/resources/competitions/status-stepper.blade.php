@props(['competition'])

@php
    use App\Enums\CompetitionStatus;

    $steps = [CompetitionStatus::Draft, CompetitionStatus::Registration, CompetitionStatus::Active, CompetitionStatus::Completed];
    $current = $competition->status;
    $currentIndex = array_search($current, $steps, true);
    $currentIndex = $currentIndex === false ? -1 : $currentIndex;
    $next = $steps[$currentIndex + 1] ?? null;
    $canAdvance = $next !== null && $current->canTransitionTo($next);
    $canCancel = $current->canTransitionTo(CompetitionStatus::Cancelled);
    $stepIcons = [
        CompetitionStatus::Draft->value => 'heroicon-o-pencil-square',
        CompetitionStatus::Registration->value => 'heroicon-o-clipboard-document-list',
        CompetitionStatus::Active->value => 'heroicon-o-play-circle',
        CompetitionStatus::Completed->value => 'heroicon-o-trophy',
    ];
    $hints = [
        CompetitionStatus::Registration->value => 'Membuka pendaftaran peserta. Untuk CUP, kelompok usia aktif harus punya template dan batas tim.',
        CompetitionStatus::Active->value => 'Memulai kompetisi. Semua pendaftaran dan roster harus sudah ditinjau, dan bagan CUP harus dikunci.',
        CompetitionStatus::Completed->value => 'Menyelesaikan kompetisi. Semua pertandingan harus punya hasil resmi yang terkonfirmasi.',
    ];
@endphp

<div class="space-y-6" wire:key="competition-status-stepper-{{ $current->value }}">
    <ol class="flex items-start justify-between gap-2" aria-label="Tahapan status kompetisi">
        @foreach ($steps as $index => $step)
            @php
                $done = $index < $currentIndex;
                $active = $index === $currentIndex;
            @endphp
            <li class="flex flex-1 flex-col items-center text-center" @if ($active) aria-current="step" @endif>
                <div class="flex w-full items-center">
                    <span class="h-0.5 flex-1" style="background: {{ $index === 0 ? 'transparent' : ($index <= $currentIndex ? '#10b981' : '#e5e7eb') }}"></span>
                    <span
                        class="flex shrink-0 items-center justify-center rounded-full"
                        style="width:2.75rem;height:2.75rem;{{ $done ? 'background:#10b981;color:#fff;' : ($active ? 'background:#293B91;color:#fff;box-shadow:0 0 0 4px rgba(41,59,145,.18);' : 'background:#f3f4f6;color:#9ca3af;') }}"
                    >
                        <x-filament::icon :icon="$done ? 'heroicon-o-check' : $stepIcons[$step->value]" style="width:1.4rem;height:1.4rem;" />
                    </span>
                    <span class="h-0.5 flex-1" style="background: {{ $index === count($steps) - 1 ? 'transparent' : ($index < $currentIndex ? '#10b981' : '#e5e7eb') }}"></span>
                </div>
                <span class="mt-2 text-sm font-semibold {{ $active ? 'text-primary-600 dark:text-primary-400' : 'text-gray-600 dark:text-gray-300' }}">{{ $step->getLabel() }}</span>
                @if ($active)
                    <span class="text-xs text-gray-500 dark:text-gray-400">Status saat ini</span>
                @endif
            </li>
        @endforeach
    </ol>

    <div class="rounded-xl bg-gray-50 p-4 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-200">
        @if ($canAdvance)
            <p class="font-semibold">Berikutnya: {{ $next->getLabel() }}</p>
            <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $hints[$next->value] ?? '' }}</p>
        @elseif ($current === CompetitionStatus::Cancelled)
            <p class="font-semibold">Kompetisi dibatalkan.</p>
            <p class="mt-1 text-gray-600 dark:text-gray-300">Status ini bersifat final dan tidak dapat diubah lagi.</p>
        @else
            <p class="font-semibold">Kompetisi selesai.</p>
            <p class="mt-1 text-gray-600 dark:text-gray-300">Semua tahapan sudah dilalui.</p>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button color="gray" disabled icon="heroicon-o-arrow-left" title="Status kompetisi hanya bisa maju. Gunakan Batalkan jika kompetisi tidak dilanjutkan.">
                Kembali
            </x-filament::button>
            @if ($canAdvance)
                <x-filament::button icon="heroicon-o-arrow-right" icon-position="after" wire:click="mountAction('advanceStatus')">
                    Lanjut ke {{ $next->getLabel() }}
                </x-filament::button>
            @endif
        </div>
        @if ($canCancel)
            <x-filament::button color="danger" outlined icon="heroicon-o-x-circle" wire:click="mountAction('cancelStatus')">
                Batalkan kompetisi
            </x-filament::button>
        @endif
    </div>
</div>
