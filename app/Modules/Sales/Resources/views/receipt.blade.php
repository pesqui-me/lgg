@php
    $format = $r->layout->format;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $r->locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($online)<meta name="robots" content="noindex, nofollow">@endif
    <title>{{ $r->title ?? __('sales::sales.receipt.title') }} {{ $r->reference }} · {{ $r->layout->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/receipt.js'])
    {{-- Ticket thermique : sans marge, sur le rouleau choisi dans l'imprimante ; A4 : page avec marges. --}}
    <style>@page { {{ $format->isThermal() ? 'margin: 0;' : 'size: A4; margin: 15mm;' }} } @media print { .no-print { display: none !important; } html, body { background: #fff !important; } }</style>
</head>
<body class="min-h-screen bg-ground font-sans text-ink print:min-h-0">
    <main data-receipt @if ($printUrl) data-print-url="{{ $printUrl }}" @endif data-printed="{{ $r->isCopy() ? '1' : '0' }}" data-auto="{{ $autoPrint ? '1' : '0' }}"
          class="mx-auto grid max-w-3xl justify-items-center gap-5 px-4 py-6 print:block print:max-w-none print:p-0">
        @if ($online && $r->refunded === false)
            <p class="no-print text-center text-[15px] text-ink-muted">{{ $r->intro ?? __('sales::sales.receipt.online_intro', ['brand' => $r->layout->name]) }}</p>
        @endif
        <div @class(['w-full overflow-x-auto', 'flex justify-center' => $format->isThermal()])>
            <div class="shadow-[0_18px_30px_-22px_rgb(29_29_27/0.55)] ring-1 ring-line print:shadow-none print:ring-0">
                @include('sales::partials.receipt-paper', ['r' => $r])
            </div>
        </div>
        <div class="no-print flex flex-wrap justify-center gap-2">
            <button type="button" data-print class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-ink px-5 font-bold text-ink-inverse">
                <x-ui.icon name="printer" :size="18" /><span data-print-label data-copy-label="{{ __('sales::sales.receipt.reprint') }}">{{ $r->isCopy() && ! $online ? __('sales::sales.receipt.reprint') : ($format->isThermal() && ! $online ? __('sales::sales.receipt.print') : __('sales::sales.receipt.print_receipt')) }}</span>
            </button>
        </div>
        @unless ($online)
            <p class="no-print max-w-sm text-center text-[13px] text-ink-muted">{{ $format->hint() }}</p>
        @endunless
    </main>
</body>
</html>
