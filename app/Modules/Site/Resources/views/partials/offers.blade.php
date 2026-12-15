@php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
@inject('images', 'App\Modules\Site\Queries\SiteImages')
<ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($offers as $quote)
        @php($offer = $quote->offer)
        @php($visual = $images->forOfferKind($offer->kind->value))
        <li class="flex min-w-0 flex-col gap-4 overflow-hidden rounded-md border border-line bg-surface p-6">
            @if ($visual)
                <img src="{{ $visual->smallest() }}" alt="" loading="lazy" class="-mx-6 -mt-6 aspect-[5/2] w-[calc(100%+3rem)] max-w-none object-cover">
            @endif
            <div>
                <p class="text-sm font-bold uppercase tracking-wide text-brand">{{ OfferTerms::kind($offer->kind) }}</p>
                <h3 class="mt-1 text-2xl font-black uppercase italic ng-condensed">{{ $offer->name }}</h3>
                <p class="mt-1 text-ink-muted">{{ OfferTerms::describe($offer->kind, $offer->durationValue, $offer->durationUnit, $offer->sessions) }}</p>
                @if ($offer->allBranchesAccess)
                    <p class="mt-1 text-sm text-ink-muted">{{ __('site::site.offer.all_clubs') }}</p>
                @endif
            </div>
            @if ($offer->description !== '')
                <p class="text-sm text-ink-muted">{{ $offer->description }}</p>
            @endif
            <div class="mt-auto flex flex-wrap items-end justify-between gap-3">
                <div>
                    @if ($quote->isPromotion())
                        <p class="mb-2 inline-flex items-center gap-1.5 rounded-full bg-brand px-2.5 py-1 text-[13px] font-bold text-on-brand"><x-ui.icon name="percent" :size="13" />{{ $quote->label }}@if ($quote->until) · {{ __('site::site.offer.until', ['date' => OfferTerms::day($quote->until, $locale)]) }}@endif</p>
                        <p class="text-sm font-semibold text-ink-muted"><span class="sr-only">{{ __('site::site.offer.instead_of') }}</span><s>{{ $offer->price->format($locale) }}</s></p>
                    @endif
                    <p class="text-3xl font-black tabular-nums">{{ $quote->price->format($locale) }}</p>
                    @if ($offer->nextPrice !== null && $offer->nextFrom !== null)
                        <p class="mt-1 text-sm font-semibold text-ink-muted">{{ __('site::site.offer.next_price', ['date' => OfferTerms::longDay($offer->nextFrom, $locale), 'price' => $offer->nextPrice->format($locale)]) }}</p>
                    @endif
                </div>
                @if ($canBuy)
                    <a href="{{ route('site.purchase', ['club' => strtolower($club->code), 'offer' => $offer->publicId]) }}" class="inline-flex h-11 items-center rounded-sm bg-brand px-5 font-bold uppercase tracking-wide text-on-brand hover:bg-brand-strong">{{ __('site::site.offer.buy') }}</a>
                @endif
            </div>
        </li>
    @endforeach
</ul>
