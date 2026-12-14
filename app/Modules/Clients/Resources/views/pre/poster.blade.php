{{-- Affiche A4 de pré-inscription (impression depuis Réglages › Pré-inscription). --}}
@php($a = fn (string $key, array $replace = []): string => __('clients::clients.poster.'.$key, $replace))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $a('title', ['branch' => $branch->name]) }} · {{ $brand->name }}</title>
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
    <nav class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 print:hidden" aria-label="{{ $a('toolbar') }}">
        <a href="{{ route('settings.pre-registration') }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ $a('back') }}
        </a>
        <p class="text-sm text-ink-muted">{{ $a('hint') }}</p>
        <button type="button" onclick="window.print()" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome">
            <x-ui.icon name="printer" :size="18" />{{ $a('print') }}
        </button>
    </nav>

    <main class="ng-poster-sheet mx-auto mb-10 flex flex-col overflow-hidden bg-[#fff] text-[#1d1d1b] shadow-sheet">
        <header class="relative h-[100mm] shrink-0 overflow-hidden bg-brand px-[14mm] py-[11mm] text-on-brand">
            <span aria-hidden="true" class="absolute -top-[14mm] right-[24mm] h-[140mm] w-[24mm] -skew-x-12 bg-[#1d1d1b]"></span>
            <span aria-hidden="true" class="absolute -top-[14mm] right-[56mm] h-[140mm] w-[6mm] -skew-x-12 bg-[#1d1d1b]/20"></span>
            <div class="relative h-[16mm]">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-full max-w-[60mm] object-contain object-left">
                @else
                    <p class="text-[26px] font-black italic leading-[16mm] tracking-tight ng-condensed">{{ $brand->name }}</p>
                @endif
            </div>
            <h1 class="relative mt-[12mm] max-w-[135mm] text-[64pt] font-extrabold uppercase leading-[0.9] tracking-tight ng-condensed">{{ $a('headline') }}</h1>
            <p class="relative mt-[4mm] text-[20pt] font-bold">{{ $a('subline') }}</p>
        </header>

        <section class="flex flex-1 items-center gap-[11mm] px-[14mm] py-[10mm]">
            <div class="shrink-0 rounded-[5mm] border-[1mm] border-[#1d1d1b] p-[4mm]">
                <div data-ng-qr="{{ $url }}" role="img" aria-label="{{ $a('qr_label', ['branch' => $branch->name]) }}" class="size-[80mm] [&>svg]:size-full"></div>
            </div>
            <ol class="grid gap-[7mm]">
                @foreach (['scan', 'fill', 'show'] as $i => $step)
                    <li class="flex items-center gap-[5mm]">
                        <span class="flex size-[15mm] shrink-0 items-center justify-center rounded-full text-[20pt] font-extrabold {{ $loop->last ? 'bg-brand text-on-brand' : 'bg-[#1d1d1b] text-[#fff]' }}">{{ $i + 1 }}</span>
                        <span class="text-[19pt] font-bold leading-tight">{{ $a('steps.'.$step) }}</span>
                    </li>
                @endforeach
            </ol>
        </section>

        <footer class="mx-[14mm] flex shrink-0 items-end justify-between gap-6 border-t-[0.7mm] border-[#1d1d1b] pb-[11mm] pt-[6mm]">
            <p class="text-[22pt] font-extrabold uppercase leading-none ng-condensed">{{ $branch->name }}</p>
            <p class="text-right text-[11pt] text-[#5d5a53]">{{ $a('or_type') }}<br><span class="font-bold text-[#1d1d1b]">{{ $shortUrl }}</span></p>
        </footer>
    </main>
    {{-- Page sans Livewire ni Alpine : le QR code est dessiné dès que le script de l'application est chargé. --}}
    <script type="module">
        document.querySelectorAll('[data-ng-qr]').forEach((el) => window.ngQrInto(el, el.dataset.ngQr));
    </script>
</body>
</html>
