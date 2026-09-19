@php
    $logos = [
        ['file' => 'pssi.png', 'name' => 'PSSI'],
        ['file' => 'bri-liga.svg', 'name' => 'BRI Liga 1'],
        ['file' => 'kemenpora.png', 'name' => 'Kemenpora'],
        ['file' => 'bb-logo.png', 'name' => 'SSB'],
        ['file' => 'pssi.png', 'name' => 'PSSI'],
        ['file' => 'kemenpora.png', 'name' => 'Kemenpora'],
    ];

    $rings = [
        ['inset' => '0%', 'duration' => '92s', 'reverse' => false, 'start' => 12, 'take' => [0, 1]],
        ['inset' => '8%', 'duration' => '70s', 'reverse' => true, 'start' => 40, 'take' => [2, 3]],
        ['inset' => '16%', 'duration' => '108s', 'reverse' => false, 'start' => 8, 'take' => [4, 5]],
        ['inset' => '24%', 'duration' => '78s', 'reverse' => true, 'start' => 55, 'take' => [1, 4]],
        ['inset' => '32%', 'duration' => '96s', 'reverse' => false, 'start' => 22, 'take' => [0, 3]],
    ];
@endphp

<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 z-0 overflow-hidden']) }} aria-hidden="true">
    <div class="absolute top-[36%] left-1/2 size-[64rem] -translate-x-1/2 -translate-y-1/2 md:size-[80rem] lg:size-[96rem]">
        @foreach ($rings as $ring)
            @php
                $marks = collect($ring['take'])->map(fn (int $index): array => $logos[$index % count($logos)]);
                $spin = $ring['reverse'] ? 'hero-orbit-spin-reverse' : 'hero-orbit-spin';
                $counter = $ring['reverse'] ? 'hero-orbit-spin' : 'hero-orbit-spin-reverse';
            @endphp
            <div class="absolute" style="inset: {{ $ring['inset'] }}">
                <div class="absolute inset-0 rounded-full border border-dashed border-pitch/20"></div>
                <div class="{{ $spin }} absolute inset-0" style="animation-duration: {{ $ring['duration'] }}">
                    @foreach ($marks as $index => $logo)
                        @php $angle = $ring['start'] + (360 / max($marks->count(), 1)) * $index; @endphp
                        <div class="hero-orbit-trail absolute inset-0 rounded-full" style="transform: rotate({{ $angle }}deg)"></div>
                        <div class="absolute inset-0" style="transform: rotate({{ $angle }}deg)">
                            <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2">
                                <div style="transform: rotate(-{{ $angle }}deg)">
                                    <div class="{{ $counter }}" style="animation-duration: {{ $ring['duration'] }}">
                                        <div class="flex size-10 items-center justify-center rounded-xl bg-white shadow-[0_8px_24px_rgba(15,23,42,0.08)] ring-1 ring-black/5 md:size-12">
                                            <img
                                                src="{{ asset('images/landing/'.$logo['file']) }}"
                                                alt=""
                                                class="size-5 object-contain md:size-7"
                                            >
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>
