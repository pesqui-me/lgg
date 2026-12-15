@php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
<section class="mx-auto grid max-w-4xl gap-8 px-4 py-14 sm:px-6 md:grid-cols-[1fr_1.2fr]">
    <div class="grid content-start gap-3">
        <a href="{{ route('site.club', strtolower($card->code)) }}" class="text-sm font-semibold text-ink-muted hover:text-brand">← {{ $card->name }}</a>
        <div class="rounded-md border border-line bg-surface p-6">
            <p class="text-sm font-bold uppercase tracking-wide text-brand">{{ OfferTerms::kind($summary->kind) }}</p>
            <h1 class="mt-1 text-3xl font-black uppercase italic ng-condensed">{{ $summary->name }}</h1>
            <p class="mt-1 text-ink-muted">{{ OfferTerms::describe($summary->kind, $summary->durationValue, $summary->durationUnit, $summary->sessions) }}</p>
            <p class="mt-1 text-ink-muted">{{ $summary->allBranchesAccess ? __('site::site.offer.all_clubs') : __('site::site.offer.one_club', ['club' => $card->name]) }}</p>
            <p class="mt-6 text-4xl font-black tabular-nums">{{ $summary->price->format($locale) }}</p>
            @if ($summary->nextPrice !== null && $summary->nextFrom !== null)
                <p class="mt-1 text-sm font-semibold text-ink-muted">{{ __('site::site.offer.next_price', ['date' => OfferTerms::longDay($summary->nextFrom, $locale), 'price' => $summary->nextPrice->format($locale)]) }}</p>
            @endif
        </div>
    </div>

    <form wire:submit="submit" class="grid content-start gap-4 rounded-md border border-line bg-surface p-6">
        <h2 class="text-2xl font-black uppercase italic ng-condensed">{{ __('site::site.purchase.your_details') }}</h2>
        <p class="-mt-2 text-sm text-ink-muted">{{ __('site::site.purchase.details_hint') }}</p>
        @if ($error !== '')
            <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
        @endif
        <x-ui.input name="name" wire:model="name" :label="__('site::site.purchase.name')" autocomplete="name" required />
        <x-ui.input name="email" type="email" wire:model="email" :label="__('site::site.purchase.email')" autocomplete="email" required />
        <x-ui.input name="phone" type="tel" wire:model="phone" :label="__('site::site.purchase.phone')" :hint="__('site::site.purchase.phone_hint')" autocomplete="tel" required />
        <button type="submit" wire:loading.attr="disabled" class="mt-2 inline-flex h-12 items-center justify-center rounded-sm bg-brand px-6 font-bold uppercase tracking-wide text-on-brand hover:bg-brand-strong disabled:opacity-50">
            <span wire:loading.remove wire:target="submit">{{ __('site::site.purchase.continue', ['amount' => $summary->price->format($locale)]) }}</span>
            <span wire:loading wire:target="submit">{{ __('site::site.purchase.wait') }}</span>
        </button>
    </form>
</section>
