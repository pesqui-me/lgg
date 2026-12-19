<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="night">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0e0e0d">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    @inject('siteTexts', 'App\Modules\Site\Queries\SiteTexts')
    @inject('siteImages', 'App\Modules\Site\Queries\SiteImages')
    <meta name="description" content="{{ $siteTexts->get('hero_subtitle') }}">
    @php($share = $siteImages->get(\App\Modules\Site\Enums\ImageSlot::Share) ?? $siteImages->get(\App\Modules\Site\Enums\ImageSlot::Hero))
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand->name }}">
    <meta property="og:title" content="{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}">
    <meta property="og:description" content="{{ $siteTexts->get('hero_subtitle') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($share)
        <meta property="og:image" content="{{ url($share->url()) }}">
        <meta name="twitter:card" content="summary_large_image">
    @endif
    {{-- Vitesse : la police et l'image du haut partent tout de suite ; aucun script sur les pages sans formulaire. --}}
    @if ($font = \Illuminate\Support\Facades\Vite::asset('resources/fonts/archivo-latin.woff2'))
        <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
    @endif
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-ground font-sans text-ink antialiased">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-sm focus:bg-surface focus:px-4 focus:py-2">{{ __('ui.skip_to_content') }}</a>
    @php($logo = $brand->logoOnDark())
    @php($links = [[route('home').'#clubs', __('site::site.nav.clubs')], [route('home').'#offres', __('site::site.nav.offers')], ['#contact', __('site::site.nav.contact')]])
    <header class="sticky top-0 z-40 border-b border-line bg-ground/90 backdrop-blur">
        <div class="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:h-16 sm:px-6">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center text-xl font-black italic uppercase tracking-tight ng-condensed">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $brand->name }}" class="h-7 max-w-[10rem] object-contain sm:h-8">
                @else
                    <span class="truncate">{{ $brand->name }}</span>
                @endif
            </a>
            <nav aria-label="{{ __('site::site.nav.label') }}" class="ms-6 hidden items-center gap-6 text-[15px] font-semibold md:flex">
                @foreach ($links as [$href, $label])
                    <a href="{{ $href }}" class="hover:text-brand">{{ $label }}</a>
                @endforeach
            </nav>
            <form method="GET" action="{{ url()->current() }}" class="ms-auto">
                <label for="site-lang" class="sr-only">{{ __('site::site.nav.language') }}</label>
                <select id="site-lang" name="lang" onchange="this.form.submit()" class="h-10 rounded-sm border border-transparent bg-transparent px-1 text-sm font-bold hover:border-line-control">
                    @foreach ((array) config('app.supported_locales', ['fr']) as $code)
                        <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ strtoupper($code) }}</option>
                    @endforeach
                </select>
            </form>
            {{-- Menu du téléphone sans script : un simple « details » qui s'ouvre et se ferme. --}}
            <details class="group md:hidden">
                <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-sm hover:bg-surface [&::-webkit-details-marker]:hidden" aria-label="{{ __('ui.menu') }}">
                    <svg class="size-6 group-open:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    <svg class="hidden size-6 group-open:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </summary>
                <nav aria-label="{{ __('site::site.nav.label') }}" class="absolute inset-x-0 top-full grid gap-1 border-b border-line bg-ground px-4 py-3 text-lg font-semibold shadow-lg">
                    @foreach ($links as [$href, $label])
                        <a href="{{ $href }}" onclick="this.closest('details').open = false" class="rounded-sm px-2 py-3 hover:bg-surface">{{ $label }}</a>
                    @endforeach
                </nav>
            </details>
        </div>
    </header>

    <main id="contenu">
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <footer id="contact" class="mt-24 scroll-mt-20 border-t border-line pb-24 sm:pb-0">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 sm:px-6">
            <div>
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $brand->name }}" loading="lazy" class="h-8 max-w-[10rem] object-contain">
                @else
                    <p class="text-2xl font-black italic uppercase ng-condensed">{{ $brand->name }}</p>
                @endif
                <p class="mt-3 text-ink-muted">{{ __('site::site.footer.tagline') }}</p>
            </div>
            <div class="grid content-start gap-2 sm:justify-end">
                @if ($brand->contactPhone || $brand->contactEmail || $siteWhatsapp !== [])
                    <p class="font-semibold">{{ __('site::site.nav.contact') }}</p>
                @endif
                @if ($brand->contactPhone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $brand->contactPhone) }}" class="text-ink-muted hover:text-brand">{{ $brand->contactPhone }}</a>
                @endif
                @if ($brand->contactEmail)
                    <a href="mailto:{{ $brand->contactEmail }}" class="text-ink-muted hover:text-brand">{{ $brand->contactEmail }}</a>
                @endif
                @foreach ($siteWhatsapp as $wa)
                    <a href="{{ $wa->url }}" target="_blank" rel="noopener" class="text-ink-muted hover:text-brand">{{ __('site::site.whatsapp.footer', ['club' => $wa->club]) }}</a>
                @endforeach
            </div>
        </div>
        <p class="border-t border-line px-4 py-4 text-center text-xs text-ink-muted">© {{ now()->year }} {{ $brand->name }} · {{ __('site::site.footer.powered') }}</p>
    </footer>

    {{-- WhatsApp : un club, le bouton ouvre la conversation ; plusieurs, on choisit d'abord le club. --}}
    @if ($siteWhatsapp !== [])
        @php($waIcon = '<svg class="size-6 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.8-1.2.2-.6.2-1.1.1-1.2l-.4-.3Z"/></svg>')
        @php($waClass = 'fixed right-4 z-30 inline-flex h-14 items-center gap-2 rounded-full bg-[#25d366] ps-4 pe-5 text-[15px] font-extrabold text-[#0b2b17] shadow-[0_10px_24px_-8px_rgba(0,0,0,.6)] hover:bg-[#2fe074] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25d366] '.($siteWhatsappLift ? 'bottom-[calc(6.5rem+env(safe-area-inset-bottom))] lg:bottom-6' : 'bottom-[calc(1.25rem+env(safe-area-inset-bottom))] sm:bottom-6 sm:right-6'))
        @if (count($siteWhatsapp) === 1)
            <a href="{{ $siteWhatsapp[0]->url }}" target="_blank" rel="noopener" class="{{ $waClass }}" aria-label="{{ __('site::site.whatsapp.write_club', ['club' => $siteWhatsapp[0]->club]) }}">{!! $waIcon !!}<span>{{ __('site::site.whatsapp.button') }}</span></a>
        @else
            <button type="button" class="{{ $waClass }}" onclick="document.getElementById('ng-wa').showModal()" aria-haspopup="dialog">{!! $waIcon !!}<span>{{ __('site::site.whatsapp.button') }}</span></button>
            <dialog id="ng-wa" aria-labelledby="ng-wa-title" onclick="if (event.target === this) this.close()" class="m-0 mt-auto w-full max-w-none rounded-t-2xl bg-[#f6f5f2] p-0 text-[#1d1d1b] backdrop:bg-black/55 sm:m-auto sm:max-w-md sm:rounded-2xl">
                <div class="px-4 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 sm:px-6">
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p id="ng-wa-title" class="text-lg font-extrabold">{{ __('site::site.whatsapp.choose') }}</p>
                            <p class="mt-1 text-sm text-[#5d5a53]">{{ __('site::site.whatsapp.choose_hint') }}</p>
                        </div>
                        <form method="dialog"><button class="flex size-11 items-center justify-center rounded-full hover:bg-black/5" aria-label="{{ __('site::site.whatsapp.close') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></form>
                    </div>
                    <ul class="mt-4 grid gap-2">
                        @foreach ($siteWhatsapp as $wa)
                            <li>
                                <a href="{{ $wa->url }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-lg border border-[#d6d2c9] bg-white p-3 hover:border-[#25d366]">
                                    <span class="flex size-10 items-center justify-center rounded-full bg-[#25d366] text-[#0b2b17]">{!! $waIcon !!}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-bold">{{ $wa->club }}</span>
                                        <span class="block text-sm tabular-nums text-[#5d5a53]">{{ $wa->number }}</span>
                                    </span>
                                    <svg class="size-5 text-[#8b877e]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </dialog>
        @endif
    @endif
</body>
</html>
