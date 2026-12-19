@php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
@inject('images', 'App\Modules\Site\Queries\SiteImages')
{{-- Une carte par offre : son prix de départ, ses durées ; la page de l'offre fait choisir. --}}
<ul class="mt-8 grid grid-cols-1 gap-4 {{ $cols ?? 'sm:grid-cols-2 lg:grid-cols-3' }}">
    @foreach ($offers as $card)
        @php
            $visual = $images->forOfferKind($card['kind']->value);
            $url = route('site.purchase', ['club' => strtolower($club->code), 'offer' => $card['offer']]);
        @endphp
        <li class="group relative flex min-w-0 flex-col gap-4 overflow-hidden rounded-md border border-line bg-surface p-6 transition-colors hover:border-brand">
            @if ($visual)
                <img src="{{ $visual->smallest() }}" alt="" loading="lazy" class="-mx-6 -mt-6 aspect-[5/2] w-[calc(100%+3rem)] max-w-none object-cover">
            @endif
            <div>
                <p class="text-sm font-bold uppercase tracking-wide text-brand">{{ OfferTerms::kind($card['kind']) }}</p>
                <h3 class="mt-1 text-2xl font-black uppercase italic ng-condensed">
                    <a href="{{ $url }}" class="after:absolute after:inset-0">{{ $card['name'] }}</a>
                </h3>
                @if ($card['multi'])
                    <p class="mt-1 text-ink-muted">{{ __('site::site.offer.durations', ['list' => implode(' · ', $card['durations'])]) }}</p>
                @else
                    @php($only = $card['quotes'][0]->offer)
                    <p class="mt-1 text-ink-muted">{{ OfferTerms::describe($only->kind, $only->durationValue, $only->durationUnit, $only->sessions) }}</p>
                @endif
                @if ($card['allBranches'])
                    <p class="mt-1 text-sm text-ink-muted">{{ __('site::site.offer.all_clubs') }}</p>
                @endif
            </div>
            @if ($card['description'] !== '')
                <p class="text-sm text-ink-muted">{{ $card['description'] }}</p>
            @endif
            <div class="mt-auto grid gap-3">
                @if ($card['promo'])
                    <p class="inline-flex max-w-full items-center gap-1.5 justify-self-start rounded-full bg-brand px-2.5 py-1 text-[13px] font-bold text-on-brand"><x-ui.icon name="percent" :size="13" class="shrink-0" /><span class="truncate">{{ $card['promo']->label }}@if ($card['promo']->until) · {{ __('site::site.offer.until', ['date' => OfferTerms::day($card['promo']->until, $locale)]) }}@endif</span></p>
                @endif
                @if ($card['next'])
                    <p class="text-sm font-semibold text-ink-muted">{{ __('site::site.offer.next_prices', ['date' => OfferTerms::longDay($card['next'], $locale)]) }}</p>
                @endif
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <p class="text-ink-muted">
                        @if ($card['multi'])<span class="text-sm">{{ __('site::site.offer.from') }}</span> @endif
                        <span class="text-3xl font-black tabular-nums text-ink">{{ $card['from']->isZero() ? __('site::site.offer.free') : $card['from']->format($locale) }}</span>@if ($card['perMonth'])<span class="text-sm"> {{ __('site::site.offer.per_month') }}</span>@endif
                    </p>
                    <span aria-hidden="true" class="inline-flex h-11 items-center gap-1.5 rounded-sm bg-brand px-5 font-bold uppercase tracking-wide text-on-brand group-hover:bg-brand-strong">{{ $canBuy ? __('site::site.offer.choose') : __('site::site.offer.see') }}<x-ui.icon name="arrow-right" :size="16" /></span>
                </div>
            </div>
        </li>
    @endforeach
</ul>
