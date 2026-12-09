{{-- Bouton (ou lien si href) aux couleurs du thème. --}}
@props(['variant' => 'primary', 'href' => null])

@php
    $classes = 'inline-flex items-center justify-center rounded-md px-4 py-2 font-medium transition-colors focus-ring disabled:cursor-not-allowed disabled:opacity-60 '
        .match ($variant) {
            'primary' => 'bg-primary text-primary-contrast hover:bg-primary-hover',
            default => 'border border-border bg-surface text-text hover:border-primary',
        };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>{{ $slot }}</button>
@endif
