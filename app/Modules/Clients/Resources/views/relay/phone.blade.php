{{--
    Page ouverte sur le téléphone d'un collègue par le QR code du poste : sans compte, pour une
    seule photo, valable 10 minutes. Le script est resources/js/relay.js.
--}}
@php
    $r = fn (string $key, array $replace = []): string => __('clients::clients.relay.'.$key, $replace);
    $view = match ($state) {
        \App\Modules\Clients\Enums\RelayState::Waiting => 'camera',
        \App\Modules\Clients\Enums\RelayState::Expired => 'expired',
        default => 'used',
    };
    $texts = collect(['expires_min', 'expires_sec', 'light_ok', 'light_dark', 'light_bright', 'blurry', 'good_title', 'good_body',
        'dark_title', 'dark_body', 'bright_title', 'bright_body', 'blurry_title', 'blurry_body', 'send', 'send_anyway',
        'failed_send', 'failed_small', 'failed_unreadable'])->mapWithKeys(fn (string $k): array => [$k => $r($k)])->all();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#141413">
    <title>{{ $r('page_title') }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/relay.js'])
</head>
<body class="min-h-dvh bg-[#141413] font-sans text-[#f4f2ec] antialiased">
<main id="relay" data-view="{{ $view }}" data-send-url="{{ $sendUrl }}" data-csrf="{{ csrf_token() }}"
      data-seconds="{{ $relay?->secondsLeft() ?? 0 }}" data-max-side="{{ $maxSide }}" data-min-side="{{ $minSide }}"
      class="mx-auto flex h-dvh max-w-md flex-col gap-3 overflow-y-auto px-4 pb-[max(20px,env(safe-area-inset-bottom))] pt-[max(16px,env(safe-area-inset-top))]">

    <header class="flex shrink-0 items-center justify-between gap-3">
        @if ($brand->logoUrl)
            <span class="inline-flex h-10 items-center rounded-full bg-white px-3"><img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-7 max-w-[9rem] object-contain"></span>
        @else
            <span class="text-xl font-black italic tracking-tight ng-condensed">{{ $brand->name }}</span>
        @endif
        <span data-show="camera check sending" data-countdown @if ($view !== 'camera') hidden @endif class="inline-flex h-8 items-center gap-1.5 rounded-full bg-white/10 px-3 text-[13px] font-bold">
            <x-ui.icon name="clock" :size="15" /><span data-countdown-text></span>
        </span>
    </header>

    @if ($relay)
        <section data-show="camera check sending" class="grid shrink-0 gap-0.5">
            @if ($relay->client_label !== '')
                <p class="text-sm text-white/70">{{ $r('for') }}</p>
                <h1 class="text-[30px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $relay->client_label }}</h1>
            @else
                <h1 class="text-[30px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $r('for_new') }}</h1>
            @endif
            @if ($relay->staff_label !== '')
                <p class="text-sm text-white/70">{{ $r('requested_by', ['name' => $relay->staff_label]) }}</p>
            @endif
        </section>

        {{-- Caméra en direct --}}
        <div data-show="camera" class="relative min-h-[260px] flex-1 overflow-hidden rounded-md bg-black">
            <video data-video playsinline muted autoplay class="absolute inset-0 size-full object-cover"></video>
            <svg viewBox="0 0 300 400" aria-hidden="true" class="pointer-events-none absolute inset-0 size-full"><ellipse cx="150" cy="180" rx="92" ry="122" fill="none" stroke="rgba(244,242,236,.85)" stroke-width="2.5" stroke-dasharray="9 7"/></svg>
            <span data-light class="absolute left-3 top-3 hidden h-8 items-center gap-1.5 rounded-full bg-black/60 px-3 text-[13px] font-bold">
                <span data-light-dot class="size-2 rounded-full bg-[#5fd08a]"></span><span data-light-text></span>
            </span>
            <p class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-4 pb-3 pt-8 text-center text-sm font-semibold">{{ $r('guide') }}</p>
            <div data-fallback hidden class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-[#1f1f1d] p-6 text-center">
                <x-ui.icon name="camera" :size="36" class="text-white/60" />
                <p class="text-[15px] font-semibold">{{ $r('fallback') }}</p>
                <label class="ng-press inline-flex h-12 cursor-pointer items-center gap-2 rounded-sm bg-brand px-5 text-[16px] font-extrabold text-on-brand">
                    <x-ui.icon name="camera" :size="20" />{{ $r('open_camera') }}
                    <input data-file type="file" accept="image/*" capture="environment" class="sr-only">
                </label>
            </div>
        </div>

        {{-- Photo prise, avant l'envoi --}}
        <div data-show="check sending" hidden class="relative min-h-[220px] flex-1 overflow-hidden rounded-md bg-black">
            <canvas data-shot class="absolute inset-0 size-full object-contain"></canvas>
            <div data-show="sending" hidden class="absolute inset-x-0 bottom-0 h-1.5 bg-white/15"><div data-progress class="h-full w-0 bg-brand transition-[width]"></div></div>
        </div>

        <div data-show="check" hidden data-verdict class="flex gap-3 rounded-sm p-3.5">
            <span data-verdict-icon class="mt-0.5 shrink-0"></span>
            <div>
                <p data-verdict-title class="font-extrabold"></p>
                <p data-verdict-body class="mt-0.5 text-sm opacity-80"></p>
            </div>
        </div>

        <p data-error hidden role="alert" class="rounded-sm bg-[#4a1f1c] px-3.5 py-3 text-sm font-semibold text-[#ffb4ab]"></p>

        <div class="grid shrink-0 gap-2.5">
            <div data-show="camera" class="flex items-center justify-center gap-6">
                <span class="size-12" aria-hidden="true"></span>
                <button type="button" data-shoot disabled class="ng-press flex size-[76px] items-center justify-center rounded-full border-4 border-white/90 disabled:opacity-40">
                    <span class="size-[58px] rounded-full bg-brand"></span><span class="sr-only">{{ $r('shoot') }}</span>
                </button>
                <button type="button" data-switch class="ng-press flex size-12 items-center justify-center rounded-full bg-white/10">
                    <x-ui.icon name="refresh-cw" :size="22" /><span class="sr-only">{{ $r('switch') }}</span>
                </button>
            </div>
            <button type="button" data-show="check" hidden data-send class="ng-press h-14 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand"></button>
            <button type="button" data-show="check" hidden data-retake class="ng-press h-12 rounded-sm border border-white/25 text-[16px] font-bold">{{ $r('retake') }}</button>
            <p data-show="sending" hidden role="status" class="flex h-14 items-center justify-center gap-2 text-[17px] font-extrabold">
                <x-ui.icon name="loader-circle" :size="22" class="animate-spin" />{{ $r('sending') }}
            </p>
        </div>
    @endif

    {{-- Fins de parcours --}}
    <section data-show="sent" @if ($view !== 'sent') hidden @endif class="my-auto grid justify-items-center gap-3 text-center">
        <span class="flex size-20 items-center justify-center rounded-full bg-[#1f6b43] text-white"><x-ui.icon name="check" :size="40" :stroke="2.5" /></span>
        <h1 class="text-[30px] font-extrabold ng-condensed">{{ $r('sent_title') }}</h1>
        <p class="max-w-xs text-[15px] text-white/80">{{ $r('sent_body') }}</p>
        <p class="max-w-xs text-sm text-white/60">{{ $r('sent_off') }}</p>
    </section>
    <section data-show="used" @if ($view !== 'used') hidden @endif class="my-auto grid justify-items-center gap-3 text-center">
        <span class="flex size-20 items-center justify-center rounded-full bg-white/10"><x-ui.icon name="circle-check" :size="40" /></span>
        <h1 class="text-[30px] font-extrabold ng-condensed">{{ $r('used_title') }}</h1>
        <p class="max-w-xs text-[15px] text-white/80">{{ $r('used_body') }}</p>
    </section>
    <section data-show="expired" @if ($view !== 'expired') hidden @endif class="my-auto grid justify-items-center gap-3 text-center">
        <span class="flex size-20 items-center justify-center rounded-full bg-white/10"><x-ui.icon name="clock" :size="40" /></span>
        <h1 class="text-[30px] font-extrabold ng-condensed">{{ $r('expired_title') }}</h1>
        <p class="max-w-xs text-[15px] text-white/80">{{ $r('expired_body') }}</p>
    </section>
</main>
<script type="application/json" id="relay-texts">@json($texts)</script>
</body>
</html>
