@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
    $classes = 'ng-press inline-flex items-center justify-center gap-2 rounded-sm px-5 h-11 text-[15px] font-semibold disabled:opacity-50 disabled:pointer-events-none '.match ($variant) {
        'primary' => 'bg-brand text-on-brand font-bold hover:bg-brand-strong',
        'dark' => 'bg-chrome text-on-chrome hover:bg-[#3a3a37]',
        'secondary' => 'bg-surface text-ink border border-line-control hover:bg-surface-sunken',
        'ghost' => 'text-ink hover:bg-surface-sunken',
        'danger' => 'bg-danger text-ink-inverse hover:opacity-90',
        default => '',
    };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
