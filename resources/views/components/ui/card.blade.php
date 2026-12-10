@props(['title' => null, 'flush' => false])
{{-- flush : sans marge intérieure, pour une liste qui va jusqu'aux bords. --}}
<section {{ $attributes->class(['rounded-md border border-line bg-surface', 'p-4 sm:p-6' => ! $flush, 'overflow-hidden' => $flush]) }}>
    @if ($title)
        <h2 @class(['text-xl font-[650] leading-tight', 'mb-4' => ! $flush, 'border-b border-line px-4 py-4 sm:px-6' => $flush])>{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>
