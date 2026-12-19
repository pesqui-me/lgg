@extends('site::layout')

@section('content')
    @inject('images', 'App\Modules\Site\Queries\SiteImages')
    @php
        use App\Modules\Site\Enums\ImageSlot;
        $hero = $images->get(ImageSlot::Hero);
        $heroMobile = $images->get(ImageSlot::HeroMobile);
        $about = $images->get(ImageSlot::About);
    @endphp
    {{-- Accueil : promesse, clubs, offres, à propos. --}}
    {{-- Le haut de page tient sur un écran de téléphone : la promesse et un seul bouton principal. --}}
    <section class="relative overflow-hidden border-b border-line">
        @if ($hero || $heroMobile)
            {{-- Image décorative : le titre porte le sens. Un dégradé garde le texte lisible. --}}
            <picture>
                @if ($heroMobile)
                    <source media="(max-width: 639px)" srcset="{{ $heroMobile->srcset() }}" sizes="100vw">
                @endif
                <img src="{{ ($hero ?? $heroMobile)->url() }}" srcset="{{ ($hero ?? $heroMobile)->srcset() }}" sizes="100vw" alt="" fetchpriority="high" decoding="async" class="absolute inset-0 h-full w-full object-cover object-[60%_30%]">
            </picture>
            <div aria-hidden="true" class="absolute inset-0 bg-[linear-gradient(180deg,rgb(14_14_13/.05)_20%,rgb(14_14_13/.92)_72%,#0e0e0d)] sm:bg-gradient-to-r sm:from-ground sm:via-ground/75 sm:to-transparent"></div>
        @else
            <div aria-hidden="true" class="pointer-events-none absolute -right-24 top-0 h-full w-2/3 -skew-x-12 bg-brand/10"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -right-8 top-0 h-full w-3 -skew-x-12 bg-brand"></div>
        @endif
        <div class="relative mx-auto grid min-h-[min(36rem,82dvh)] max-w-6xl content-end gap-4 px-4 pb-6 pt-24 sm:min-h-[70dvh] sm:content-center sm:px-6 sm:py-20">
            @if ($clubs !== [])
                <p class="text-xs font-extrabold uppercase tracking-[.12em] text-brand">{{ collect($clubs)->map(fn ($c) => $c->city ?: $c->name)->unique()->implode(' · ') }}</p>
            @endif
            <h1 class="max-w-3xl text-[44px] font-black uppercase italic leading-[0.95] tracking-tight ng-condensed sm:text-7xl">{{ $texts->get('hero_title') }}</h1>
            <p class="max-w-xl text-base text-ink-muted sm:text-xl">{{ $texts->get('hero_subtitle') }}</p>
            <div class="mt-2 grid gap-3 sm:flex sm:flex-wrap">
                <a href="{{ $mainButton->url }}" class="inline-flex h-14 items-center justify-center gap-2 rounded-md bg-brand px-6 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                    {{ $mainButton->label }}
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </a>
                <a href="#clubs" class="hidden h-14 items-center rounded-md border border-line-control px-6 text-base font-bold hover:border-brand hover:text-brand sm:inline-flex">{{ __('site::site.home.cta_clubs') }}</a>
            </div>
        </div>
    </section>

    <section id="clubs" class="mx-auto max-w-6xl scroll-mt-20 px-4 pt-20 sm:px-6">
        <h2 class="text-3xl font-black uppercase italic ng-condensed sm:text-4xl">{{ __('site::site.home.clubs_title') }}</h2>
        @if ($clubs === [])
            <p class="mt-4 text-ink-muted">{{ __('site::site.home.no_club') }}</p>
        @else
            <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($clubs as $club)
                    <li>
                        @php($cover = $images->get(ImageSlot::Club, $club->id))
                        <a href="{{ route('site.club', strtolower($club->code)) }}" class="group grid h-full content-start gap-2 overflow-hidden rounded-md border border-line bg-surface hover:border-brand {{ $cover ? '' : 'p-6' }}">
                            @if ($cover)
                                <img src="{{ $cover->smallest() }}" srcset="{{ $cover->srcset() }}" sizes="(min-width: 1024px) 360px, (min-width: 640px) 50vw, 100vw" alt="" loading="lazy" class="aspect-[3/2] w-full object-cover transition duration-300 group-hover:scale-[1.03]">
                                <span class="grid gap-2 px-6 pb-6 pt-2">
                            @endif
                            <span class="text-2xl font-black uppercase italic ng-condensed group-hover:text-brand">{{ $club->name }}</span>
                            @if ($pages[$club->id]->landmark !== '')
                                <span class="flex items-start gap-1.5 text-ink-muted"><x-ui.icon name="map-pin" :size="16" class="mt-1 text-brand" />{{ $pages[$club->id]->landmark }}</span>
                            @elseif ($club->city || $club->address)
                                <span class="text-ink-muted">{{ collect([$club->address, $club->city])->filter()->implode(', ') }}</span>
                            @endif
                            @php($now = $statuses[$club->id])
                            <span class="flex items-center gap-1.5 text-sm">
                                <span aria-hidden="true" class="size-2 rounded-full {{ $now->open ? 'bg-[#3fbf7a]' : 'bg-[#8b877e]' }}"></span>
                                <b class="{{ $now->open ? 'text-[#8fe0b3]' : '' }}">{{ $now->open ? __('site::site.club_page.open') : __('site::site.club_page.closed_now') }}</b>
                                <span class="text-ink-muted">· {{ \App\Modules\Site\Support\ClubClock::status($now, $locale) }}</span>
                            </span>
                            <span class="mt-2 text-sm font-bold uppercase tracking-wide text-brand">{{ __('site::site.home.see_club') }} →</span>
                            @if ($cover)
                                </span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section id="offres" class="mx-auto max-w-6xl scroll-mt-20 px-4 pt-20 sm:px-6">
        <h2 class="text-3xl font-black uppercase italic ng-condensed sm:text-4xl">{{ __('site::site.home.offers_title') }}</h2>
        @if ($featured === [])
            <p class="mt-4 text-ink-muted">{{ __('site::site.home.no_offer') }}</p>
        @else
            <p class="mt-2 text-ink-muted">{{ __('site::site.home.offers_from', ['club' => $featuredClub?->name]) }}</p>
            @include('site::partials.offers', ['offers' => $featured, 'club' => $featuredClub, 'canBuy' => false])
            <a href="{{ route('site.club', strtolower($featuredClub->code)) }}" class="mt-6 inline-block font-bold uppercase tracking-wide text-brand hover:underline">{{ __('site::site.home.all_offers') }} →</a>
        @endif
    </section>

    <section class="mx-auto max-w-6xl px-4 pt-20 sm:px-6">
        <div class="grid overflow-hidden rounded-md border border-line bg-surface {{ $about ? 'md:grid-cols-2' : '' }}">
            @if ($about)
                <img src="{{ $about->smallest() }}" srcset="{{ $about->srcset() }}" sizes="(min-width: 768px) 560px, 100vw" alt="" loading="lazy" class="aspect-[4/3] h-full w-full object-cover">
            @endif
            <div class="p-6 sm:p-10">
                <h2 class="text-3xl font-black uppercase italic ng-condensed">{{ __('site::site.home.about_title', ['brand' => $brand->name]) }}</h2>
                <p class="mt-4 max-w-3xl whitespace-pre-line text-lg text-ink-muted">{{ $texts->get('about') }}</p>
            </div>
        </div>
    </section>
@endsection
