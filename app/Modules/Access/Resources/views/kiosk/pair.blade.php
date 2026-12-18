{{-- Appairer une tablette comme borne : le code est dans Réglages › Accès › Points d'accès. --}}
@php
    $k = fn (string $key, array $replace = []): string => __('access::access.kiosk.'.$key, $replace);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $k('pair.title') }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-dvh place-items-center bg-[#1d1d1b] p-6 font-sans text-[#f4f2ec] antialiased">
<form method="post" action="{{ route('access.kiosk.pair.store') }}" class="grid w-full max-w-md gap-5 rounded-[24px] bg-[#22221f] p-8">
    @csrf
    <h1 class="text-[34px] leading-none font-extrabold ng-condensed">{{ $k('pair.title') }}</h1>
    <p class="text-[16px] text-[#d9d5cb]">{{ $k('pair.line') }}</p>
    <label for="kiosk-code" class="grid gap-2">
        <span class="text-[15px] font-bold">{{ $k('pair.code') }}</span>
        <input id="kiosk-code" name="code" value="{{ old('code') }}" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="12" required
               class="h-16 rounded-md border-2 border-white/20 bg-black/30 px-4 text-[28px] font-bold tracking-[0.2em] uppercase focus:border-brand focus:outline-none">
    </label>
    @error('code')
        <p role="alert" class="rounded-sm bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger">{{ $message }}</p>
    @enderror
    <button type="submit" class="ng-press h-14 rounded-md bg-brand text-[18px] font-extrabold text-ink">{{ $k('pair.submit') }}</button>
</form>
</body>
</html>
