{{--
    La borne libre-service (tablette fixée à l'entrée, plein écran) : la caméra lit la carte ou le
    QR du téléphone, la douchette USB aussi ; le verdict s'affiche en grand 4 secondes, avec la
    photo et un son, puis la borne revient à l'accueil. Script : resources/js/kiosk.js.
--}}
@php
    $k = fn (string $key, array $replace = []): string => __('access::access.kiosk.'.$key, $replace);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1d1d1b">
    <title>{{ $point->name }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/kiosk.js'])
</head>
<body class="h-dvh overflow-hidden bg-[#1d1d1b] font-sans text-[#f4f2ec] antialiased select-none"
      data-ng-kiosk="{{ route('access.kiosk.pass') }}" data-timezone="{{ $timezone }}"
      data-offline="{{ $k('offline.title') }}" data-offline-line="{{ $k('offline.line') }}">
<div class="grid h-full grid-rows-[auto_1fr]">
    <header class="flex items-center gap-4 px-[clamp(16px,3vw,40px)] pt-[max(14px,env(safe-area-inset-top))] pb-3">
        @if ($brand->logoDarkUrl)
            <img src="{{ $brand->logoDarkUrl }}" alt="{{ $brand->name }}" class="h-8 max-w-[11rem] object-contain">
        @elseif ($brand->logoUrl)
            <span class="inline-flex h-10 items-center rounded-full bg-white px-3.5"><img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-7 max-w-[11rem] object-contain"></span>
        @else
            <span class="text-2xl font-black tracking-tight italic ng-condensed">{{ $brand->name }}</span>
        @endif
        <span class="truncate text-[17px] font-semibold text-[#b9b5ab]">{{ $branch }}</span>
        <span class="ms-auto text-[22px] font-bold tabular-nums" data-ng-clock></span>
        <span data-ng-net class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-[14px] font-bold">
            <span class="size-2.5 rounded-full bg-[#3ecf8e]" data-ng-net-dot></span><span data-ng-net-label data-on="{{ $k('online') }}" data-off="{{ $k('offline.badge') }}">{{ $k('online') }}</span>
        </span>
    </header>

    <main class="relative grid place-items-center overflow-hidden px-6 pb-[max(24px,env(safe-area-inset-bottom))]">
        {{-- Attente : la caméra et la consigne. --}}
        <section data-ng-idle class="grid w-full max-w-4xl grid-cols-1 items-center gap-8 md:grid-cols-[1fr_minmax(0,360px)]">
            <div class="grid gap-3">
                <h1 class="text-[clamp(40px,6vw,72px)] leading-[0.95] font-extrabold ng-condensed">{{ $k('idle.title') }}</h1>
                <p class="text-[clamp(18px,2.2vw,26px)] text-[#d9d5cb]">{{ $k('idle.line') }}</p>
                <p class="text-[16px] text-[#b9b5ab]">{{ $k('idle.help') }}</p>
            </div>
            <div class="relative aspect-square w-full overflow-hidden rounded-[28px] border-4 border-brand bg-black">
                <video data-ng-video playsinline muted class="size-full object-cover"></video>
                <p data-ng-camera-off hidden class="absolute inset-0 grid place-items-center p-6 text-center text-[17px] text-[#d9d5cb]">{{ $k('camera_off') }}</p>
            </div>
        </section>

        {{-- Verdict : plein écran, 4 secondes. --}}
        <section data-ng-verdict hidden aria-live="assertive" class="absolute inset-0 grid place-items-center px-8">
            <div class="flex w-full max-w-4xl flex-col items-center gap-8 md:flex-row">
                <div data-ng-photo-box class="aspect-square w-[min(260px,40vw)] shrink-0 overflow-hidden rounded-full border-[6px] border-white/80 bg-white/15">
                    <img data-ng-photo alt="" class="size-full object-cover">
                </div>
                <div class="grid min-w-0 flex-1 gap-2">
                    <p data-ng-kicker class="text-[clamp(22px,3vw,34px)] font-extrabold tracking-wide uppercase opacity-90"></p>
                    <p data-ng-title class="text-[clamp(48px,8vw,96px)] leading-[0.95] font-extrabold break-words ng-condensed"></p>
                    <p data-ng-line class="text-[clamp(20px,2.6vw,32px)] leading-snug"></p>
                    <p data-ng-extra hidden class="mt-2 w-fit rounded-full bg-black/20 px-4 py-2 text-[clamp(16px,2vw,22px)] font-bold"></p>
                </div>
            </div>
        </section>
    </main>
</div>
</body>
</html>
