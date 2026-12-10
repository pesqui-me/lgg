<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh grid place-items-center bg-neutral-950 text-neutral-100 antialiased">
    <main class="text-center px-6">
        <h1 class="text-4xl font-black italic tracking-tight">{{ $brand->name }}</h1>
        <p class="mt-2 text-neutral-400">{{ __('app.tagline') }}</p>
        <p class="mt-8">{{ __('app.coming_soon') }}</p>
    </main>
    <footer class="fixed bottom-4 text-xs text-neutral-500">{{ __('app.version', ['version' => $version]) }}</footer>
</body>
</html>
