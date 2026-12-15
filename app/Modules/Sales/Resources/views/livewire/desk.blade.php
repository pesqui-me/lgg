@php($field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base')
<div class="grid gap-6">
    <div>
        <a href="{{ route('sales.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('sales::sales.list.title') }}</a>
        <h1 class="mt-2 text-[28px] font-bold leading-tight tracking-tight">{{ __('sales::sales.desk.title') }}</h1>
    </div>

    @if ($branchId === null)
        <x-ui.alert tone="warning">{{ __('sales::sales.desk.pick_branch') }}</x-ui.alert>
    @else
        <form wire:submit="save" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="grid gap-6">
                <x-ui.card :title="__('sales::sales.desk.client')">
                    @if ($client)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold">{{ $client->name }} <span class="ml-1 font-mono text-sm text-ink-muted">{{ $client->code }}</span></p>
                                <p class="text-sm text-ink-muted">{{ collect([$client->phone, $client->email])->filter()->implode(' · ') }}</p>
                            </div>
                            <button type="button" wire:click="clearClient" class="text-sm font-medium text-brand-ink hover:underline">{{ __('sales::sales.desk.change_client') }}</button>
                        </div>
                        @if ($toKnow !== [] || $warnings !== [])
                            <ul aria-label="{{ __('sales::sales.desk.to_know') }}" class="mt-3 grid gap-1.5">
                                @foreach ($warnings as $warning)
                                    <li class="flex items-start gap-2 rounded-sm border border-danger bg-danger-soft px-2.5 py-1.5 text-[14px] font-semibold"><x-ui.icon name="file-warning" :size="15" class="mt-0.5 text-danger" /><span class="min-w-0">{{ $warning }}</span></li>
                                @endforeach
                                @foreach ($toKnow as $note)
                                    <li class="flex items-start gap-2 rounded-sm border border-brand bg-brand-soft px-2.5 py-1.5 text-[14px] font-semibold"><x-ui.icon name="pin" :size="15" class="mt-0.5 text-brand-ink" /><span class="min-w-0">{{ $note }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <div class="grid gap-1.5">
                            <label for="f-client-search" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.find_client') }}</label>
                            <input id="f-client-search" type="search" wire:model.live.debounce.300ms="clientSearch" autocomplete="off" placeholder="{{ __('sales::sales.desk.find_hint') }}" class="{{ $field }}">
                        </div>
                        @if ($matches !== [])
                            <ul class="mt-3 divide-y divide-line rounded-sm border border-line">
                                @foreach ($matches as $m)
                                    <li wire:key="m-{{ $m->publicId }}">
                                        <button type="button" wire:click="pickClient('{{ $m->publicId }}')" class="grid w-full gap-0.5 px-4 py-2.5 text-left hover:bg-surface-sunken sm:grid-cols-[7rem_1fr] sm:items-center">
                                            <span class="font-mono text-sm text-ink-muted">{{ $m->code }}</span>
                                            <span><span class="font-semibold">{{ $m->name }}</span> <span class="text-sm text-ink-muted">{{ $m->phone }}</span></span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif (mb_strlen(trim($clientSearch)) >= 2)
                            <p class="mt-3 text-sm text-ink-muted">{{ __('sales::sales.desk.no_client') }}
                                @can('clients.manage')<a href="{{ route('clients.create') }}" wire:navigate class="font-medium text-brand-ink hover:underline">{{ __('sales::sales.desk.new_client') }}</a>@endcan
                            </p>
                        @endif
                    @endif
                </x-ui.card>

                <x-ui.card :title="__('sales::sales.desk.offers')">
                    @if ($offers === [])
                        <p class="text-ink-muted">{{ __('sales::sales.desk.no_offers') }}</p>
                    @else
                        <div class="grid gap-4">
                            @foreach ($lines as $i => $line)
                                <div wire:key="line-{{ $i }}" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-end">
                                    <div class="grid gap-1.5">
                                        <label for="f-line-{{ $i }}" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.offer') }}</label>
                                        <select id="f-line-{{ $i }}" wire:model.live="lines.{{ $i }}.offer" class="{{ $field }}">
                                            <option value="">—</option>
                                            @foreach ($offers as $q)
                                                <option value="{{ $q->offer->publicId }}">{{ $q->offer->name }} · {{ $q->price->format($locale) }}@if ($q->isPromotion() && $q->until !== null) ({{ __('sales::sales.desk.promo_option', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::day($q->until, $locale)]) }})@elseif ($q->isReduced()) ({{ __('sales::sales.desk.reduced_option') }})@elseif ($q->offer->nextPrice !== null && $q->offer->nextFrom !== null) ({{ __('sales::sales.desk.next_price', ['price' => $q->offer->nextPrice->format($locale), 'date' => \App\Modules\Catalog\Presenters\OfferTerms::day($q->offer->nextFrom, $locale)]) }})@endif</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="grid gap-1.5">
                                        <label for="f-start-{{ $i }}" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.starts_on') }}</label>
                                        <input id="f-start-{{ $i }}" type="date" wire:model="lines.{{ $i }}.startsOn" class="{{ $field }}">
                                    </div>
                                    @if (count($lines) > 1)
                                        <button type="button" wire:click="removeLine({{ $i }})" class="h-11 justify-self-end px-2 text-sm font-medium text-danger hover:underline sm:justify-self-auto">{{ __('sales::sales.desk.remove') }}</button>
                                    @endif
                                    @php($q = $picked[$i] ?? null)
                                    @if ($q !== null && ($q->isReduced() || $q->declined !== [] || $q->blocked !== []))
                                        <ul class="grid gap-1.5 sm:col-span-3" aria-label="{{ __('sales::sales.desk.price_why') }}">
                                            @if ($q->isReduced())
                                                <li class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-sm bg-brand-soft px-2.5 py-1.5 text-[14px]">
                                                    <x-ui.icon :name="$q->isPromotion() ? 'percent' : 'shield'" :size="15" class="text-brand-ink" />
                                                    <span class="font-bold text-brand-ink">{{ $q->label }}</span>
                                                    <span class="text-ink-muted">{{ __('sales::sales.desk.instead_of', ['price' => $q->offer->price->format($locale)]) }}@if ($q->isPromotion() && $q->until !== null) · {{ __('sales::sales.desk.promo_until', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::day($q->until, $locale)]) }}@endif</span>
                                                    <span class="ml-auto font-bold tabular-nums text-brand-ink">−{{ $q->saving()->format($locale) }}</span>
                                                </li>
                                            @endif
                                            @foreach ($q->declined as $text)
                                                <li class="flex items-start gap-2 px-2.5 text-[13px] text-ink-muted"><x-ui.icon name="info" :size="14" class="mt-0.5 shrink-0" />{{ $text }}</li>
                                            @endforeach
                                            @foreach ($q->blocked as $text)
                                                <li class="flex items-start gap-2 rounded-sm bg-danger-soft px-2.5 py-1.5 text-[14px] font-semibold text-danger">
                                                    <x-ui.icon name="file-warning" :size="15" class="mt-0.5 shrink-0" />
                                                    <span class="min-w-0">{{ $text }}@if ($clientUrl) <a href="{{ $clientUrl }}#documents" wire:navigate class="whitespace-nowrap font-extrabold underline">{{ __('sales::sales.desk.update_proof') }}</a>@endif</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endforeach
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <button type="button" wire:click="addLine" class="text-sm font-semibold text-brand-ink hover:underline">+ {{ __('sales::sales.desk.add_offer') }}</button>
                                <p class="text-sm text-ink-muted">{{ __('sales::sales.desk.presale_hint') }}</p>
                            </div>
                        </div>
                    @endif
                </x-ui.card>

                @if ($canDiscount)
                    <x-ui.card :title="__('sales::sales.desk.discount')">
                        <div class="grid items-start gap-3 sm:grid-cols-[11rem_minmax(0,1fr)]">
                            <x-ui.input name="discount" inputmode="decimal" class="w-full min-w-0" wire:model.live.debounce.400ms="discount" :label="__('sales::sales.desk.discount_amount')" :hint="__('sales::sales.desk.discount_max', ['max' => $totals['maxDiscount'] ?? 0])" />
                            <x-ui.input name="discountReason" class="w-full min-w-0" wire:model="discountReason" :label="__('sales::sales.desk.discount_reason')" />
                        </div>
                    </x-ui.card>
                @endif

                <x-ui.card>
                    <div class="grid gap-1.5">
                        <label for="f-note" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.note') }}</label>
                        <textarea id="f-note" wire:model="note" rows="2" class="rounded-sm border border-line-control bg-surface px-3 py-2 text-base"></textarea>
                    </div>
                </x-ui.card>
            </div>

            <x-ui.card :title="__('sales::sales.desk.summary')" class="lg:sticky lg:top-20">
                @if ($totals)
                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5 text-[15px]">
                        @if ($totals['reduced']->isPositive())
                            <dt class="text-ink-muted">{{ __('sales::sales.desk.list_price') }}</dt><dd class="text-right tabular-nums">{{ $totals['list']->format($locale) }}</dd>
                            <dt class="text-brand-ink">{{ __('sales::sales.desk.reserved_rates') }}</dt><dd class="text-right font-semibold tabular-nums text-brand-ink">− {{ $totals['reduced']->format($locale) }}</dd>
                        @endif
                        <dt class="text-ink-muted">{{ __('sales::sales.desk.subtotal') }}</dt><dd class="text-right tabular-nums">{{ $totals['subtotal']->format($locale) }}</dd>
                        @if ($totals['discount']->isPositive())
                            <dt class="text-ink-muted">{{ __('sales::sales.desk.discount') }}</dt><dd class="text-right tabular-nums">− {{ $totals['discount']->format($locale) }}</dd>
                        @endif
                        <dt class="pt-2 text-lg font-bold">{{ __('sales::sales.desk.total') }}</dt><dd class="pt-2 text-right text-lg font-bold tabular-nums">{{ $totals['total']->format($locale) }}</dd>
                    </dl>

                    <div class="mt-4 grid gap-2 border-t border-line pt-4">
                        @if ($promoCode !== '')
                            <div class="flex items-center gap-2">
                                <span class="inline-flex min-w-0 items-center gap-1.5 rounded-full bg-brand-soft px-3 py-1 font-mono text-[14px] font-bold text-brand-ink"><x-ui.icon name="percent" :size="14" />{{ $promoCode }}</span>
                                <button type="button" wire:click="clearCode" class="ml-auto text-sm font-semibold text-ink-muted hover:text-ink hover:underline">{{ __('sales::sales.desk.code_remove') }}</button>
                            </div>
                        @else
                            {{-- Pas de formulaire imbriqué : on est déjà dans celui de la vente. Entrée applique le code, sans enregistrer la vente. --}}
                            <div class="flex gap-2">
                                <label for="f-code" class="sr-only">{{ __('sales::sales.desk.code') }}</label>
                                <input id="f-code" wire:model="codeInput" wire:keydown.enter.prevent="applyCode" placeholder="{{ __('sales::sales.desk.code') }}" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                       class="h-10 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3 font-mono text-[14px] uppercase placeholder:font-sans placeholder:normal-case focus:border-ink focus:outline-none">
                                <button type="button" wire:click="applyCode" class="ng-press h-10 shrink-0 rounded-sm border border-line-control bg-surface px-3 text-[14px] font-semibold hover:bg-surface-sunken" wire:loading.attr="disabled" wire:target="applyCode">{{ __('sales::sales.desk.code_apply') }}</button>
                            </div>
                        @endif
                        @if ($codeMessage !== '')
                            <p role="status" @class(['text-[13px] font-semibold', 'text-success' => $codeOk, 'text-danger' => ! $codeOk])>{{ $codeMessage }}</p>
                        @endif
                    </div>

                    <h3 class="mt-6 text-[13px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('sales::sales.desk.payments') }}</h3>
                    <div class="mt-2 grid gap-3">
                        @foreach ($payments as $i => $p)
                            <div wire:key="pay-{{ $i }}" class="grid gap-2 rounded-sm bg-surface-sunken p-3">
                                <div class="grid grid-cols-[minmax(0,1fr)_7.5rem] gap-2">
                                    <label class="sr-only" for="f-method-{{ $i }}">{{ __('sales::sales.desk.method') }}</label>
                                    <select id="f-method-{{ $i }}" wire:model.live="payments.{{ $i }}.method" class="{{ $field }} min-w-0">
                                        @foreach ($methods as $m)
                                            <option value="{{ $m->value }}">{{ $m->label() }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="f-amount-{{ $i }}">{{ __('sales::sales.desk.amount') }}</label>
                                    <input id="f-amount-{{ $i }}" inputmode="decimal" wire:model.live.debounce.400ms="payments.{{ $i }}.amount" placeholder="{{ __('sales::sales.desk.amount') }}" class="{{ $field }} min-w-0 text-right tabular-nums">
                                </div>
                                @if ($p['method'] !== 'cash')
                                    <label class="sr-only" for="f-ref-{{ $i }}">{{ __('sales::sales.desk.reference') }}</label>
                                    <input id="f-ref-{{ $i }}" wire:model="payments.{{ $i }}.reference" placeholder="{{ __('sales::sales.desk.reference') }}" class="{{ $field }}">
                                @endif
                                <div class="flex justify-between text-sm">
                                    <button type="button" wire:click="fillRest({{ $i }})" class="font-medium text-brand-ink hover:underline">{{ __('sales::sales.desk.fill_rest') }}</button>
                                    @if (count($payments) > 1)
                                        <button type="button" wire:click="removePayment({{ $i }})" class="font-medium text-danger hover:underline">{{ __('sales::sales.desk.remove') }}</button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        <button type="button" wire:click="addPayment" class="justify-self-start text-sm font-semibold text-brand-ink hover:underline">+ {{ __('sales::sales.desk.add_payment') }}</button>
                    </div>

                    <dl class="mt-4 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-line pt-3 text-[15px]">
                        <dt class="text-ink-muted">{{ __('sales::sales.desk.paid') }}</dt><dd class="text-right tabular-nums">{{ $totals['paid']->format($locale) }}</dd>
                        @if ($totals['rest']->isNegative())
                            <dt class="font-semibold text-warning">{{ __('sales::sales.desk.too_much') }}</dt><dd class="text-right font-semibold tabular-nums text-warning">{{ $totals['rest']->negate()->format($locale) }}</dd>
                        @else
                            <dt @class(['font-semibold', 'text-danger' => $totals['rest']->isPositive() && ! $totals['credit']])>{{ __('sales::sales.desk.rest') }}</dt><dd @class(['text-right font-semibold tabular-nums', 'text-danger' => $totals['rest']->isPositive() && ! $totals['credit']])>{{ $totals['rest']->format($locale) }}</dd>
                        @endif
                    </dl>
                    @if ($totals['rest']->isPositive())
                        <p class="mt-2 text-sm text-ink-muted">{{ $totals['credit'] ? __('sales::sales.desk.credit_allowed') : __('sales::sales.desk.credit_refused') }}</p>
                    @endif
                @endif

                @if ($error !== '')
                    <x-ui.alert tone="danger" class="mt-4">{{ $error }}</x-ui.alert>
                @endif

                <x-ui.button type="submit" class="mt-5 w-full" wire:loading.attr="disabled">{{ __('sales::sales.desk.save') }}</x-ui.button>
            </x-ui.card>
        </form>
    @endif
</div>
