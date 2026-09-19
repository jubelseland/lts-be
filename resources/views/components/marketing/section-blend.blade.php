@props([
    'from' => 'white',
    'to' => 'navy',
])

<div
    {{ $attributes->merge(['class' => 'landing-blend landing-blend-'.$from.'-'.$to]) }}
    data-section-blend
    aria-hidden="true"
></div>
