<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-ground font-sans text-ink">
    <main class="mx-auto grid min-h-dvh max-w-md content-center gap-8 px-4 py-12">
        @if ($brand->logoUrl)
            <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="mx-auto h-14 max-w-[14rem] object-contain">
        @else
            <p class="text-center text-2xl font-black italic tracking-tight ng-condensed">{{ $brand->name }}</p>
        @endif
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
