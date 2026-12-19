@extends('site::layout', ['title' => $club->name])

@php
    use App\Modules\Site\Support\ClubClock;
    use App\Support\Access\RoomCrowd;
    $place = collect([$club->address, $club->city])->filter()->implode(', ');
    $tone = ['calm' => 'bg-[#3fbf7a]', 'usual' => 'bg-brand', 'busy' => 'bg-[#e5484d]'];
@endphp

@section('content')
    {{-- Galerie : défilement au doigt, sans script. La première photo est l'image du club. --}}
    <section aria-label="{{ __('site::site.club_page.photos') }}" class="relative bg-black">
        @if ($photos !== [])
            <div class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach ($photos as $i => $photo)
                    <img src="{{ $i === 0 ? $photo->url() : $photo->smallest() }}" srcset="{{ $photo->srcset() }}" sizes="(min-width: 1024px) 50vw, 100vw" alt="" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async" class="aspect-[3/2] w-full shrink-0 snap-center object-cover sm:max-h-[28rem] lg:w-1/2">
                @endforeach
            </div>
            @if (count($photos) > 1)
                <span class="pointer-events-none absolute right-3 top-3 rounded-full bg-black/60 px-2.5 py-1 text-xs font-bold text-white lg:hidden">{{ __('site::site.club_page.swipe', ['count' => count($photos)]) }}</span>
            @endif
        @endif
    </section>

    <div class="mx-auto grid max-w-6xl gap-10 px-4 pb-28 pt-6 sm:px-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:pb-10">
        <div class="grid min-w-0 content-start gap-10">
            <section class="grid gap-4">
                <a href="{{ route('home') }}#clubs" class="w-fit text-sm font-semibold text-ink-muted hover:text-brand">← {{ __('site::site.nav.clubs') }}</a>
                <h1 class="text-[40px] font-black uppercase italic leading-[0.95] ng-condensed sm:text-6xl">{{ $club->name }}</h1>
                <p class="flex items-center gap-2 text-[15px]">
                    <span aria-hidden="true" class="size-2.5 rounded-full {{ $status->open ? 'bg-[#3fbf7a]' : 'bg-[#8b877e]' }}"></span>
                    <b class="{{ $status->open ? 'text-[#8fe0b3]' : 'text-ink' }}">{{ $status->open ? __('site::site.club_page.open') : __('site::site.club_page.closed_now') }}</b>
                    <span class="text-ink-muted">· {{ ClubClock::status($status, $locale) }}</span>
                </p>

                @if ($crowd)
                    {{-- Affluence sans chiffres : un niveau maintenant et la courbe habituelle du jour. --}}
                    <div class="rounded-lg border border-line bg-surface p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-extrabold">{{ $status->open ? ClubClock::crowd($crowd, $locale) : __('site::site.club_page.crowd_closed') }}</p>
                            @if ($crowd->now === RoomCrowd::CALM && $status->open)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#14301f] px-2.5 py-1 text-xs font-bold text-[#8fe0b3]"><span aria-hidden="true" class="size-1.5 rounded-full bg-[#3fbf7a]"></span>{{ __('site::site.club_page.good_time') }}</span>
                            @endif
                        </div>
                        @if ($crowd->busiest !== null)
                            <div aria-hidden="true" class="mt-3 flex h-14 items-end gap-[3px]">
                                @foreach ($crowd->hours as $h)
                                    <span class="flex-1 rounded-t-[3px] {{ $h['now'] ? $tone[$crowd->now] : 'bg-line-control' }}" style="height: {{ max(6, $h['level']) }}%"></span>
                                @endforeach
                            </div>
                            <div aria-hidden="true" class="mt-1.5 flex justify-between text-xs text-ink-muted">
                                <span>{{ ClubClock::time(sprintf('%02d:00', $crowd->hours[0]['h']), $locale) }}</span>
                                <span>{{ ClubClock::time(sprintf('%02d:00', $crowd->hours[count($crowd->hours) - 1]['h']), $locale) }}</span>
                            </div>
                            <p class="mt-2 text-sm text-ink-muted">{{ __('site::site.club_page.busiest', ['day' => ClubClock::dayInSentence($crowd->weekday, $locale), 'time' => ClubClock::time(sprintf('%02d:00', $crowd->busiest), $locale)]) }}</p>
                        @endif
                    </div>
                @endif

                {{-- Les trois gestes du téléphone : y aller, appeler, écrire. --}}
                @php($actions = array_filter([
                    $page->directionsUrl ? ['href' => $page->directionsUrl, 'icon' => 'navigation', 'label' => __('site::site.club_page.directions'), 'blank' => true] : null,
                    $phone ? ['href' => 'tel:'.preg_replace('/[^0-9+]/', '', $phone), 'icon' => 'phone', 'label' => __('site::site.club_page.call'), 'blank' => false] : null,
                ]))
                @if ($actions !== [] || $whatsapp)
                    <div class="grid gap-2 sm:max-w-md {{ count($actions) + ($whatsapp ? 1 : 0) === 3 ? 'grid-cols-3' : (count($actions) + ($whatsapp ? 1 : 0) === 2 ? 'grid-cols-2' : 'grid-cols-1') }}">
                        @foreach ($actions as $a)
                            <a href="{{ $a['href'] }}" @if ($a['blank']) target="_blank" rel="noopener" @endif class="flex h-16 flex-col items-center justify-center gap-1 rounded-lg border border-line-control text-[13px] font-bold hover:border-brand">
                                <x-ui.icon :name="$a['icon']" :size="20" class="text-brand" />{{ $a['label'] }}
                            </a>
                        @endforeach
                        @if ($whatsapp)
                            <a href="{{ $whatsapp->url }}" target="_blank" rel="noopener" class="flex h-16 flex-col items-center justify-center gap-1 rounded-lg bg-[#25d366] text-[13px] font-bold text-[#0b2b17] hover:bg-[#2fe074]">
                                @include('site::partials.wa-icon', ['class' => 'size-5']){{ __('site::site.whatsapp.button') }}
                            </a>
                        @endif
                    </div>
                @endif
            </section>

            @if ($page->landmark !== '' || $place !== '' || $page->hasPosition())
                <section aria-labelledby="where" class="grid gap-3">
                    <h2 id="where" class="text-2xl font-black uppercase italic ng-condensed">{{ __('site::site.club_page.where') }}</h2>
                    @if ($page->landmark !== '')
                        <p class="flex items-start gap-2 text-[17px] font-semibold"><x-ui.icon name="map-pin" :size="20" class="mt-0.5 text-brand" />{{ $page->landmark }}</p>
                    @endif
                    @if ($place !== '')
                        <p class="text-ink-muted">{{ $place }}</p>
                    @endif
                    @if ($page->hasPosition())
                        <a href="https://www.google.com/maps/search/?api=1&query={{ $page->latitude }},{{ $page->longitude }}" target="_blank" rel="noopener" class="inline-flex w-fit items-center gap-2 font-bold text-brand hover:underline">{{ __('site::site.club_page.see_map') }}<x-ui.icon name="external-link" :size="16" /></a>
                    @endif
                </section>
            @endif

            <section id="offres" aria-labelledby="offers-title" class="scroll-mt-20">
                <h2 id="offers-title" class="text-2xl font-black uppercase italic ng-condensed sm:text-3xl">{{ __('site::site.club_page.offers', ['club' => $club->name]) }}</h2>
                @if ($offers === [])
                    <p class="mt-4 text-ink-muted">{{ __('site::site.home.no_offer') }}</p>
                @else
                    @unless ($canBuy)
                        <p class="mt-2 text-ink-muted">{{ __('site::site.club.buy_at_desk') }}</p>
                    @endunless
                    @include('site::partials.offers', ['offers' => $offers, 'club' => $club, 'canBuy' => $canBuy, 'cols' => 'sm:grid-cols-2'])
                @endif
            </section>
        </div>

        <aside class="grid content-start gap-6 lg:sticky lg:top-24">
            <section aria-labelledby="hours-title">
                <h2 id="hours-title" class="text-2xl font-black uppercase italic ng-condensed">{{ __('site::site.club_page.hours') }}</h2>
                <dl class="mt-3 overflow-hidden rounded-lg border border-line">
                    @foreach ($week as $day)
                        <div class="flex justify-between gap-4 border-t border-line px-4 py-2.5 first:border-t-0 {{ $day['day'] === $today ? 'bg-brand-soft font-extrabold' : 'bg-surface' }}">
                            <dt>{{ ClubClock::dayName($day['day'], $locale) }}@if ($day['day'] === $today) <span class="font-semibold text-ink-muted">· {{ __('site::site.club_page.today') }}</span>@endif</dt>
                            <dd class="tabular-nums">{{ $day['open'] ? ClubClock::range($day['from'], $day['to'], $locale) : __('site::site.club_page.closed_day') }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            <a href="{{ $mainButton->url }}" class="hidden h-14 items-center justify-center gap-2 rounded-md bg-brand px-6 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong lg:inline-flex">
                {{ $mainButton->label }}<x-ui.icon name="arrow-right" :size="18" :stroke="2.4" />
            </a>
        </aside>
    </div>

    {{-- Téléphone : le bouton principal reste sous le pouce, WhatsApp à côté. --}}
    <div class="fixed inset-x-0 bottom-0 z-30 flex gap-2 bg-gradient-to-b from-transparent via-ground/95 to-ground px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-6 lg:hidden">
        <a href="{{ $mainButton->url }}" class="flex h-[52px] min-w-0 flex-1 items-center justify-center rounded-md bg-brand px-4 text-base font-extrabold text-on-brand hover:bg-brand-strong"><span class="truncate">{{ $mainButton->label }}</span></a>
        @if ($whatsapp)
            <a href="{{ $whatsapp->url }}" target="_blank" rel="noopener" aria-label="{{ __('site::site.whatsapp.write_club', ['club' => $club->name]) }}" class="flex size-[52px] items-center justify-center rounded-md bg-[#25d366] text-[#0b2b17]">
                @include('site::partials.wa-icon', ['class' => 'size-6'])
            </a>
        @endif
    </div>
@endsection
