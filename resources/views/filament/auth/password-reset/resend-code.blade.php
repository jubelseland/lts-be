@php
    /** @var int|null $resendAvailableAt */
    /** @var int $secondsUntilResend */
    $countdown = sprintf('%d:%02d', intdiv($secondsUntilResend, 60), $secondsUntilResend % 60);
@endphp

<div
    wire:key="resend-code-{{ $resendAvailableAt ?? 'ready' }}"
    data-resend-seconds="{{ $secondsUntilResend }}"
    x-data="{
        seconds: @js($secondsUntilResend),
        timer: null,
        init() {
            this.timer = setInterval(() => {
                this.seconds = Math.max(0, this.seconds - 1)

                if (this.seconds === 0) {
                    clearInterval(this.timer)
                }
            }, 1000)
        },
        destroy() {
            clearInterval(this.timer)
        },
        get countdown() {
            return `${Math.floor(this.seconds / 60)}:${String(this.seconds % 60).padStart(2, '0')}`
        },
    }"
    class="sky-reset-resend"
>
    <span>Berlaku 10 menit<span class="hidden sm:inline"> · cek juga folder spam</span></span>
    <button
        type="button"
        wire:click="resendCode"
        wire:loading.attr="disabled"
        wire:target="resendCode"
        x-bind:disabled="seconds > 0"
        class="font-semibold text-[#293B91] tabular-nums transition hover:text-[#C91D2E] disabled:cursor-not-allowed disabled:text-slate-400"
    >
        <span wire:loading.remove wire:target="resendCode">
            <span x-show="seconds === 0" @if ($secondsUntilResend > 0) x-cloak @endif>Kirim ulang kode</span>
            <span x-show="seconds > 0" @if ($secondsUntilResend === 0) x-cloak @endif>Kirim ulang (<span x-text="countdown">{{ $countdown }}</span>)</span>
        </span>
        <span wire:loading wire:target="resendCode">Mengirim…</span>
    </button>
</div>
