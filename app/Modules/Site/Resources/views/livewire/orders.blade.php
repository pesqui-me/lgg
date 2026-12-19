<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('site::site.orders.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('site::site.orders.intro') }}</p>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-60 flex-1 gap-1.5">
            <label for="f-search" class="text-[13px] font-semibold tracking-wide">{{ __('site::site.orders.search') }}</label>
            <input id="f-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('site::site.orders.search_hint') }}" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
        </div>
        <div class="flex flex-wrap gap-1 rounded-sm border border-line bg-surface p-1" role="group" aria-label="{{ __('site::site.orders.filter') }}">
            @foreach (['paid', 'reserved', 'handled', 'pending', 'all'] as $f)
                <button type="button" wire:click="$set('filter', '{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}"
                    @class(['h-9 rounded-xs px-3 text-sm font-semibold', 'bg-brand-soft text-brand-ink' => $filter === $f, 'hover:bg-surface-sunken' => $filter !== $f])>{{ __('site::site.orders.filters.'.$f) }}</button>
            @endforeach
        </div>
    </div>

    @if ($error !== '' && ! $confirmAnyway)
        <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
    @endif

    <x-ui.card flush>
        @if ($orders->isEmpty())
            <p class="p-6 text-ink-muted">{{ __('site::site.orders.none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($orders as $order)
                    <li wire:key="order-{{ $order->public_id }}" class="grid gap-3 px-4 py-4 sm:grid-cols-[auto_1fr_auto] sm:items-center sm:px-6">
                        <span class="font-mono text-lg font-bold tracking-widest">{{ $order->code }}</span>
                        <div class="min-w-0">
                            {{-- Après l'effacement des données du client, nom et coordonnées sont vides. --}}
                            <p class="font-semibold">{{ $order->customer_name !== '' ? $order->customer_name : __('site::site.orders.erased') }} · <span class="font-normal">{{ $order->offer_name }}</span></p>
                            <p class="text-sm text-ink-muted">
                                {{ implode(' · ', array_filter([$order->customer_phone, $order->customer_email, $branchNames[$order->branch_id] ?? '', $order->created_at->setTimezone($timezones[$order->branch_id] ?? config('app.timezone'))->format('d/m/Y H:i')])) }}
                            </p>
                            @if ($order->renewal)
                                <p class="mt-0.5 flex items-center gap-1.5 text-sm font-semibold text-brand-ink">
                                    <x-ui.icon name="repeat" :size="14" />{{ __('site::site.orders.renewal') }}@if ($order->starts_on !== null) · {{ __('site::site.orders.starts', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::longDay($order->starts_on->toDateString(), $locale)]) }}@endif
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                            <span class="text-right font-semibold tabular-nums">{{ $order->total()->format($locale) }}@if ($order->registrationFee()?->isPositive())<span class="block text-[12px] font-normal text-ink-muted">{{ __('site::site.orders.with_fee', ['amount' => $order->registrationFee()->format($locale)]) }}</span>@endif</span>
                            @if ($order->entitlement_id)
                                <x-ui.badge tone="success">{{ __('site::site.orders.status.activated') }}</x-ui.badge>
                                @if ($linked[$order->person_id] ?? null)
                                    <a href="{{ route('clients.show', $linked[$order->person_id]->publicId) }}" wire:navigate class="text-sm font-medium text-brand-ink hover:underline">{{ $linked[$order->person_id]->code }}</a>
                                @endif
                            @elseif ($order->isReservation() && $order->handled_at === null)
                                @php($until = $reservations->until($order))
                                <x-ui.badge :tone="$until !== null && $until->isPast() ? 'warning' : 'brand'">{{ $until !== null && $until->isPast() ? __('site::site.orders.status.lapsed') : __('site::site.orders.status.reserved') }}</x-ui.badge>
                                @if ($activating !== $order->public_id)
                                    @can('sales.sell')
                                        <x-ui.button variant="secondary" wire:click="openCollect('{{ $order->public_id }}')" wire:loading.attr="disabled">{{ __('site::site.orders.collect') }}</x-ui.button>
                                    @endcan
                                @endif
                            @elseif ($order->isReservation())
                                <x-ui.badge tone="success">{{ __('site::site.orders.status.collected') }}</x-ui.badge>
                            @elseif ($order->paid_at)
                                <x-ui.badge tone="brand">{{ $order->handled_at ? __('site::site.orders.status.handled') : __('site::site.orders.status.paid') }}</x-ui.badge>
                                @if ($activating !== $order->public_id)
                                    <x-ui.button variant="secondary" wire:click="openActivation('{{ $order->public_id }}')" wire:loading.attr="disabled">{{ __('site::site.orders.activate') }}</x-ui.button>
                                @endif
                            @else
                                <x-ui.badge>{{ __('site::site.orders.status.pending') }}</x-ui.badge>
                            @endif
                        </div>
                        @if ($activating === $order->public_id)
                            <form wire:submit="{{ $collecting ? 'collect' : 'activate' }}" class="grid gap-4 rounded-sm bg-surface-sunken p-4 sm:col-span-3">
                                <fieldset class="grid gap-2">
                                    <legend class="mb-1 text-[13px] font-semibold tracking-wide">{{ __('site::site.orders.activation.client') }}</legend>
                                    @foreach ($lookalikes as $c)
                                        <label class="flex items-start gap-2">
                                            <input type="radio" wire:model="clientChoice" value="{{ $c->publicId }}" class="mt-1 size-4 accent-[var(--ng-brand)]">
                                            <span><span class="font-semibold">{{ $c->name }}</span> <span class="font-mono text-sm text-ink-muted">{{ $c->code }}</span>
                                                <span class="block text-sm text-ink-muted">{{ collect([$c->phone, $c->email])->filter()->implode(' · ') }}</span></span>
                                        </label>
                                    @endforeach
                                    <label class="flex items-start gap-2">
                                        <input type="radio" wire:model="clientChoice" value="new" class="mt-1 size-4 accent-[var(--ng-brand)]">
                                        <span>{{ __('site::site.orders.activation.new', ['name' => $order->customer_name]) }}</span>
                                    </label>
                                    @if ($lookalikes !== [])
                                        <p class="text-sm text-ink-muted">{{ __('site::site.orders.activation.lookalikes') }}</p>
                                    @endif
                                </fieldset>
                                @if ($confirmAnyway)
                                    {{-- Promotion « nouveaux clients » et ancien client : l'accueil voit l'écart et décide. --}}
                                    <div role="alert" class="grid gap-3 rounded-sm border border-warning bg-warning-soft p-3.5 text-sm">
                                        <p class="font-semibold">{{ $error }}</p>
                                        <div class="flex flex-wrap gap-2">
                                            <x-ui.button type="button" variant="secondary" wire:click="activate(true)" wire:loading.attr="disabled">{{ __('site::site.orders.activation.anyway') }}</x-ui.button>
                                        </div>
                                    </div>
                                @endif
                                @if ($collecting)
                                    {{-- Réservation : la caisse s'ouvre avec la fiche et l'offre ; la vente ouvre le droit d'accès. --}}
                                    <p class="text-sm text-ink-muted">{{ __('site::site.orders.collect_hint', ['amount' => $order->total()->format($locale)]) }}</p>
                                    <div class="flex flex-wrap gap-3">
                                        <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('site::site.orders.collect_confirm') }}</x-ui.button>
                                        <x-ui.button variant="ghost" wire:click="closeActivation">{{ __('site::site.orders.activation.close') }}</x-ui.button>
                                    </div>
                                @else
                                <div class="grid gap-3 sm:grid-cols-[12rem_auto_auto] sm:items-end sm:justify-start">
                                    <x-ui.input name="startsOn" type="date" wire:model.live="startsOn" :label="__('site::site.orders.activation.starts_on')" />
                                    <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('site::site.orders.activation.confirm') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="closeActivation">{{ __('site::site.orders.activation.close') }}</x-ui.button>
                                </div>
                                @endif
                                @if ($lost > 0)
                                    <div role="alert" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-sm border border-danger bg-danger-soft px-3.5 py-2.5 text-sm">
                                        <x-ui.icon name="circle-alert" :size="16" class="text-danger" />
                                        <p class="min-w-0 flex-1 font-semibold text-danger">{{ trans_choice('site::site.orders.activation.lost', $lost, ['count' => $lost]) }}</p>
                                        @if ($chain)
                                            <button type="button" wire:click="$set('startsOn', '{{ $chain }}')" class="font-bold text-ink underline">{{ __('site::site.orders.activation.use_chain', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::day($chain, $locale)]) }}</button>
                                        @endif
                                    </div>
                                @elseif ($chain && $startsOn === $chain)
                                    <p class="flex items-center gap-1.5 text-sm text-success"><x-ui.icon name="check" :size="15" />{{ __('site::site.orders.activation.chained', ['offer' => (string) $chainOffer, 'date' => \App\Modules\Catalog\Presenters\OfferTerms::day($chain, $locale)]) }}</p>
                                @endif
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
