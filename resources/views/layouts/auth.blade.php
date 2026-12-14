{{--
    Pages de connexion de l'équipe (direction A « Atelier ») : à gauche la vitrine de
    l'entreprise (image et citation réglées dans le Studio), à droite le formulaire.
    Sans image, le panneau reste sobre : fond sombre et trait de la marque.
--}}
@inject('showcase', \App\Modules\Site\Contracts\Showcase::class)
@php
    $image = $showcase->loginImage();
    $quote = $showcase->loginQuote(app()->getLocale());
    $locales = (array) config('app.supported_locales', ['fr']);
    $current = app()->getLocale();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $current) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @include('shell::partials.app-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-ground font-sans text-ink">
    <div class="flex min-h-dvh flex-wrap">
        {{-- $compact : la vitrine se fait petite quand elle passe au-dessus (tablette en portrait), pour garder le formulaire visible sans défiler. --}}
        <aside @class([
            'relative flex flex-[1_1_440px] flex-col justify-between gap-6 overflow-hidden bg-chrome p-6 text-on-chrome sm:p-10',
            'min-h-[232px] sm:min-h-[420px]' => ! isset($compact),
            'min-[960px]:min-h-[420px]' => isset($compact),
        ])>
            @if ($image)
                <img src="{{ $image->url() }}" srcset="{{ $image->srcset() }}" sizes="(min-width: 960px) 45vw, 100vw"
                     width="{{ $image->width }}" height="{{ $image->height }}" alt=""
                     class="absolute inset-0 size-full object-cover object-[50%_65%]">
                <div aria-hidden="true" class="absolute inset-0 bg-[linear-gradient(180deg,rgba(14,14,13,.75)_0%,rgba(14,14,13,.05)_32%,rgba(14,14,13,.2)_58%,rgba(14,14,13,.94)_100%)]"></div>
            @else
                {{-- Sans image : deux traits de la marque en fond, discrets. --}}
                <span aria-hidden="true" class="ng-trait absolute -right-24 top-0 h-full w-56 bg-brand/10"></span>
                <span aria-hidden="true" class="ng-trait absolute right-28 top-0 h-full w-6 bg-brand/20"></span>
            @endif

            <div class="relative flex flex-wrap items-center justify-between gap-4">
                <a href="{{ route('home') }}" class="ng-press inline-flex rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-on-chrome">
                    @if ($brand->logoUrl)
                        <span class="inline-flex items-center rounded-sm bg-white px-3 py-2">
                            <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-9 max-w-[11rem] object-contain">
                        </span>
                    @else
                        <span class="text-2xl font-black italic tracking-tight ng-condensed">{{ $brand->name }}</span>
                    @endif
                </a>
                {{ $asideBadge ?? '' }}
            </div>

            @isset($aside)
                {{ $aside }}
            @else
            <figure class="relative flex max-w-[460px] flex-col gap-4 sm:gap-5">
                <span aria-hidden="true" class="ng-trait block h-1.5 w-14 bg-brand"></span>
                <blockquote class="text-[22px] font-extrabold leading-[1.05] tracking-[-0.01em] ng-condensed sm:text-[34px]">
                    {{ __('identity::auth.login.quote', ['quote' => $quote]) }}
                </blockquote>
            </figure>
            @endisset
        </aside>

        <main class="flex min-w-0 flex-[999_1_520px] flex-col px-5 py-4 sm:px-10 sm:py-5">
            <div class="flex min-h-11 items-center justify-between gap-3">
                <div>{{ $top ?? '' }}</div>

                <div class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true"
                            aria-label="{{ __('identity::auth.login.language') }} : {{ __('ui.locales.'.$current) }}"
                            class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line bg-surface px-3 text-sm font-semibold hover:bg-surface-sunken">
                        <x-ui.icon name="globe" :size="18" />
                        {{ __('ui.locales.'.$current) }}
                        <x-ui.icon name="chevron-down" :size="16" />
                    </button>
                    <ul x-cloak x-show="open" x-transition.opacity.duration.100ms
                        class="absolute right-0 top-12 z-10 grid min-w-44 gap-0.5 rounded-sm border border-line bg-surface p-1 shadow-[var(--ng-shadow-float)]">
                        @foreach ($locales as $code)
                            <li>
                                <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}"
                                   @if ($code === $current) aria-current="true" @endif
                                   class="flex h-11 items-center justify-between gap-3 rounded-xs px-3 text-[15px] hover:bg-surface-sunken aria-[current]:font-semibold">
                                    {{ __('ui.locales.'.$code) }}
                                    @if ($code === $current)
                                        <x-ui.icon name="check" :size="16" class="text-brand-ink" />
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="flex flex-1 items-center justify-center py-6">
                <div class="w-full max-w-[400px]">
                    {{ $slot }}
                </div>
            </div>

            <p class="text-center text-[13px] text-ink-muted">{{ __('identity::auth.login.powered') }}</p>
        </main>
    </div>
    @livewireScripts
</body>
</html>
