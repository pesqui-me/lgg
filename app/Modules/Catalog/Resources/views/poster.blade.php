{{-- Affiche A4 d'une offre dans un club (Offre › Vitrine › Affiche A4). --}}
@php
    $s = fn (string $key, array $replace = []): string => __('catalog::catalog.showcase.'.$key, $replace);
    $free = $poster['from']->isZero();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $poster['name'] }} · {{ $branch->name }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    <style>
        @page { size: A4; margin: 0; }
        @media print {
            html, body { background: #fff !important; }
            .ng-poster-sheet { box-shadow: none !important; margin: 0 !important; }
        }
        .ng-poster-sheet { width: 210mm; height: 297mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-ground font-sans text-ink">
    <nav class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 print:hidden" aria-label="{{ $s('poster') }}">
        <a href="{{ $back }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ $s('poster_back') }}
        </a>
        <p class="text-sm text-ink-muted">{{ $s('poster_hint') }}</p>
        <button type="button" onclick="window.print()" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome">
            <x-ui.icon name="printer" :size="18" />{{ $s('poster_print') }}
        </button>
    </nav>

    <main class="ng-poster-sheet mx-auto mb-10 flex flex-col overflow-hidden bg-[#fff] text-[#1d1d1b] shadow-sheet">
        <header class="relative shrink-0 overflow-hidden bg-brand px-[14mm] pb-[12mm] pt-[11mm] text-on-brand">
            <span aria-hidden="true" class="absolute -top-[14mm] right-[24mm] h-[160mm] w-[24mm] -skew-x-12 bg-[#1d1d1b]"></span>
            <span aria-hidden="true" class="absolute -top-[14mm] right-[56mm] h-[160mm] w-[6mm] -skew-x-12 bg-[#1d1d1b]/20"></span>
            <div class="relative h-[16mm]">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-full max-w-[60mm] object-contain object-left">
                @else
                    <p class="text-[26px] font-black italic leading-[16mm] tracking-tight ng-condensed">{{ $brand->name }}</p>
                @endif
            </div>
            <p class="relative mt-[10mm] text-[14pt] font-bold uppercase tracking-[.08em]">{{ $poster['kind'] }}</p>
            <h1 class="relative mt-[2mm] max-w-[140mm] text-[60pt] font-extrabold uppercase leading-[0.9] tracking-tight [overflow-wrap:anywhere] ng-condensed">{{ $poster['name'] }}</h1>
            @if ($poster['pitch'] !== '')
                <p class="relative mt-[5mm] max-w-[135mm] text-[18pt] font-bold leading-snug">{{ $poster['pitch'] }}</p>
            @endif
        </header>

        <section class="grid flex-1 grid-cols-[1fr_auto] items-center gap-[10mm] px-[14mm] py-[10mm]">
            <div class="grid min-w-0 gap-[7mm]">
                <p class="leading-none">
                    @if ($free)
                        <span class="text-[48pt] font-extrabold uppercase ng-condensed">{{ $s('poster_free') }}</span>
                    @else
                        <span class="block text-[15pt] font-bold uppercase tracking-[.06em] text-[#5d5a53]">{{ $s('poster_from') }}</span>
                        <span class="mt-[2mm] block text-[48pt] font-extrabold tabular-nums tracking-tight ng-condensed">{{ $poster['from']->format(app()->getLocale()) }}</span>
                        @if ($poster['perMonth'])
                            <span class="mt-[1mm] block text-[15pt] font-bold">{{ $s('poster_month') }}</span>
                        @endif
                    @endif
                </p>
                @if (count($poster['durations']) > 1)
                    <p class="flex flex-wrap gap-[2mm]">
                        @foreach ($poster['durations'] as $duration)
                            <span class="rounded-full border-[0.4mm] border-[#1d1d1b] px-[3.5mm] py-[1mm] text-[12pt] font-bold">{{ $duration }}</span>
                        @endforeach
                    </p>
                @endif
                @if ($poster['highlights'] !== [])
                    <ul class="grid gap-[3.5mm]">
                        @foreach ($poster['highlights'] as $line)
                            <li class="flex items-start gap-[3mm] text-[15pt] font-bold leading-tight">
                                <span class="mt-[0.5mm] flex size-[7mm] shrink-0 items-center justify-center rounded-full bg-brand text-on-brand"><x-ui.icon name="check" :size="16" :stroke="3" /></span>
                                <span class="min-w-0">{{ $line }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <figure class="grid justify-items-center gap-[3mm]">
                <div class="rounded-[5mm] border-[1mm] border-[#1d1d1b] p-[3.5mm]">
                    <div data-ng-qr="{{ $url }}" role="img" aria-label="{{ $s('qr_label', ['name' => $poster['name'], 'club' => $branch->name]) }}" class="size-[68mm] [&>svg]:size-full"></div>
                </div>
                <figcaption class="max-w-[76mm] text-center text-[15pt] font-extrabold leading-tight">{{ $s('poster_scan') }}</figcaption>
            </figure>
        </section>

        <footer class="mx-[14mm] flex shrink-0 items-end justify-between gap-6 border-t-[0.7mm] border-[#1d1d1b] pb-[11mm] pt-[6mm]">
            <p class="text-[22pt] font-extrabold uppercase leading-none ng-condensed">{{ $branch->name }}</p>
            <p class="min-w-0 text-right text-[11pt] text-[#5d5a53]">{{ $s('poster_or_type') }}<br><span class="font-bold text-[#1d1d1b] [overflow-wrap:anywhere]">{{ $shortUrl }}</span></p>
        </footer>
    </main>
    {{-- Page sans Livewire ni Alpine : le QR code est dessiné dès que le script de l'application est chargé. --}}
    <script type="module">
        document.querySelectorAll('[data-ng-qr]').forEach((el) => window.ngQrInto(el, el.dataset.ngQr));
    </script>
</body>
</html>
