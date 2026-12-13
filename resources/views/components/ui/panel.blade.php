@props(['title', 'subtitle' => null, 'flush' => false])
{{-- Bloc d'accueil : titre, sous-titre et actions à droite ($actions), puis le contenu. --}}
<section {{ $attributes->class(['rounded-md border border-line bg-surface']) }}>
    <header @class(['flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 pt-4 sm:px-5 sm:pt-5', 'pb-4 border-b border-line sm:pb-4' => $flush])>
        <div class="min-w-0">
            <h2 class="text-[17px] font-[650] leading-tight">{{ $title }}</h2>
            @if ($subtitle)
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ $subtitle }}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
        @endisset
    </header>
    <div @class(['px-4 pb-4 pt-3 sm:px-5 sm:pb-5' => ! $flush])>
        {{ $slot }}
    </div>
</section>
