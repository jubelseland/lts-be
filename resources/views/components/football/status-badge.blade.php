@props(['status'])

@php
    $statusClasses = match ($status->getColor()) {
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'info' => 'border-blue-200 bg-blue-50 text-blue-800',
        'primary' => 'border-[#293B91]/20 bg-[#E8EEFF] text-[#293B91]',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'danger' => 'border-red-200 bg-red-50 text-red-800',
        default => 'border-slate-200 bg-slate-100 text-slate-700',
    };
@endphp

<span {{ $attributes->class(['inline-flex min-h-7 items-center rounded-full border px-3 py-1 text-xs font-bold leading-none', $statusClasses]) }}>
    {{ $status->getLabel() }}
</span>
