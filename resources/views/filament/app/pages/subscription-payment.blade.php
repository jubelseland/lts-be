@php
    use App\Support\RupiahFormatter;
@endphp

@if ($blockedReason !== null)
    <p class="text-sm text-gray-600">{{ $blockedReason }}</p>
@else
    <div class="space-y-4">
        @if (($warning ?? null) !== null)
            <div class="rounded-xl bg-amber-50 p-4 ring-1 ring-amber-600/20">
                <p class="text-sm leading-6 text-amber-900">{{ $warning }}</p>
            </div>
        @endif

        <dl class="space-y-2 text-sm">
            @foreach ($summary as $label => $value)
                <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ $label }}</dt><dd class="font-medium text-gray-900">{{ $value }}</dd></div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-gray-200 pt-2"><dt class="font-semibold text-gray-900">Total transfer</dt><dd class="text-lg font-bold text-gray-900">{{ RupiahFormatter::format($total) }}</dd></div>
        </dl>

        <div class="text-center text-sm text-gray-600">
            <img src="{{ $qris->photoUrl() }}" alt="QRIS {{ $qris->name }}" class="mx-auto w-full max-w-64 rounded-lg border border-gray-200">
            <p class="mt-2 font-medium text-gray-900">{{ $qris->name }}</p>
            <p class="mt-1">Bayar tepat sesuai total, lalu unggah buktinya di bawah.</p>
        </div>
    </div>
@endif
