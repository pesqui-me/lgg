@props(['name', 'size' => 20, 'stroke' => 1.75])
{{-- Icône décorative : le sens est porté par le texte voisin ou par l'aria-label du bouton. --}}
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" {{ $attributes->class('shrink-0') }}>{!! \App\Support\Ui\Icons::paths($name) !!}</svg>
