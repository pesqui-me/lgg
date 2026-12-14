{{-- Cartes de membre prêtes à imprimer (page sans menu ; l'impression se lance d'elle-même). --}}
@use('App\Modules\Clients\Support\CardSheet')
@php
    $c = fn (string $key, array $replace = []): string => __('clients::clients.cards.'.$key, $replace);
    $isSheet = $method === \App\Modules\Clients\Enums\CardMethod::Sheet;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ trans_choice('clients::clients.cards.print_title', count($cards), ['count' => count($cards)]) }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    <style>
        @page { size: {{ $isSheet ? 'A4' : '85.6mm 54mm' }}; margin: 0; }
        .ng-print-page { break-after: page; page-break-after: always; }
        .ng-print-page:last-child { break-after: auto; page-break-after: auto; }
        @media print {
            html, body { background: #fff !important; }
            .ng-print-pages { gap: 0 !important; padding: 0 !important; }
            .ng-print-page { box-shadow: none !important; border-radius: 0 !important; }
        }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-ground font-sans text-ink">
    <nav class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface px-6 py-3 print:hidden" aria-label="{{ $c('toolbar') }}">
        <a href="{{ $returnUrl }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ $c('title') }}
        </a>
        <p class="text-sm text-ink-muted" data-print-status>{{ $c('print_wait') }}</p>
        <button type="button" onclick="window.print()" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome">
            <x-ui.icon name="printer" :size="18" />{{ $c('print_again') }}
        </button>
    </nav>

    <main class="ng-print-pages flex flex-col items-center gap-8 px-4 py-8">
        @if ($isSheet)
            @foreach ($sheets as $n => $slots)
                <section class="ng-print-page relative h-[297mm] w-[210mm] shrink-0 overflow-hidden bg-[#fff] shadow-sheet" aria-label="{{ $c('sheet_position', ['page' => $n + 1, 'pages' => count($sheets)]) }}">
                    @foreach ($slots as $position => $card)
                        <div class="absolute outline-[0.2mm] outline-[#c8c4bb] outline-solid" style="left: {{ CardSheet::left($position) }}mm; top: {{ CardSheet::top($position) }}mm">
                            @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'front', 'photo' => $photo, 'live' => false])
                        </div>
                    @endforeach
                </section>
                @if ($back)
                    <section class="ng-print-page relative h-[297mm] w-[210mm] shrink-0 overflow-hidden bg-[#fff] shadow-sheet" aria-label="{{ $c('sheet_back', ['page' => $n + 1]) }}">
                        @foreach ($slots as $position => $card)
                            <div class="absolute" style="left: {{ CardSheet::left($position, mirrored: true) }}mm; top: {{ CardSheet::top($position) }}mm">
                                @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'back', 'photo' => $photo, 'live' => false])
                            </div>
                        @endforeach
                    </section>
                @endif
            @endforeach
        @else
            @foreach ($cards as $card)
                <section class="ng-print-page overflow-hidden rounded-[3.2mm] shadow-sheet" aria-label="{{ $card->name }}">
                    @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'front', 'photo' => $photo, 'live' => false])
                </section>
                @if ($back)
                    <section class="ng-print-page overflow-hidden rounded-[3.2mm] shadow-sheet" aria-label="{{ $c('back_of', ['name' => $card->name]) }}">
                        @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'back', 'photo' => $photo, 'live' => false])
                    </section>
                @endif
            @endforeach
        @endif
    </main>

    {{-- Page sans Livewire ni Alpine : on attend les QR codes, les photos et la police, puis on imprime. --}}
    <script type="module">
        const qrs = [...document.querySelectorAll('[data-ng-qr]')].map((el) => window.ngQrInto(el, el.dataset.ngQr));
        const images = [...document.images].map((img) => (img.complete ? null : new Promise((done) => { img.onload = img.onerror = done; })));
        Promise.all([...qrs, ...images, document.fonts.ready]).then(() => {
            document.querySelector('[data-print-status]').textContent = @js($c('print_ready'));
            window.print();
        });
    </script>
</body>
</html>
