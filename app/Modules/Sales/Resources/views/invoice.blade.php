{{-- Une facture ou un avoir en page A4 : à imprimer (ou enregistrer en PDF depuis le navigateur) ; en ligne pour la comptabilité. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $p->locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($online)<meta name="robots" content="noindex, nofollow">@endif
    <title>{{ $p->kind->label($p->locale) }} {{ $p->reference }} · {{ $p->issuer['name'] }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/receipt.js'])
    <style>@page { size: A4; margin: 15mm; } @media print { .no-print { display: none !important; } html, body { background: #fff !important; } }</style>
</head>
<body class="min-h-screen bg-ground font-sans text-ink print:min-h-0">
    <main data-receipt data-printed="0" data-auto="{{ $autoPrint ? '1' : '0' }}" class="mx-auto grid max-w-4xl justify-items-center gap-5 px-4 py-6 print:block print:max-w-none print:p-0">
        @if ($online)
            <p class="no-print text-center text-[15px] text-ink-muted">{{ __('sales::sales.invoice.online_intro_'.$p->kind->value, ['brand' => $p->issuer['name']]) }}</p>
        @endif
        <div class="w-full overflow-x-auto">
            <div class="mx-auto w-fit min-w-full shadow-[0_18px_30px_-22px_rgb(29_29_27/0.55)] ring-1 ring-line print:w-auto print:shadow-none print:ring-0">
                @include('sales::partials.invoice-paper', ['p' => $p])
            </div>
        </div>
        <div class="no-print flex flex-wrap justify-center gap-2">
            <button type="button" data-print class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-ink px-5 font-bold text-ink-inverse">
                <x-ui.icon name="printer" :size="18" />{{ __('sales::sales.invoice.print') }}
            </button>
        </div>
        <p class="no-print max-w-md text-center text-[13px] text-ink-muted">{{ __('sales::sales.invoice.pdf_hint') }}</p>
    </main>
</body>
</html>
