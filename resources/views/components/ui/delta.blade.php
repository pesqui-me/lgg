@props(['delta'])
{{-- Écart avec l'habituel : hausse en vert, baisse en orange (jamais la couleur seule : flèche et signe). --}}
@php
    $tone = $delta > 0 ? 'bg-success-soft text-success' : ($delta < 0 ? 'bg-warning-soft text-warning' : 'bg-surface-sunken text-ink-muted');
    $text = ($delta > 0 ? '+' : ($delta < 0 ? '−' : '')).abs($delta)."\u{202F}%";
@endphp
<span {{ $attributes->class('inline-flex items-center gap-1 rounded-xs px-1.5 py-0.5 text-xs font-bold ng-tabular '.$tone) }}>
    @if ($delta !== 0)
        <x-ui.icon :name="$delta > 0 ? 'trending-up' : 'trending-down'" :size="14" :stroke="2.25" />
    @endif
    {{ $text }}
</span>
