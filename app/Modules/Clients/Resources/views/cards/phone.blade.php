{{--
    Carte de membre sur le téléphone du client (lien WhatsApp ou QR code du verso), sans compte.
    Le QR code mène à cette même page : le scan de l'accueil le reconnaît. Script : resources/js/card.js.
--}}
@php
    $c = fn (string $key, array $replace = []): string => __('clients::clients.cards.'.$key, $replace);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#141413">
    <title>{{ $c('phone_title') }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/card.js'])
</head>
<body class="min-h-dvh bg-[#141413] font-sans text-[#f4f2ec] antialiased">
<main class="mx-auto flex min-h-dvh max-w-md flex-col gap-4 px-4 pt-[max(16px,env(safe-area-inset-top))] pb-[max(24px,env(safe-area-inset-bottom))]">
    <header class="flex items-center justify-between gap-3">
        @if ($brand->logoUrl)
            <span class="inline-flex h-10 items-center rounded-full bg-white px-3"><img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-7 max-w-[9rem] object-contain"></span>
        @else
            <span class="text-xl font-black tracking-tight italic ng-condensed">{{ $brand->name }}</span>
        @endif
        <span class="text-[13px] font-semibold text-[#b9b5ab]">{{ $c('phone_title') }}</span>
    </header>

    @if ($card === null)
        <section class="mt-10 grid gap-2 rounded-lg bg-[#22221f] p-6 text-center">
            <h1 class="text-2xl font-extrabold">{{ $c('phone_missing_title') }}</h1>
            <p class="text-[15px] text-[#b9b5ab]">{{ $c('phone_missing_body') }}</p>
        </section>
    @else
        <section class="overflow-hidden rounded-[18px] bg-[#fff] text-[#1d1d1b] shadow-[0_24px_48px_-24px_rgba(0,0,0,.8)]" aria-labelledby="card-name">
            <div class="relative h-16 overflow-hidden px-5" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">
                <span aria-hidden="true" class="absolute -top-4 right-24 h-28 w-6 -skew-x-12 opacity-90" style="background: {{ $card->stripe }}"></span>
                <span class="relative flex h-full items-center justify-end text-xs font-extrabold tracking-[0.1em] uppercase">{{ $card->convention === null ? $c('kind_member') : $c('kind_convention') }}</span>
            </div>
            <div class="grid gap-1 px-5 pt-4 pb-5">
                <h1 id="card-name" class="text-[28px] leading-[1.05] font-extrabold break-words ng-condensed">{{ $card->name }}</h1>
                <p class="text-lg font-bold tracking-[0.06em]">{{ $card->code }}</p>
                <p class="text-sm text-[#5d5a53]">{{ $c('since', ['date' => $card->since]) }}</p>
                @if ($card->convention !== null)
                    <p class="mt-1 w-fit max-w-full truncate rounded-sm px-2.5 py-1 text-xs font-extrabold tracking-[0.06em] uppercase" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">{{ $card->convention }}</p>
                @endif
            </div>
            <div class="grid justify-items-center gap-4 border-t border-dashed border-[#d6d2c9] px-5 pt-5 pb-6">
                <div data-ng-qr="{{ $url }}" role="img" aria-label="{{ $c('qr') }}" class="aspect-square w-full max-w-[260px] [&>svg]:size-full"></div>
                <svg viewBox="0 0 {{ $card->barcodeModules }} 1" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="{{ $c('barcode', ['code' => $card->code]) }}" class="h-16 w-full max-w-[320px]">
                    <path d="{{ $card->barcodePath }}" fill="#000"></path>
                </svg>
            </div>
        </section>

        <ul class="grid gap-2 text-[15px]">
            <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="scan-line" :size="20" class="mt-0.5 text-brand" />{{ $c('phone_show') }}</li>
            <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="sun" :size="20" class="mt-0.5 text-brand" />{{ $c('phone_bright') }}</li>
            <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="smartphone" :size="20" class="mt-0.5 text-brand" />{{ $c('phone_offline') }}</li>
        </ul>

        <footer class="mt-auto flex items-center justify-between gap-3 border-t border-white/10 pt-3 text-sm text-[#b9b5ab]">
            <span class="truncate font-bold text-[#f4f2ec]">{{ $brand->name }}</span>
            @if ($brand->contactPhone !== '')
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $brand->contactPhone) }}" class="inline-flex items-center gap-1.5 font-semibold"><x-ui.icon name="phone" :size="16" />{{ $brand->contactPhone }}</a>
            @endif
        </footer>
    @endif
</main>
</body>
</html>
