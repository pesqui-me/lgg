{{--
    La page du client sur son téléphone (lien WhatsApp ou QR code du verso de sa carte), sans compte.
    En haut : ce que les modules y mettent (« Mon abonnement »). Puis la carte, en petit ; un toucher
    l'agrandit pour le scan de l'accueil. En bas : le reste (« Mes venues »). Le QR code mène à cette
    même page : le scan de l'accueil le reconnaît. Il change toutes les 30 secondes (codes des
    prochaines heures dans #ng-live) : une capture d'écran ne passe pas. Pas de code-barres ici : il
    serait fixe. Script : resources/js/card.js.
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
    <meta name="theme-color" content="#1d1d1b">
    <title>{{ $card === null ? $c('phone_title') : $c('phone_page_title') }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/card.js'])
    @if ($card !== null)
        @livewireStyles
        <script type="application/json" id="ng-live">{!! json_encode($live, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
    @endif
</head>
<body class="min-h-dvh bg-ground font-sans text-ink antialiased" @if ($card !== null) x-data="{ big: false }" x-on:keydown.escape.window="big = false" @endif>
<header class="bg-chrome text-on-chrome">
    <div class="mx-auto flex max-w-md items-center gap-3 px-[18px] pt-[max(14px,env(safe-area-inset-top))] pb-3.5">
        @if ($brand->logoUrl)
            <span class="inline-flex h-9 items-center rounded-full bg-white px-3"><img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-6 max-w-[9rem] object-contain"></span>
        @else
            <span class="text-xl font-black tracking-tight italic ng-condensed">{{ $brand->name }}</span>
        @endif
        @if (($branch ?? null) !== null)
            <span class="ms-auto truncate text-[13px] text-on-chrome-muted">{{ $branch }}</span>
        @endif
    </div>
</header>

<main class="mx-auto grid max-w-md gap-4 px-[18px] pt-[18px] pb-[max(28px,env(safe-area-inset-bottom))]">
    @if ($card === null)
        <section class="mt-6 grid gap-2 rounded-[16px] border border-line bg-surface p-6 text-center">
            <h1 class="text-2xl font-extrabold">{{ $c('phone_missing_title') }}</h1>
            <p class="text-[15px] text-ink-muted">{{ $c('phone_missing_body') }}</p>
        </section>
    @else
        <h1 class="text-[30px] leading-[1.05] font-extrabold break-words ng-condensed">{{ $c('phone_hello', ['name' => $card->firstName]) }}</h1>

        @foreach ($top as $panel)
            @livewire($panel, ['token' => $token], key('member-'.$panel))
        @endforeach

        {{-- La carte, en petit : un toucher l'agrandit pour le scan. --}}
        <button type="button" x-on:click="big = true" aria-haspopup="dialog" aria-controls="card-big"
                class="ng-press flex w-full items-center gap-3.5 rounded-[16px] border border-line bg-surface px-4 py-3.5 text-start">
            <span data-ng-qr="{{ $url }}" aria-hidden="true" class="size-[84px] shrink-0 [&>svg]:size-full"></span>
            <span class="min-w-0 flex-1">
                <span class="block text-[17px] font-extrabold">{{ $c('phone_card') }}</span>
                <span class="mt-0.5 block text-[14px] leading-snug text-ink-muted">{{ $c('phone_card_hint') }}</span>
                <span class="mt-1 block text-[15px] font-bold tracking-[0.06em]">{{ $card->code }}</span>
                <span data-ng-live-left="{{ $c('phone_live_left') }}" data-ng-live-reload="{{ $c('phone_live_reload') }}" class="mt-0.5 block text-[13px] text-ink-muted tabular-nums"></span>
            </span>
            <x-ui.icon name="chevron-right" :size="20" class="shrink-0 text-ink-muted" />
        </button>

        @foreach ($bottom as $panel)
            @livewire($panel, ['token' => $token], key('member-'.$panel))
        @endforeach

        <p class="text-[13px] leading-snug text-ink-muted">{{ $c('phone_personal') }}</p>

        <footer class="flex items-center justify-between gap-3 border-t border-line pt-3 text-sm text-ink-muted">
            <span class="truncate font-bold text-ink">{{ $brand->name }}</span>
            @if ($brand->contactPhone !== '')
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $brand->contactPhone) }}" class="inline-flex min-h-11 items-center gap-1.5 font-semibold"><x-ui.icon name="phone" :size="16" />{{ $brand->contactPhone }}</a>
            @endif
        </footer>
    @endif
</main>

@if ($card !== null)
    {{-- La carte en grand, pour le scan de l'accueil (QR code et code-barres). --}}
    <div id="card-big" role="dialog" aria-modal="true" aria-labelledby="card-name" x-cloak x-show="big" x-transition.opacity.duration.150ms
         class="fixed inset-0 z-50 overflow-y-auto bg-[#141413] text-[#f4f2ec]">
        <div class="mx-auto grid max-w-md gap-4 px-4 pt-[max(16px,env(safe-area-inset-top))] pb-[max(24px,env(safe-area-inset-bottom))]" x-trap.noscroll="big">
            <div class="flex items-center justify-between gap-3">
                <span class="text-[13px] font-semibold text-[#b9b5ab]">{{ $c('phone_title') }}</span>
                <button type="button" x-on:click="big = false" class="ng-press grid size-11 place-items-center rounded-full bg-white/10" aria-label="{{ $c('phone_close') }}"><x-ui.icon name="x" :size="20" /></button>
            </div>
            <section class="overflow-hidden rounded-[18px] bg-[#fff] text-[#1d1d1b] shadow-[0_24px_48px_-24px_rgba(0,0,0,.8)]">
                <div class="relative h-16 overflow-hidden px-5" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">
                    <span aria-hidden="true" class="absolute -top-4 right-24 h-28 w-6 -skew-x-12 opacity-90" style="background: {{ $card->stripe }}"></span>
                    <span class="relative flex h-full items-center justify-end text-xs font-extrabold tracking-[0.1em] uppercase">{{ $card->convention === null ? $c('kind_member') : $c('kind_convention') }}</span>
                </div>
                <div class="grid gap-1 px-5 pt-4 pb-5">
                    <h2 id="card-name" class="text-[28px] leading-[1.05] font-extrabold break-words ng-condensed">{{ $card->name }}</h2>
                    <p class="text-lg font-bold tracking-[0.06em]">{{ $card->code }}</p>
                    <p class="text-sm text-[#5d5a53]">{{ $c('since', ['date' => $card->since]) }}</p>
                    @if ($card->convention !== null)
                        <p class="mt-1 w-fit max-w-full truncate rounded-sm px-2.5 py-1 text-xs font-extrabold tracking-[0.06em] uppercase" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">{{ $card->convention }}</p>
                    @endif
                </div>
                <div class="grid justify-items-center gap-4 border-t border-dashed border-[#d6d2c9] px-5 pt-5 pb-6">
                    <div data-ng-qr="{{ $url }}" role="img" aria-label="{{ $c('qr') }}" class="aspect-square w-full max-w-[260px] [&>svg]:size-full"></div>
                    <p data-ng-live-left="{{ $c('phone_live_left') }}" data-ng-live-reload="{{ $c('phone_live_reload') }}" aria-live="off" class="-mt-2 text-sm text-[#5d5a53] tabular-nums"></p>
                </div>
            </section>
            <ul class="grid gap-2 text-[15px]">
                <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="scan-line" :size="20" class="mt-0.5 shrink-0 text-brand" />{{ $c('phone_show') }}</li>
                <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="sun" :size="20" class="mt-0.5 shrink-0 text-brand" />{{ $c('phone_bright') }}</li>
                <li class="flex items-start gap-3 rounded-md bg-[#22221f] px-4 py-3"><x-ui.icon name="smartphone" :size="20" class="mt-0.5 shrink-0 text-brand" />{{ $c('phone_offline') }}</li>
            </ul>
        </div>
    </div>
    @livewireScripts
@endif
</body>
</html>
