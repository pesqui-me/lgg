@props(['label', 'color', 'title' => null, 'size' => 'md'])
{{-- Badge d'une convention (partenaire) : le bouclier et le contour portent sa couleur, le texte reste à l'encre. --}}
<span {{ $attributes->class([
    'inline-flex max-w-full items-center gap-1.5 rounded-full border-[1.5px] bg-surface font-bold text-ink',
    'h-7 px-2.5 text-[13px]' => $size === 'md',
    'h-6 px-2 text-xs' => $size === 'sm',
]) }} style="border-color: {{ $color }}" @if ($title) title="{{ $title }}" @endif>
    <svg width="{{ $size === 'sm' ? 13 : 15 }}" height="{{ $size === 'sm' ? 13 : 15 }}" viewBox="0 0 24 24" fill="{{ $color }}" stroke="{{ $color }}" stroke-width="1.75" stroke-linejoin="round" aria-hidden="true" focusable="false" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>
    <span class="truncate">{{ $label }}</span>
</span>
