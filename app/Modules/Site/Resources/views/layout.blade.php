<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="night">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    <meta name="description" content="{{ app(\App\Modules\Site\Queries\SiteTexts::class)->get('hero_subtitle') }}">
    @php($share = app(\App\Modules\Site\Queries\SiteImages::class)->get(\App\Modules\Site\Enums\ImageSlot::Share) ?? app(\App\Modules\Site\Queries\SiteImages::class)->get(\App\Modules\Site\Enums\ImageSlot::Hero))
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand->name }}">
    <meta property="og:title" content="{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}">
    <meta property="og:description" content="{{ app(\App\Modules\Site\Queries\SiteTexts::class)->get('hero_subtitle') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($share)
        <meta property="og:image" content="{{ url($share->url()) }}">
        <meta name="twitter:card" content="summary_large_image">
    @endif
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-ground font-sans text-ink antialiased">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-sm focus:bg-surface focus:px-4 focus:py-2">{{ __('ui.skip_to_content') }}</a>
    <header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-line bg-ground/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center text-xl font-black italic uppercase tracking-tight ng-condensed">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-9 max-w-[10rem] object-contain">
                @else
                    <span class="truncate">{{ $brand->name }}</span>
                @endif
            </a>
            <nav aria-label="{{ __('site::site.nav.label') }}" class="hidden items-center gap-6 text-[15px] font-semibold md:flex">
                <a href="{{ route('home') }}#clubs" class="hover:text-brand">{{ __('site::site.nav.clubs') }}</a>
                <a href="{{ route('home') }}#offres" class="hover:text-brand">{{ __('site::site.nav.offers') }}</a>
                <a href="{{ route('home') }}#contact" class="hover:text-brand">{{ __('site::site.nav.contact') }}</a>
            </nav>
            <div class="flex items-center gap-2">
                <form method="GET" action="{{ url()->current() }}">
                    <label for="site-lang" class="sr-only">{{ __('site::site.nav.language') }}</label>
                    <select id="site-lang" name="lang" onchange="this.form.submit()" class="h-9 rounded-sm border border-line-control bg-surface px-2 text-sm">
                        @foreach ((array) config('app.supported_locales', ['fr']) as $code)
                            <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ strtoupper($code) }}</option>
                        @endforeach
                    </select>
                </form>
                <button type="button" class="rounded-sm p-2 md:hidden" x-on:click="open = !open" :aria-expanded="open" aria-controls="site-menu" aria-label="{{ __('ui.menu') }}">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>
        <nav id="site-menu" x-show="open" x-cloak class="grid gap-1 border-t border-line px-4 py-3 text-base font-semibold md:hidden">
            <a href="{{ route('home') }}#clubs" class="rounded-sm px-2 py-2 hover:bg-surface">{{ __('site::site.nav.clubs') }}</a>
            <a href="{{ route('home') }}#offres" class="rounded-sm px-2 py-2 hover:bg-surface">{{ __('site::site.nav.offers') }}</a>
            <a href="{{ route('home') }}#contact" class="rounded-sm px-2 py-2 hover:bg-surface">{{ __('site::site.nav.contact') }}</a>
        </nav>
    </header>

    <main id="contenu">
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <footer id="contact" class="mt-24 border-t border-line">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 sm:px-6">
            <div>
                <p class="text-2xl font-black italic uppercase ng-condensed">{{ $brand->name }}</p>
                <p class="mt-2 text-ink-muted">{{ __('site::site.footer.tagline') }}</p>
            </div>
            <div class="grid content-start gap-2 sm:justify-end">
                @if ($brand->contactPhone || $brand->contactEmail)
                    <p class="font-semibold">{{ __('site::site.nav.contact') }}</p>
                @endif
                @if ($brand->contactPhone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $brand->contactPhone) }}" class="text-ink-muted hover:text-brand">{{ $brand->contactPhone }}</a>
                @endif
                @if ($brand->contactEmail)
                    <a href="mailto:{{ $brand->contactEmail }}" class="text-ink-muted hover:text-brand">{{ $brand->contactEmail }}</a>
                @endif
            </div>
        </div>
        <p class="border-t border-line px-4 py-4 text-center text-xs text-ink-muted">© {{ now()->year }} {{ $brand->name }} · {{ __('site::site.footer.powered') }}</p>
    </footer>
    @livewireScripts
</body>
</html>
