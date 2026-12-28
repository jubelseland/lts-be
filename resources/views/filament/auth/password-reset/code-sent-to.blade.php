@php
    /** @var string $email */
@endphp

<span class="block">Bila terdaftar, kode 6 angka sudah kami kirim ke</span>
<span class="mt-3 inline-flex max-w-full items-center gap-2 rounded-full bg-[#293B91]/[0.06] py-1.5 pr-1.5 pl-3 text-sm text-[#16141c] ring-1 ring-[#293B91]/15">
    <x-filament::icon icon="heroicon-o-envelope" class="size-4 shrink-0 text-[#293B91]" />
    <span class="truncate font-semibold">{{ $email }}</span>
    <button
        type="button"
        wire:click="useAnotherEmail"
        class="shrink-0 rounded-full bg-white px-3 py-1 text-xs font-bold text-[#293B91] shadow-sm ring-1 ring-[#293B91]/15 transition hover:bg-[#293B91] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]"
    >
        Ganti
    </button>
</span>
