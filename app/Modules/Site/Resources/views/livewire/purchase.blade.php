@php
    use App\Modules\Catalog\Presenters\OfferTerms;
    $clubs = $card['allBranches'] ? __('site::site.offer.all_clubs_short') : $branch->name;
    $durationName = $summary->durationLabel !== '' ? $summary->durationLabel : '';
    $barLabel = collect([$card['name'], $durationName, $branch->name])->filter()->implode(' · ');
    // Une découverte offerte : rien à payer, on la réserve.
    $free = $quote->price->isZero();
    $priceText = $free ? __('site::site.offer.free') : $quote->price->format($locale);
    // Paiement en ligne coupé (ou choix du client) : on réserve et on paie à l'accueil.
    $reserving = $reserving && ! $free;
    $buyText = $free || ! $canPay ? __('site::site.offer.reserve') : __('site::site.offer.buy');
    $due = $fee ? $quote->price->plus($fee->due()) : $quote->price;
    if ($months > 1) {
        $sub = __('site::site.offer.sub_months', ['count' => $months, 'monthly' => $monthly->format($locale)]);
    } elseif ($months === 1) {
        $sub = $saving->isPositive() ? __('site::site.offer.sub_month_saving', ['amount' => $saving->format($locale)]) : __('site::site.offer.sub_month');
    } else {
        $sub = OfferTerms::describe($summary->kind, $summary->durationValue, $summary->durationUnit, $summary->sessions);
    }
@endphp
<div class="pb-28 lg:pb-0">
    {{-- L'offre --}}
    <section class="relative overflow-hidden border-b border-line">
        <div aria-hidden="true" class="pointer-events-none absolute inset-y-0 -right-8 hidden w-48 sm:block">
            <span class="absolute inset-y-0 right-20 w-7 -skew-x-12 bg-brand/45"></span>
            <span class="absolute inset-y-0 right-4 w-12 -skew-x-12 bg-brand"></span>
        </div>
        <div class="relative mx-auto grid max-w-6xl gap-2 px-4 py-10 sm:px-6 sm:py-14">
            <a href="{{ route('site.club', strtolower($branch->code)) }}" class="justify-self-start text-sm font-semibold text-ink-muted hover:text-brand">← {{ $branch->name }}</a>
            <p class="mt-2 text-sm font-bold uppercase tracking-wide text-brand">{{ OfferTerms::kind($card['kind']) }} · {{ $clubs }}</p>
            <h1 class="max-w-3xl text-5xl font-black uppercase italic leading-[0.95] ng-condensed sm:text-7xl">{{ $card['name'] }}</h1>
            @if ($card['description'] !== '')
                <p class="mt-1 max-w-xl text-lg text-ink-muted">{{ $card['description'] }}</p>
            @endif
        </div>
    </section>

    <div class="mx-auto grid max-w-6xl grid-cols-1 gap-7 px-4 pt-7 sm:px-6 lg:grid-cols-[minmax(0,1fr)_25rem] lg:gap-x-12">
        {{-- La durée --}}
        @if (count($durations) > 1)
            <section aria-labelledby="durations-title" class="min-w-0 lg:col-start-1">
                <h2 id="durations-title" class="text-base font-bold">{{ __('site::site.offer.choose_duration') }}</h2>
                <div role="radiogroup" aria-labelledby="durations-title" class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4">
                    @foreach ($durations as $d)
                        @php($on = $d['publicId'] === $duration)
                        <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="d-{{ $d['publicId'] }}" wire:click="pick('{{ $d['publicId'] }}')"
                                @class(['ng-press relative grid min-w-0 justify-items-center gap-0.5 rounded-md border-2 px-2 pb-3 pt-4 text-center transition-colors',
                                    'border-brand bg-ink text-ink-inverse' => $on,
                                    'border-line-control hover:border-ink' => ! $on])>
                            @if ($d['discount'])
                                <span class="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-brand px-2 py-0.5 text-[12px] font-black text-on-brand">{{ __('site::site.offer.discount_tag', ['pct' => $d['discount']]) }}</span>
                            @endif
                            <span class="text-[16px] font-extrabold leading-tight">{{ $d['label'] }}</span>
                            <span @class(['text-[13px] font-bold tabular-nums', 'opacity-80' => $on, 'text-brand' => ! $on])>{{ $d['perMonth'] ? __('site::site.offer.per_month_price', ['price' => $d['perMonth']->format($locale)]) : $d['price']->format($locale) }}</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Le prix final, et pourquoi --}}
        <section aria-live="polite" aria-label="{{ __('site::site.offer.price') }}" class="min-w-0 lg:sticky lg:top-24 lg:col-start-2 lg:row-span-5 lg:row-start-1 lg:self-start">
            <div class="grid gap-3 rounded-md bg-ink p-5 text-ink-inverse sm:p-6">
                @if ($quote->isPromotion())
                    <p class="inline-flex max-w-full items-center gap-1.5 justify-self-start rounded-full bg-brand px-2.5 py-1 text-[13px] font-bold text-on-brand"><x-ui.icon name="percent" :size="13" class="shrink-0" /><span>{{ $quote->label }}@if ($quote->until) · {{ __('site::site.offer.until', ['date' => OfferTerms::day($quote->until, $locale)]) }}@endif</span></p>
                    @if ($quote->newClientsOnly)
                        <p class="-mt-1 text-[13px] font-semibold">{{ __('site::site.offer.new_clients_checked') }}</p>
                    @endif
                @endif
                <p class="flex flex-wrap items-baseline gap-x-3">
                    <span class="text-5xl font-black tabular-nums ng-condensed">{{ $priceText }}</span>
                    @if ($quote->isReduced())
                        <s class="text-lg font-semibold opacity-60"><span class="sr-only">{{ __('site::site.offer.instead_of') }}</span>{{ $summary->price->format($locale) }}</s>
                    @endif
                </p>
                <p class="-mt-1 text-[15px]">
                    {{ $sub }}@if ($months > 1 && $saving->isPositive()) · <b>{{ __('site::site.offer.saving', ['amount' => $saving->format($locale)]) }}</b>@elseif ($months === 0 && $quote->isReduced()) · <b>{{ __('site::site.offer.saving', ['amount' => $quote->saving()->format($locale)]) }}</b>@endif
                </p>
                @if ($summary->nextPrice !== null && $summary->nextFrom !== null)
                    <p class="flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2.5 text-[14px] font-semibold text-ink-inverse"><x-ui.icon name="calendar-clock" :size="16" class="mt-0.5 shrink-0 text-warning" /><span>{{ __('site::site.offer.next_notice', ['date' => OfferTerms::longDay($summary->nextFrom, $locale), 'next' => $summary->nextPrice->format($locale), 'price' => $quote->price->format($locale)]) }}</span></p>
                @endif
                <button type="button" wire:click="openSheet({{ $canPay ? 'false' : 'true' }})" class="ng-press mt-2 hidden h-13 w-full items-center justify-center rounded-sm bg-brand text-lg font-extrabold uppercase tracking-wide text-on-brand hover:bg-brand-strong lg:flex">{{ $buyText }}</button>
                @if (! $canPay)
                    <p class="mt-1 text-[14px]">{{ trans_choice('site::site.purchase.reserve_hint', $hours, ['hours' => $hours]) }}</p>
                @elseif (! $free)
                    <button type="button" wire:click="openSheet(true)" class="hidden justify-self-center text-[15px] font-bold underline underline-offset-4 hover:no-underline lg:block">{{ __('site::site.purchase.reserve_instead') }}</button>
                @endif
            </div>
        </section>

        {{-- Ce que l'offre donne --}}
        <ul class="grid min-w-0 gap-3 lg:col-start-1">
            @foreach ($highlights as $line)
                <li class="flex items-start gap-3 text-[16px]"><x-ui.icon name="check" :size="20" :stroke="2.5" class="mt-0.5 shrink-0 text-brand" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>

        {{-- Code promo (une découverte n'a pas de promotion) --}}
        @if ($summary->kind !== \App\Modules\Catalog\Enums\OfferKind::Trial)
            <div x-data="{ open: @js($codeInput !== '' || $code !== '') }" class="min-w-0 lg:col-start-1">
                <button type="button" x-show="! open" x-on:click="open = true; $nextTick(() => $refs.code.focus())" class="text-[15px] font-bold text-brand underline underline-offset-4 hover:no-underline">{{ __('site::site.purchase.code_link') }}</button>
                <form x-show="open" x-cloak wire:submit="applyCode" class="grid max-w-md grid-cols-1 gap-2">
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
        @endif

        {{-- Frais d'inscription : une fois, pour un nouveau client --}}
        @if ($fee)
            <p class="flex min-w-0 items-start gap-2.5 text-[14px] text-ink-muted lg:col-start-1"><x-ui.icon name="user-plus" :size="16" class="mt-0.5 shrink-0" /><span>{{ $fee->isOffered() ? __('site::site.purchase.fee_offered', ['name' => $fee->offeredBy, 'amount' => $fee->amount->format($locale)]) : __('site::site.purchase.fee_hint', ['amount' => $fee->amount->format($locale)]) }}</span></p>
        @endif

        {{-- Tarifs réservés : à l'accueil, sur justificatif --}}
        @if ($rates !== [])
            <p class="flex min-w-0 items-start gap-2.5 text-[14px] text-ink-muted lg:col-start-1"><x-ui.icon name="shield" :size="16" class="mt-0.5 shrink-0" /><span>{{ __('site::site.offer.rates_hint', ['names' => implode(', ', $rates)]) }}</span></p>
        @endif
    </div>

    {{-- La barre « Acheter », au pouce sur téléphone --}}
    @if (! $sheet)
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-ground/95 backdrop-blur lg:hidden">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3 sm:px-6">
                <div class="min-w-0 flex-1">
                    <p class="truncate text-[13px] text-ink-muted">{{ $barLabel }}</p>
                    <p class="text-xl font-black tabular-nums">{{ $priceText }}</p>
                </div>
                <button type="button" wire:click="openSheet({{ $canPay ? 'false' : 'true' }})" class="ng-press h-12 shrink-0 rounded-sm bg-brand px-7 text-[17px] font-extrabold uppercase tracking-wide text-on-brand hover:bg-brand-strong">{{ $buyText }}</button>
            </div>
        </div>
    @endif

    {{-- La feuille de paiement --}}
    @if ($sheet)
        <div class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="sheet-title" x-data x-on:keydown.escape.window="$wire.closeSheet()" x-init="$nextTick(() => $el.querySelector('input')?.focus())">
            <div class="absolute inset-0 bg-scrim" wire:click="closeSheet"></div>
            <form wire:submit="submit" class="relative grid max-h-[92dvh] w-full max-w-lg grid-cols-1 gap-4 overflow-y-auto rounded-t-[1.25rem] border border-line bg-surface p-5 sm:rounded-md sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="sheet-title" class="text-3xl font-black uppercase italic ng-condensed">{{ $free ? __('site::site.purchase.reserve_title') : ($reserving ? __('site::site.purchase.reserve_pay_title') : __('site::site.purchase.pay', ['amount' => $due->format($locale)])) }}</h2>
                    <button type="button" wire:click="closeSheet" class="-mr-1 shrink-0 rounded-sm p-1.5 text-ink-muted hover:text-ink" aria-label="{{ __('site::site.purchase.close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>
                <p class="-mt-2 text-ink-muted">
                    {{ __('site::site.purchase.sheet_text', ['offer' => $summary->name, 'club' => $branch->name]) }}
                    @if ($quote->isReduced()) {{ __('site::site.purchase.applied', ['label' => $quote->label]) }}@endif
                </p>
                @if ($reserving)
                    <p class="-mt-1 flex items-start gap-2.5 rounded-sm bg-surface-sunken px-4 py-3 text-[15px]"><x-ui.icon name="calendar-clock" :size="18" class="mt-0.5 shrink-0 text-brand" /><span>{{ trans_choice('site::site.purchase.reserve_terms', $hours, ['hours' => $hours, 'amount' => $due->format($locale), 'club' => $branch->name]) }}</span></p>
                @endif
                @if ($error !== '')
                    {{-- Une promotion « nouveaux clients » retirée n'est pas une erreur : le prix sans elle s'affiche. --}}
                    <x-ui.alert :tone="$returning ? 'warning' : 'danger'">{{ $error }}</x-ui.alert>
                @endif
                <x-ui.input name="name" wire:model="name" :label="__('site::site.purchase.name')" autocomplete="name" required />
                <x-ui.input name="email" type="email" wire:model="email" :label="__('site::site.purchase.email')" :hint="__('site::site.purchase.email_hint')" autocomplete="email" required />
                <x-ui.input name="phone" type="tel" wire:model="phone" :label="__('site::site.purchase.phone')" :hint="$reserving ? null : __('site::site.purchase.phone_hint')" autocomplete="tel" required />
                @if ($fee)
                    <div class="grid gap-1.5 rounded-sm bg-surface-sunken px-4 py-3 text-[14px]">
                        <dl class="grid gap-1 tabular-nums">
                            <div class="flex items-baseline justify-between gap-3"><dt class="min-w-0 break-words">{{ $summary->name }}</dt><dd class="shrink-0 text-right">{{ $quote->price->format($locale) }}</dd></div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="min-w-0">{{ $fee->label }}@if ($fee->isOffered())<span class="block text-[12px] text-ink-muted">{{ $fee->offeredLabel }}</span>@endif</dt>
                                <dd class="shrink-0 text-right">@if ($fee->isOffered())<s class="mr-1 text-ink-muted">{{ $fee->amount->format($locale) }}</s>@endif{{ $fee->due()->format($locale) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 border-t border-line pt-1 font-bold"><dt>{{ __('site::site.purchase.total') }}</dt><dd class="shrink-0 text-right">{{ $quote->price->plus($fee->due())->format($locale) }}</dd></div>
                        </dl>
                        <p class="text-[13px] text-ink-muted">{{ __('site::site.purchase.fee_returning') }}</p>
                    </div>
                @endif
                <button type="submit" wire:loading.attr="disabled" class="ng-press mt-1 inline-flex min-h-13 items-center justify-center gap-2 rounded-sm bg-brand px-5 py-2 text-base font-extrabold uppercase tracking-wide text-on-brand hover:bg-brand-strong disabled:opacity-50 sm:text-lg">
                    <span wire:loading.remove wire:target="submit">{{ $free ? __('site::site.purchase.confirm_free') : ($reserving ? __('site::site.purchase.confirm_reserve') : __('site::site.purchase.continue_payment')) }}</span>
                    <span wire:loading wire:target="submit">{{ __('site::site.purchase.wait') }}</span>
                </button>
                <p class="flex items-start gap-2 text-[13px] text-ink-muted"><x-ui.icon name="lock" :size="14" class="mt-0.5 shrink-0" /><span>{{ $free ? __('site::site.purchase.after_free') : ($reserving ? __('site::site.purchase.after_reserve') : __('site::site.purchase.after_payment')) }}</span></p>
                @if ($canPay && ! $free)
                    <button type="button" wire:click="openSheet({{ $reserving ? 'false' : 'true' }})" class="justify-self-center text-[14px] font-bold underline underline-offset-4 hover:no-underline">{{ $reserving ? __('site::site.purchase.pay_instead') : __('site::site.purchase.reserve_instead') }}</button>
                @endif
            </form>
        </div>
    @endif
</div>
