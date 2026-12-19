@extends('site::layout', ['title' => $club->name])

@section('content')
    @inject('images', 'App\Modules\Site\Queries\SiteImages')
    @php($cover = $images->get(\App\Modules\Site\Enums\ImageSlot::Club, $club->id))
    <section class="relative overflow-hidden border-b border-line">
        @if ($cover)
            <img src="{{ $cover->url() }}" srcset="{{ $cover->srcset() }}" sizes="100vw" alt="" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover">
            <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-t from-ground via-ground/75 to-ground/25"></div>
        @endif
        <div class="relative mx-auto grid max-w-6xl gap-3 px-4 sm:px-6 {{ $cover ? 'pb-14 pt-40 sm:pt-56' : 'py-14' }}">
            <a href="{{ route('home') }}#clubs" class="text-sm font-semibold text-ink-muted hover:text-brand">← {{ __('site::site.nav.clubs') }}</a>
            <h1 class="text-5xl font-black uppercase italic ng-condensed sm:text-6xl">{{ $club->name }}</h1>
            <div class="flex flex-wrap gap-x-6 gap-y-1 text-ink-muted">
                @if ($club->address || $club->city)
                    <span>{{ collect([$club->address, $club->city])->filter()->implode(', ') }}</span>
                @endif
                @if ($club->phone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $club->phone) }}" class="hover:text-brand">{{ $club->phone }}</a>
                @endif
            </div>
            <a href="{{ $mainButton->url }}" class="mt-3 inline-flex h-14 w-full items-center justify-center gap-2 rounded-md bg-brand px-6 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong sm:w-fit">
                {{ $mainButton->label }}
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
            </a>
        </div>
    </section>

    <section id="offres" class="mx-auto max-w-6xl scroll-mt-20 px-4 pt-14 sm:px-6">
        <h2 class="text-3xl font-black uppercase italic ng-condensed">{{ __('site::site.club.offers_title') }}</h2>
        @if ($offers === [])
            <p class="mt-4 text-ink-muted">{{ __('site::site.home.no_offer') }}</p>
        @else
            @unless ($canBuy)
                <p class="mt-2 text-ink-muted">{{ __('site::site.club.buy_at_desk') }}</p>
            @endunless
            @include('site::partials.offers', ['offers' => $offers, 'club' => $club, 'canBuy' => $canBuy])
        @endif
    </section>
@endsection
