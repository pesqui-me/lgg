@php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
<section class="mx-auto grid max-w-4xl grid-cols-1 gap-8 px-4 py-14 sm:px-6 md:grid-cols-[1fr_1.2fr]">
    <div class="grid min-w-0 grid-cols-1 content-start gap-3">
        <a href="{{ route('site.club', strtolower($card->code)) }}" class="text-sm font-semibold text-ink-muted hover:text-brand">← {{ $card->name }}</a>
        <div class="rounded-md border border-line bg-surface p-6">
            <p class="text-sm font-bold uppercase tracking-wide text-brand">{{ OfferTerms::kind($summary->kind) }}</p>
            <h1 class="mt-1 text-3xl font-black uppercase italic ng-condensed">{{ $summary->name }}</h1>
            <p class="mt-1 text-ink-muted">{{ OfferTerms::describe($summary->kind, $summary->durationValue, $summary->durationUnit, $summary->sessions) }}</p>
            <p class="mt-1 text-ink-muted">{{ $summary->allBranchesAccess ? __('site::site.offer.all_clubs') : __('site::site.offer.one_club', ['club' => $card->name]) }}</p>
            @if ($quote->isPromotion())
                <p class="mt-6 inline-flex items-center gap-1.5 rounded-full bg-brand px-2.5 py-1 text-[13px] font-bold text-on-brand"><x-ui.icon name="percent" :size="13" />{{ $quote->label }}@if ($quote->until) · {{ __('site::site.offer.until', ['date' => OfferTerms::day($quote->until, $locale)]) }}@endif</p>
                <p class="mt-3 text-sm font-semibold text-ink-muted"><span class="sr-only">{{ __('site::site.offer.instead_of') }}</span><s>{{ $summary->price->format($locale) }}</s></p>
                <p class="text-4xl font-black tabular-nums">{{ $quote->price->format($locale) }}</p>
                <p class="mt-1 text-sm font-semibold text-success">{{ __('site::site.purchase.saving', ['amount' => $quote->saving()->format($locale)]) }}</p>
            @else
                <p class="mt-6 text-4xl font-black tabular-nums">{{ $quote->price->format($locale) }}</p>
            @endif
            @if ($summary->nextPrice !== null && $summary->nextFrom !== null)
                <p class="mt-1 text-sm font-semibold text-ink-muted">{{ __('site::site.offer.next_price', ['date' => OfferTerms::longDay($summary->nextFrom, $locale), 'price' => $summary->nextPrice->format($locale)]) }}</p>
            @endif

            <div x-data="{ open: @js($codeInput !== '' || $code !== '') }" class="mt-5 border-t border-line pt-4">
                <button type="button" x-show="! open" x-on:click="open = true; $nextTick(() => $refs.code.focus())" class="text-sm font-bold text-brand underline hover:no-underline">{{ __('site::site.purchase.code_link') }}</button>
                <form x-show="open" x-cloak wire:submit="applyCode" class="grid grid-cols-1 gap-2">
                    <label for="f-code" class="text-sm font-semibold">{{ __('site::site.purchase.code') }}</label>
                    <div class="flex gap-2">
                        <input id="f-code" x-ref="code" wire:model="codeInput" autocomplete="off" autocapitalize="characters" spellcheck="false"
                               class="h-11 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3 font-mono text-[15px] uppercase focus:border-ink focus:outline-none">
                        <button type="submit" wire:loading.attr="disabled" wire:target="applyCode" class="h-11 shrink-0 rounded-sm border border-ink px-4 text-sm font-bold uppercase tracking-wide hover:bg-ink hover:text-ink-inverse">{{ __('site::site.purchase.code_apply') }}</button>
                    </div>
                    @if ($codeMessage !== '')
                        <p role="status" @class(['text-sm font-semibold', 'text-success' => $codeOk, 'text-ink-muted' => ! $codeOk])>{{ $codeMessage }}</p>
                    @endif
                </form>
            </div>
        </div>
    </div>

    <form wire:submit="submit" class="grid min-w-0 grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-6">
        <h2 class="text-2xl font-black uppercase italic ng-condensed">{{ __('site::site.purchase.your_details') }}</h2>
        <p class="-mt-2 text-sm text-ink-muted">{{ __('site::site.purchase.details_hint') }}</p>
        @if ($error !== '')
            <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
        @endif
        <x-ui.input name="name" wire:model="name" :label="__('site::site.purchase.name')" autocomplete="name" required />
        <x-ui.input name="email" type="email" wire:model="email" :label="__('site::site.purchase.email')" autocomplete="email" required />
        <x-ui.input name="phone" type="tel" wire:model="phone" :label="__('site::site.purchase.phone')" :hint="__('site::site.purchase.phone_hint')" autocomplete="tel" required />
        <button type="submit" wire:loading.attr="disabled" class="mt-2 inline-flex h-12 items-center justify-center rounded-sm bg-brand px-6 font-bold uppercase tracking-wide text-on-brand hover:bg-brand-strong disabled:opacity-50">
            <span wire:loading.remove wire:target="submit">{{ __('site::site.purchase.continue', ['amount' => $quote->price->format($locale)]) }}</span>
            <span wire:loading wire:target="submit">{{ __('site::site.purchase.wait') }}</span>
        </button>
    </form>
</section>
