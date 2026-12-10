@props(['tone' => 'neutral'])
@php
    $tones = [
        'neutral' => 'bg-surface-sunken text-ink',
        'brand' => 'bg-brand-soft text-brand-ink',
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
        'info' => 'bg-info-soft text-info',
    ];
@endphp
<span {{ $attributes->class('inline-flex items-center gap-1 rounded-xs px-2 py-0.5 text-xs font-semibold '.($tones[$tone] ?? $tones['neutral'])) }}>{{ $slot }}</span>
