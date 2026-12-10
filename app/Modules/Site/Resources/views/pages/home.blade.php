@extends('site::layout')

@section('content')
    @php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
    {{-- Accueil : promesse, clubs, offres, à propos. --}}
    <section class="relative overflow-hidden border-b border-line">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 top-0 h-full w-2/3 -skew-x-12 bg-brand/10"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -right-8 top-0 h-full w-3 -skew-x-12 bg-brand"></div>
        <div class="relative mx-auto grid min-h-[70dvh] max-w-6xl content-center gap-6 px-4 py-20 sm:px-6">
            <h1 class="max-w-3xl text-5xl font-black uppercase italic leading-[0.95] tracking-tight ng-condensed sm:text-7xl">{{ $texts->get('hero_title') }}</h1>
            <p class="max-w-xl text-lg text-ink-muted sm:text-xl">{{ $texts->get('hero_subtitle') }}</p>
            <div class="flex flex-wrap gap-3">
                <a href="#offres" class="inline-flex h-12 items-center rounded-sm bg-brand px-6 text-base font-bold uppercase tracking-wide text-on-brand hover:bg-brand-strong">{{ __('site::site.home.cta_offers') }}</a>
                <a href="#clubs" class="inline-flex h-12 items-center rounded-sm border border-line-control px-6 text-base font-bold uppercase tracking-wide hover:border-brand hover:text-brand">{{ __('site::site.home.cta_clubs') }}</a>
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
                        <a href="{{ route('site.club', strtolower($club->code)) }}" class="group grid h-full gap-2 rounded-md border border-line bg-surface p-6 hover:border-brand">
                            <span class="text-2xl font-black uppercase italic ng-condensed group-hover:text-brand">{{ $club->name }}</span>
                            @if ($club->city || $club->address)
                                <span class="text-ink-muted">{{ collect([$club->address, $club->city])->filter()->implode(', ') }}</span>
                            @endif
                            <span class="mt-2 text-sm font-bold uppercase tracking-wide text-brand">{{ __('site::site.home.see_club') }} →</span>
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
        <div class="rounded-md border border-line bg-surface p-6 sm:p-10">
            <h2 class="text-3xl font-black uppercase italic ng-condensed">{{ __('site::site.home.about_title', ['brand' => $brand->name]) }}</h2>
            <p class="mt-4 max-w-3xl whitespace-pre-line text-lg text-ink-muted">{{ $texts->get('about') }}</p>
        </div>
    </section>
@endsection
