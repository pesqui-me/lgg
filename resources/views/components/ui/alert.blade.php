@props(['tone' => 'info'])
@php
    $tones = [
        'info' => 'bg-info-soft text-info',
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
    ];
@endphp
<div role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class('rounded-sm px-4 py-3 text-sm font-medium '.($tones[$tone] ?? $tones['info'])) }}>{{ $slot }}</div>
