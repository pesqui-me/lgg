@php
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base focus:border-ink focus:outline-none';
    $seg = 'ng-press flex-1 rounded-xs px-3 py-2 text-[14px] font-semibold whitespace-nowrap';
    $tones = ['brand' => 'bg-brand-soft text-brand-ink', 'success' => 'bg-success-soft text-success', 'muted' => 'bg-surface-sunken text-ink-muted'];
    $statusTones = ['success' => 'text-success', 'warning' => 'text-warning', 'danger' => 'text-danger', 'neutral' => 'text-ink-muted'];
    $initials = $client !== null ? mb_strtoupper(collect(preg_split('/\s+/u', trim($client->name)) ?: [])->filter()->take(2)->map(fn (string $w): string => mb_substr($w, 0, 1))->implode('')) : '';
    $activeLine = $ticket[$this->active] ?? null;
    $currentOffer = $activeLine !== null && $activeLine['quote'] !== null ? $activeLine['quote']->offer->publicId : '';
    $method = $payments[0]['method'] ?? 'cash';
    $hasOffer = collect($ticket)->contains(fn (array $row): bool => $row['quote'] !== null);
    $hasLine = $hasOffer || $basketRows !== [];
    $hasProducts = $shelves !== [];
    $showOffers = $hasOffers && ! $walkIn && in_array($shelf, ['all', 'offers'], true);
@endphp
<div class="grid grid-cols-1 gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('sales.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('sales::sales.list.title') }}</a>
            <h1 class="mt-1 text-[30px] font-extrabold leading-none tracking-tight ng-condensed">{{ __('sales::sales.desk.title') }}</h1>
        </div>
        @if ($branchId !== null && ! $sale)
            {{-- La caisse d'ici : ouverte avec son fond, ou pas encore (elle s'ouvre à la première vente en espèces). --}}
            <a href="{{ route('drawer.index') }}" wire:navigate @class(['ng-press inline-flex h-9 items-center gap-2 rounded-full border px-3 text-[13px] font-bold', 'border-success/30 bg-success-soft text-success' => $drawerOpen, 'border-line-control bg-surface text-ink-muted hover:border-ink hover:text-ink' => ! $drawerOpen])>
                <x-ui.icon name="banknote" :size="16" />{{ $drawerOpen && $drawerFund !== null ? __('sales::sales.desk.drawer_open', ['amount' => $drawerFund->format($locale)]) : __('sales::sales.desk.drawer_closed') }}
            </a>
        @endif
    </div>

    @if ($branchId === null)
        <x-ui.alert tone="warning">{{ __('sales::sales.desk.pick_branch') }}</x-ui.alert>
    @else
        @php $bar = ! $sale && $totals && $hasLine; @endphp
        @if ($error !== '' && ! $hasLine && ! $sale)
            {{-- Sans ligne, le ticket ne montre pas l'erreur (ex. un pro-forma déjà vendu ouvert depuis un lien). --}}
            <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
        @endif
        @if ($quotedDoc)
            @include('sales::partials.quote-done', ['q' => $quotedDoc])
        @else
        <form wire:submit="save" x-data="{ ticketSeen: false }" @class(['grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_24rem]', 'max-lg:pb-20' => $bar])>
            <div class="grid min-w-0 grid-cols-1 gap-4">
                {{-- Le client : son prix en dépend --}}
                @if ($client)
                    <section aria-label="{{ __('sales::sales.desk.client') }}" class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-3.5">
                        <div class="flex items-center gap-3.5">
                            @if ($client->photoUrl)
                                <img src="{{ $client->photoUrl }}" alt="" class="size-13 shrink-0 rounded-full object-cover">
                            @else
                                <span aria-hidden="true" @class(['flex size-13 shrink-0 items-center justify-center rounded-full text-[17px] font-extrabold', 'border-2 border-dashed border-brand bg-brand-soft text-brand-ink' => $isNew, 'bg-surface-sunken text-ink' => ! $isNew])>{{ $initials }}</span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2 text-lg font-extrabold leading-tight">
                                    <span class="min-w-0">{{ $client->name }}</span>
                                    @if ($client->convention)
                                        <span class="rounded-full border border-brand bg-surface px-2 py-0.5 text-[12px] font-bold text-brand-ink">{{ $client->convention->name }}</span>
                                    @endif
                                    @if ($isNew)
                                        <span class="rounded-full bg-success-soft px-2 py-0.5 text-[12px] font-bold text-success">{{ __('sales::sales.desk.new_client_tag') }}</span>
                                    @endif
                                </p>
                                <p class="mt-0.5 text-[14px] text-ink-muted"><span class="font-mono">{{ $client->code }}</span>@if ($status) · <span class="{{ $statusTones[$status->tone] ?? 'text-ink-muted' }}">{{ $status->label }}</span>@endif
                                    @if ($tabDue?->isPositive() && $tabLimit !== null && ! $soldTab) · <a href="{{ $tabUrl }}" wire:navigate class="font-semibold text-ink hover:underline">{{ __('sales::sales.tab.card_line', ['due' => $tabDue->format($locale), 'limit' => $tabLimit->format($locale)]) }}</a>@endif</p>
                                @if ($standing?->coveredUntil && $standing->lastOffer)
                                    <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.start.covered', ['offer' => $standing->lastOffer, 'date' => \App\Modules\Catalog\Presenters\OfferTerms::day($standing->coveredUntil, $locale)]) }}</p>
                                @endif
                            </div>
                            @unless ($sale)
                                <button type="button" wire:click="clearClient" class="shrink-0 text-sm font-bold text-brand-ink hover:underline">{{ __('sales::sales.desk.change_client') }}</button>
                            @endunless
                        </div>
                        @if ($toKnow !== [] || $warnings !== [])
                            <ul aria-label="{{ __('sales::sales.desk.to_know') }}" class="grid gap-1.5">
                                @foreach ($warnings as $warning)
                                    <li class="flex items-start gap-2 rounded-sm border border-danger bg-danger-soft px-2.5 py-1.5 text-[14px] font-semibold"><x-ui.icon name="file-warning" :size="15" class="mt-0.5 text-danger" /><span class="min-w-0">{{ $warning }}</span></li>
                                @endforeach
                                @foreach ($toKnow as $note)
                                    <li class="flex items-start gap-2 rounded-sm border border-brand bg-brand-soft px-2.5 py-1.5 text-[14px] font-semibold"><x-ui.icon name="pin" :size="15" class="mt-0.5 text-brand-ink" /><span class="min-w-0">{{ $note }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @elseif ($walkIn)
                    <section aria-label="{{ __('sales::sales.desk.client') }}" class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3.5 gap-y-1.5 rounded-md border border-line bg-surface p-3.5 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                        <span aria-hidden="true" class="flex size-13 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink"><x-ui.icon name="shopping-bag" :size="22" /></span>
                        <div class="min-w-0">
                            <p class="text-lg font-extrabold leading-tight">{{ __('sales::sales.walk_in.name') }}</p>
                            <p class="mt-0.5 text-[14px] text-ink-muted">{{ __('sales::sales.walk_in.hint') }}</p>
                        </div>
                        @unless ($sale)
                            <button type="button" wire:click="clearClient" class="col-start-2 justify-self-start text-sm font-bold text-brand-ink hover:underline sm:col-start-3">{{ __('sales::sales.walk_in.pick_client') }}</button>
                        @endunless
                    </section>
                @else
                    <section aria-label="{{ __('sales::sales.desk.client') }}" class="grid grid-cols-1 gap-2 rounded-md border border-line bg-surface p-4">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <label for="f-client-search" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.find_client') }}</label>
                            @if ($hasProducts)
                                <button type="button" wire:click="passBy" class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 text-[13px] font-bold hover:border-ink"><x-ui.icon name="shopping-bag" :size="15" />{{ __('sales::sales.walk_in.button') }}</button>
                            @endif
                        </div>
                        <input id="f-client-search" type="search" wire:model.live.debounce.300ms="clientSearch" autocomplete="off" placeholder="{{ __('sales::sales.desk.find_hint') }}" class="{{ $field }}">
                        @if ($matches !== [])
                            <ul class="mt-1 divide-y divide-line rounded-sm border border-line">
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
                            <p class="text-sm text-ink-muted">{{ __('sales::sales.desk.no_client') }}
                                @can('clients.manage')<a href="{{ route('clients.create') }}" wire:navigate class="font-medium text-brand-ink hover:underline">{{ __('sales::sales.desk.new_client') }}</a>@endcan
                            </p>
                        @else
                            <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.client_first') }}</p>
                        @endif
                    </section>
                @endif

                {{-- Les offres, chacune à son meilleur prix pour ce client --}}
                @if ($sale)
                    {{-- Vente encaissée : la monnaie à rendre, puis le reçu (imprimer, WhatsApp, e-mail) et la vente suivante. --}}
                    <section aria-labelledby="sold-title" class="grid grid-cols-1 justify-items-start gap-4 rounded-md border border-line bg-surface p-5 sm:p-7"
                             x-data="{ printed: {{ $receipt?->isCopy() ? 'true' : 'false' }}, print(url) { let f = document.getElementById('ng-print-frame'); if (! f) { f = document.createElement('iframe'); f.id = 'ng-print-frame'; f.title = 'print'; f.setAttribute('aria-hidden', 'true'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0'; document.body.appendChild(f); } f.src = url; this.printed = true; } }">
                      @if ($soldTab && ! $cancelled)
                        {{-- Sur l'ardoise : rien à encaisser, le client paiera plus tard. --}}
                        <span class="flex size-16 items-center justify-center rounded-full bg-brand-soft text-brand-ink"><x-ui.icon name="notebook-pen" :size="30" :stroke="2" /></span>
                        <h2 id="sold-title" class="text-[30px] font-extrabold leading-none ng-condensed">{{ __('sales::sales.tab.desk_done_title', ['name' => $client?->name ?? '']) }}</h2>
                        @if ($tabDue !== null && $tabLimit !== null)
                            <p class="w-full rounded-sm bg-surface-sunken px-4 py-3.5 text-[18px] font-extrabold">{{ __('sales::sales.tab.desk_done_due', ['due' => $tabDue->format($locale), 'limit' => $tabLimit->format($locale)]) }}</p>
                        @endif
                        <p class="text-[16px] leading-snug">{{ __('sales::sales.tab.desk_done_text', ['reference' => $saleRef]) }}</p>
                        <div class="flex flex-wrap gap-2.5">
                            @if ($tabUrl)
                                <a href="{{ $tabUrl }}" wire:navigate class="ng-press inline-flex h-12 items-center gap-2 rounded-sm bg-ink px-4.5 text-[15px] font-extrabold text-ink-inverse"><x-ui.icon name="notebook-pen" :size="18" />{{ __('sales::sales.tab.see_tab') }}</a>
                            @endif
                            <button type="button" wire:click="newSale" class="ng-press inline-flex h-12 items-center rounded-sm border border-line-control bg-surface px-4.5 text-[15px] font-bold hover:border-ink">{{ __('sales::sales.desk.new_sale') }}</button>
                        </div>
                        @if ($canCancel && ! $cancelling)
                            <p class="text-[13px] text-ink-muted">
                                {{ __('sales::sales.cancel.desk_hint', ['time' => $cancelUntil]) }}
                                <button type="button" wire:click="openCancel" class="font-bold text-danger underline-offset-2 hover:underline">{{ __('sales::sales.cancel.button') }}</button>
                            </p>
                        @elseif ($canCancel)
                            <div role="group" aria-labelledby="desk-cancel-title" class="grid w-full gap-3 rounded-sm border-2 border-danger/40 bg-danger-soft/40 p-4">
                                <p id="desk-cancel-title" class="text-[16px] font-extrabold">{{ __('sales::sales.cancel.title') }}</p>
                                <p class="text-[14px] leading-snug">{{ __('sales::sales.tab.desk_cancel_explain') }}</p>
                                <fieldset>
                                    <legend class="mb-1.5 text-[13px] font-bold">{{ __('sales::sales.refund.why') }}</legend>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($cancelReasons as $why)
                                            <button type="button" wire:click="pickCancelWhy('{{ $why->value }}')" aria-pressed="{{ $cancelWhy === $why->value ? 'true' : 'false' }}"
                                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3 py-1.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $cancelWhy === $why->value, 'border-line-control bg-surface hover:border-ink' => $cancelWhy !== $why->value])>{{ $why->label() }}</button>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @if ($cancelWhy === 'other')
                                    <x-ui.input name="cancelOther" wire:model="cancelOther" :label="__('sales::sales.refund.other_label')" />
                                @endif
                                @if ($cancelError !== '')
                                    <p role="alert" class="text-[13px] font-bold text-danger">{{ $cancelError }}</p>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button variant="danger" wire:click="cancelSale" wire:loading.attr="disabled" wire:target="cancelSale" :disabled="$cancelWhy === ''">{{ __('sales::sales.cancel.confirm') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="$set('cancelling', false)">{{ __('sales::sales.cancel.keep') }}</x-ui.button>
                                </div>
                            </div>
                        @endif
                        <a href="{{ route('sales.show', $sale->public_id) }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.desk.see_sale_ref', ['reference' => $saleRef]) }}</a>
                      @elseif ($cancelled)
                        {{-- Annulée par le vendeur : ce qu'il rend au client, puis la vente suivante. --}}
                        <span class="flex size-16 items-center justify-center rounded-full bg-danger-soft text-danger"><x-ui.icon name="x" :size="32" :stroke="2" /></span>
                        <h2 id="sold-title" class="text-[30px] font-extrabold leading-none ng-condensed">{{ __('sales::sales.cancel.done_title') }}</h2>
                        @if ($giveBack !== [])
                            <p class="w-full rounded-sm bg-warning-soft px-4 py-3.5 text-[20px] font-extrabold">{{ __('sales::sales.cancel.give_back', ['what' => implode(', ', $giveBack)]) }}</p>
                        @endif
                        <p class="text-[16px] leading-snug">{{ __('sales::sales.cancel.done_text', ['reference' => $saleRef]) }}</p>
                        <button type="button" wire:click="newSale" class="ng-press inline-flex h-12 items-center rounded-sm bg-ink px-4.5 text-[15px] font-extrabold text-ink-inverse">{{ __('sales::sales.desk.new_sale') }}</button>
                        <a href="{{ route('sales.show', $sale->public_id) }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.desk.see_sale_ref', ['reference' => $saleRef]) }}</a>
                      @else
                        <span class="flex size-16 items-center justify-center rounded-full bg-success-soft text-success"><x-ui.icon name="check" :size="32" :stroke="2" /></span>
                        <h2 id="sold-title" class="text-[30px] font-extrabold leading-none ng-condensed">{{ $gift ? __('sales::sales.desk.gift_done') : __('sales::sales.desk.collected', ['total' => $sale->total()->format($locale)]) }}</h2>
                        @if ($sale->change_minor > 0)
                            <p class="w-full rounded-sm bg-warning-soft px-4 py-3.5 text-[20px] font-extrabold">{{ __('sales::sales.desk.give_back', ['amount' => $sale->change()->format($locale)]) }}</p>
                        @endif
                        <p class="text-[16px]">{{ __('sales::sales.desk.collected_text', ['reference' => $saleRef]) }}</p>
                        <p class="flex items-start gap-2 text-[14px] {{ $emailTo !== null && ($emailAuto || $emailedTo !== '') ? 'text-success' : 'text-ink-muted' }}">
                            <x-ui.icon name="mail" :size="18" class="mt-px shrink-0" />
                            <span>{{ match (true) {
                                $emailTo !== null && ($emailAuto || $emailedTo !== '') => __('sales::sales.desk.receipt_mailed', ['email' => $emailTo]),
                                $emailTo !== null => __('sales::sales.desk.receipt_mail_off'),
                                $sale->person_id === null => __('sales::sales.desk.receipt_no_mail_walk_in'),
                                default => __('sales::sales.desk.receipt_no_mail'),
                            } }}</span>
                        </p>
                        @if ($soldApprover !== '')
                            <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.change.confirmed_by', ['name' => $soldApprover]) }}</p>
                        @endif
                        <div class="flex flex-wrap gap-2.5">
                            <button type="button" x-on:click="print('{{ $printUrl }}')" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm bg-ink px-4.5 text-[15px] font-extrabold text-ink-inverse">
                                <x-ui.icon name="printer" :size="18" /><span x-text="printed ? @js(__('sales::sales.receipt.reprint')) : @js(__('sales::sales.receipt.print'))">{{ $receipt?->isCopy() ? __('sales::sales.receipt.reprint') : __('sales::sales.receipt.print') }}</span>
                            </button>
                            <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm border border-line-control bg-surface px-4.5 text-[15px] font-bold hover:border-ink">
                                <x-ui.icon name="message-circle" :size="18" />{{ __('sales::sales.receipt.whatsapp_button') }}
                            </a>
                            @if ($emailTo !== null && ! $emailAuto && $emailedTo === '')
                                <button type="button" wire:click="emailReceipt" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm border border-line-control bg-surface px-4.5 text-[15px] font-bold hover:border-ink">
                                    <x-ui.icon name="mail" :size="18" />{{ __('sales::sales.receipt.email_button') }}
                                </button>
                            @endif
                            <button type="button" wire:click="newSale" class="ng-press inline-flex h-12 items-center rounded-sm border border-line-control bg-surface px-4.5 text-[15px] font-bold hover:border-ink">{{ __('sales::sales.desk.new_sale') }}</button>
                        </div>
                        <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.whatsapp_hint') }}</p>
                        @if ($canCancel && ! $cancelling)
                            <p class="text-[13px] text-ink-muted">
                                {{ __('sales::sales.cancel.desk_hint', ['time' => $cancelUntil]) }}
                                <button type="button" wire:click="openCancel" class="font-bold text-danger underline-offset-2 hover:underline">{{ __('sales::sales.cancel.button') }}</button>
                            </p>
                        @elseif ($canCancel)
                            {{-- Pas de <form> ici : tout le ticket en est déjà un (« Encaisser »). --}}
                            <div role="group" aria-labelledby="desk-cancel-title" class="grid w-full gap-3 rounded-sm border-2 border-danger/40 bg-danger-soft/40 p-4">
                                <p id="desk-cancel-title" class="text-[16px] font-extrabold">{{ __('sales::sales.cancel.title') }}</p>
                                <p class="text-[14px] leading-snug">{{ $sale->paid()->isPositive() ? __('sales::sales.cancel.explain', ['amount' => $sale->paid()->format($locale)]) : __('sales::sales.cancel.explain_free') }}</p>
                                <fieldset>
                                    <legend class="mb-1.5 text-[13px] font-bold">{{ __('sales::sales.refund.why') }}</legend>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($cancelReasons as $why)
                                            <button type="button" wire:click="pickCancelWhy('{{ $why->value }}')" aria-pressed="{{ $cancelWhy === $why->value ? 'true' : 'false' }}"
                                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3 py-1.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $cancelWhy === $why->value, 'border-line-control bg-surface hover:border-ink' => $cancelWhy !== $why->value])>{{ $why->label() }}</button>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @if ($cancelWhy === 'other')
                                    <x-ui.input name="cancelOther" wire:model="cancelOther" :label="__('sales::sales.refund.other_label')" />
                                @endif
                                @if ($cancelError !== '')
                                    <p role="alert" class="text-[13px] font-bold text-danger">{{ $cancelError }}</p>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button variant="danger" wire:click="cancelSale" wire:loading.attr="disabled" wire:target="cancelSale" :disabled="$cancelWhy === ''">{{ __('sales::sales.cancel.confirm') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="$set('cancelling', false)">{{ __('sales::sales.cancel.keep') }}</x-ui.button>
                                </div>
                            </div>
                        @endif
                        <a href="{{ route('sales.show', $sale->public_id) }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.desk.see_sale_ref', ['reference' => $saleRef]) }}</a>
                      @endif
                    </section>
                @elseif (! $hasOffers && ! $hasProducts)
                    <p class="rounded-md border border-line bg-surface p-4 text-ink-muted">{{ __('sales::sales.desk.no_offers') }}</p>
                @else
                    <div class="grid grid-cols-1 gap-1.5">
                        <label class="flex h-12 items-center gap-2.5 rounded-sm border border-line-control bg-surface px-3.5 text-ink-muted focus-within:border-ink">
                            <x-ui.icon name="search" :size="18" class="shrink-0" />
                            <span class="sr-only">{{ __('sales::sales.desk.search_label') }}</span>
                            <input id="f-offer-search" type="search" wire:model.live.debounce.250ms="offerSearch" wire:keydown.enter.prevent="scan" autocomplete="off" placeholder="{{ $hasProducts ? __('sales::sales.desk.search_any') : __('sales::sales.desk.search_offer') }}"
                                   class="h-full min-w-0 flex-1 border-0 bg-transparent text-[15px] font-medium text-ink outline-none placeholder:text-ink-muted">
                        </label>
                        @if ($scanMessage !== '')
                            <p role="status" class="text-[13px] font-semibold text-danger">{{ $scanMessage }}</p>
                        @endif
                    </div>

                    @if ($hasProducts)
                        <div role="group" aria-label="{{ __('sales::sales.desk.shelf.label') }}" class="-mx-1 flex min-w-0 gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:thin]">
                            @foreach ($shelves as $chip)
                                <button type="button" wire:key="shelf-{{ $chip['key'] }}" wire:click="pickShelf('{{ $chip['key'] }}')" aria-pressed="{{ $shelf === $chip['key'] ? 'true' : 'false' }}"
                                        @class(['ng-press inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $shelf === $chip['key'], 'border-line-control bg-surface hover:border-ink' => $shelf !== $chip['key']])>
                                    {{ $chip['label'] }}
                                    <span @class(['tabular-nums', 'text-brand' => $shelf === $chip['key'], 'text-brand-ink' => $shelf !== $chip['key']])>{{ $chip['count'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($walkIn && $hasOffers)
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[14px] text-ink-muted"><x-ui.icon name="info" :size="15" class="shrink-0" />{{ __('sales::sales.walk_in.offers_need_client') }}
                            <button type="button" wire:click="clearClient" class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.walk_in.pick_client') }}</button></p>
                    @endif

                    @if ($tiles === [] && $productTiles === [] && trim($offerSearch) !== '')
                        <p class="text-[14px] text-ink-muted">{{ __('sales::sales.desk.no_match', ['term' => trim($offerSearch)]) }}</p>
                    @endif
                    @if ($showOffers && $tiles !== [])
                        @if ($hasProducts)
                            <h2 class="-mb-1 text-[15px] font-extrabold">{{ __('sales::sales.desk.shelf.offers') }}</h2>
                        @endif
                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-[repeat(auto-fill,minmax(11.5rem,1fr))]">
                            @foreach ($tiles as $t)
                                <button type="button" wire:key="tile-{{ $t['offer'] }}" wire:click="pickOffer('{{ $t['offer'] }}')" aria-pressed="{{ $picked === $t['offer'] ? 'true' : 'false' }}" @disabled($t['off'])
                                        @class(['ng-press flex min-h-28 min-w-0 flex-col items-start gap-1.5 rounded-md border-2 p-3 text-left',
                                            'border-ink bg-surface' => $picked === $t['offer'],
                                            'border-line bg-surface hover:border-line-control' => $picked !== $t['offer'] && ! $t['off'],
                                            'cursor-not-allowed border-line bg-surface-sunken text-ink-muted' => $t['off']])>
                                    <span class="flex w-full min-w-0 items-center gap-2">
                                        <span @class(['flex size-6.5 shrink-0 items-center justify-center rounded-xs',
                                            'bg-line text-ink-muted' => $t['off'],
                                            'bg-ink text-ink-inverse' => ! $t['off'] && $t['kind'] === 'membership',
                                            'bg-brand-soft text-brand-ink' => ! $t['off'] && $t['kind'] === 'pass',
                                            'bg-surface-sunken text-ink' => ! $t['off'] && $t['kind'] === 'single',
                                            'bg-success-soft text-success' => ! $t['off'] && $t['kind'] === 'trial'])><x-ui.icon :name="$t['icon']" :size="15" /></span>
                                        <span class="min-w-0 flex-1 text-[16px] font-extrabold leading-tight">{{ $t['name'] }}</span>
                                    </span>
                                    <span @class(['text-[13px]', 'text-ink-muted' => true])>@if ($t['multi']){{ __('sales::sales.desk.from') }} @endif<b @class(['text-[16px] tabular-nums', 'text-ink' => ! $t['off']])>{{ $t['from'] }}</b></span>
                                    @if ($t['badge'])
                                        <span class="max-w-full truncate rounded-full px-2 py-0.5 text-[12px] font-bold {{ $tones[$t['badge']['tone']] ?? $tones['muted'] }}">{{ $t['badge']['text'] }}</span>
                                    @endif
                                    @if ($t['next'])
                                        <span class="text-[12px] font-semibold text-warning">{{ $t['next'] }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @if ($showOffers && $pickedTile && $pickedTile['multi'])
                        <section aria-label="{{ __('sales::sales.desk.which_duration', ['name' => $pickedTile['name']]) }}" class="grid grid-cols-1 gap-2.5 rounded-md border border-line bg-surface p-3.5">
                            <p class="text-[15px] font-extrabold">{{ __('sales::sales.desk.which_duration', ['name' => $pickedTile['name']]) }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($pickedTile['durations'] as $d)
                                    <button type="button" wire:key="dur-{{ $d['publicId'] }}" wire:click="pickDuration('{{ $d['publicId'] }}')" aria-pressed="{{ $currentOffer === $d['publicId'] ? 'true' : 'false' }}"
                                            @class(['ng-press flex min-w-32 flex-col items-start gap-0.5 rounded-sm border-2 px-3.5 py-2.5 text-left',
                                                'border-ink bg-surface' => $currentOffer === $d['publicId'],
                                                'border-line bg-surface-sunken/40 hover:border-line-control' => $currentOffer !== $d['publicId']])>
                                        <span class="text-[14px] font-bold">{{ $d['label'] }}</span>
                                        @if ($d['was'])<s class="text-[12px] text-ink-muted">{{ $d['was'] }}</s>@endif
                                        <span @class(['text-[17px] font-extrabold tabular-nums', 'text-brand-ink' => $d['reduced']])>{{ $d['price'] }}</span>
                                        @if ($d['why'] !== '')<span class="text-[12px] text-ink-muted">{{ $d['why'] }}</span>@endif
                                        @if ($d['next'])<span class="text-[12px] font-semibold text-warning">{{ $d['next'] }}</span>@endif
                                    </button>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    {{-- Commence : à la suite par défaut ; ce que coûte chaque autre choix se voit avant d'encaisser. --}}
                    @if ($showOffers && $activeLine && $activeLine['quote'] && $activeLine['dated'])
                        @php
                            $al = $activeLine;
                            $offerName = $al['quote']->offer->name;
                            $d = fn (string $day): string => \Carbon\CarbonImmutable::parse($day)->settings(['locale' => $locale])->isoFormat('ddd D MMM');
                            $card = 'ng-press grid min-w-0 content-start gap-1 rounded-md border-2 p-3 text-left';
                            $on = 'border-ink bg-brand-soft/50';
                            $off = 'border-line bg-surface hover:border-line-control';
                            $sketch = \App\Modules\Sales\Presenters\StartSketch::of($standing, $today, $al['start'], $al['end'], $al['gap'],
                                $standing?->lastOffer ?? __('sales::sales.desk.start.paid'),
                                __('sales::sales.desk.start.sketch_next', ['offer' => $offerName, 'from' => $d($al['start']), 'to' => $al['end'] ? $d($al['end']) : '']), $al['change']);
                            $tooFar = $al['max'] !== null && $al['start'] > $al['max'];
                            $inPast = $al['start'] < $today;
                        @endphp
                        <section aria-labelledby="start-title" wire:key="start-{{ $al['index'] }}" x-data class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-3.5 sm:p-4">
                            <p id="start-title" class="text-[15px] font-extrabold">{{ __('sales::sales.desk.start.title') }}@if (count($ticket) > 1) <span class="font-semibold text-ink-muted">· {{ $offerName }}</span>@endif</p>
                            <div role="group" aria-labelledby="start-title" @class(['relative grid grid-cols-1 gap-2', 'sm:grid-cols-2 2xl:grid-cols-4' => $change, 'sm:grid-cols-3' => ! $change])>
                                @if ($al['after'])
                                    <button type="button" wire:click="startAfter({{ $al['index'] }})" aria-pressed="{{ $al['afterOn'] ? 'true' : 'false' }}" class="{{ $card }} {{ $al['afterOn'] ? $on : $off }}">
                                        <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                            <span class="text-[15px] font-extrabold leading-tight">{{ __('sales::sales.desk.start.after', ['date' => $d($al['after'])]) }}</span>
                                            <span class="rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-bold text-success">{{ __('sales::sales.desk.start.advised') }}</span>
                                        </span>
                                        <span class="text-[13px] text-ink-muted">{{ $standing?->lastOffer ? __('sales::sales.desk.start.after_hint', ['offer' => $standing->lastOffer]) : __('sales::sales.desk.start.after_hint_plain') }}</span>
                                    </button>
                                @endif
                                <button type="button" wire:click="startToday({{ $al['index'] }})" aria-pressed="{{ $al['today'] ? 'true' : 'false' }}" class="{{ $card }} {{ $al['today'] ? $on : $off }}">
                                    <span class="text-[15px] font-extrabold leading-tight">{{ __('sales::sales.desk.start_now') }}</span>
                                    @if ($al['lostToday'] > 0)
                                        <span class="text-[13px] font-semibold text-danger">{{ trans_choice('sales::sales.desk.start.today_lost', $al['lostToday'], ['count' => $al['lostToday']]) }}</span>
                                    @else
                                        <span class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.start.today_hint') }}</span>
                                    @endif
                                </button>
                                @if ($change)
                                    {{-- Changer de formule : commence aujourd'hui, les jours payés restants deviennent un avoir. --}}
                                    <button type="button" wire:click="startChange({{ $al['index'] }})" aria-pressed="{{ $al['change'] ? 'true' : 'false' }}" @disabled($changeRefusal !== null)
                                            class="{{ $card }} {{ $al['change'] ? $on : $off }} disabled:cursor-not-allowed disabled:border-line disabled:bg-surface-sunken/50">
                                        <span @class(['flex items-center gap-1.5 text-[15px] font-extrabold leading-tight', 'text-ink-muted' => $changeRefusal !== null])><x-ui.icon name="repeat" :size="16" />{{ __('sales::sales.desk.change.card') }}</span>
                                        @if ($changeRefusal !== null)
                                            <span class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.change.off.'.$changeRefusal, ['price' => $change->paid?->format($locale) ?? '']) }}</span>
                                        @else
                                            <span class="text-[13px] font-semibold text-success">{{ trans_choice('sales::sales.desk.change.card_hint', $change->right->creditDays, ['count' => $change->right->creditDays, 'amount' => $change->credit->format($locale)]) }}</span>
                                        @endif
                                    </button>
                                @endif
                                <button type="button" x-on:click="$refs.day.showPicker ? $refs.day.showPicker() : $refs.day.focus()" aria-pressed="{{ $al['custom'] ? 'true' : 'false' }}" class="{{ $card }} {{ $al['custom'] ? $on : $off }}">
                                    <span class="flex items-center gap-1.5 text-[15px] font-extrabold leading-tight"><x-ui.icon name="calendar" :size="16" />{{ $al['custom'] ? __('sales::sales.desk.start_on_day', ['date' => $d($al['start'])]) : __('sales::sales.desk.start_other') }}</span>
                                    <span class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.start.other_hint', ['date' => $d((string) $al['max'])]) }}</span>
                                </button>
                                <input type="date" x-ref="day" wire:model.live="lines.{{ $al['index'] }}.startsOn" min="{{ $today }}" max="{{ $al['max'] }}" tabindex="-1" aria-label="{{ __('sales::sales.desk.start_other') }}"
                                       class="pointer-events-none absolute size-px opacity-0">
                            </div>

                            @if ($sketch && ($standing?->coverage !== [] || $al['start'] !== $today))
                                {{-- Schéma : déjà payé (gris), nouvel abonnement (orange), jours perdus ou non couverts, aujourd'hui. --}}
                                <div class="relative mt-1 h-[4.25rem]" aria-hidden="true">
                                    @foreach ($sketch['paid'] as $bar)
                                        <span class="absolute top-0 flex h-6 min-w-0 items-center overflow-hidden rounded-xs bg-line px-2 text-[12px] font-bold whitespace-nowrap text-ink [--ng-halo:var(--ng-line)]" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%"><span class="relative z-10 truncate ng-halo">{{ $bar['label'] }}</span></span>
                                    @endforeach
                                    @foreach ($sketch['lost'] as $bar)
                                        <span class="absolute top-0 h-6 rounded-xs border-2 border-danger ng-hatch-danger" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%"></span>
                                    @endforeach
                                    @foreach ($sketch['credit'] as $bar)
                                        <span class="absolute top-0 flex h-6 items-center justify-center overflow-hidden rounded-xs border-2 border-dashed border-success bg-success-soft text-[11px] font-extrabold text-success" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%">{{ $bar['width'] >= 9 ? __('sales::sales.desk.change.sketch') : '' }}</span>
                                    @endforeach
                                    @if ($sketch['gap'])
                                        <span class="absolute top-[2.25rem] h-6 rounded-xs border-2 border-dashed border-warning bg-warning-soft" style="left: {{ $sketch['gap']['left'] }}%; width: {{ $sketch['gap']['width'] }}%"></span>
                                    @endif
                                    <span class="absolute top-[2.25rem] flex h-6 min-w-0 items-center overflow-hidden rounded-xs bg-brand px-2 text-[12px] font-bold whitespace-nowrap text-on-brand [--ng-halo:var(--ng-brand)]" style="left: {{ $sketch['next']['left'] }}%; width: {{ $sketch['next']['width'] }}%"><span class="relative z-10 truncate ng-halo">{{ $sketch['next']['label'] }}</span></span>
                                    <span class="absolute -top-1 bottom-0 z-[1] w-0.5 bg-ink" style="left: {{ $sketch['today'] }}%"></span>
                                </div>
                            @endif

                            @if ($inPast)
                                <div role="alert" class="flex items-start gap-2.5 rounded-sm border border-danger bg-danger-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="circle-alert" :size="18" class="mt-0.5 text-danger" />
                                    <p class="font-bold text-danger">{{ __('sales::sales.errors.start_in_past') }}</p>
                                </div>
                            @elseif ($tooFar)
                                <div role="alert" class="flex items-start gap-2.5 rounded-sm border border-danger bg-danger-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="circle-alert" :size="18" class="mt-0.5 text-danger" />
                                    <p class="font-bold text-danger">{{ __('sales::sales.desk.start.too_far', ['date' => $d((string) $al['max'])]) }}</p>
                                </div>
                            @elseif ($al['change'] && $change)
                                @php $notCredited = max(0, $change->right->leftDays - $change->right->creditDays); @endphp
                                <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2.5 gap-y-2 rounded-sm border border-success/40 bg-success-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="repeat" :size="18" class="mt-0.5 text-success" />
                                    <div class="min-w-0">
                                        <p class="font-extrabold text-success">{{ __('sales::sales.desk.change.title', ['amount' => $change->credit->format($locale)]) }}</p>
                                        <p class="mt-0.5">{{ trans_choice('sales::sales.desk.change.text', $change->right->creditDays, ['count' => $change->right->creditDays, 'old' => $change->right->offerName, 'offer' => $offerName, 'to' => $al['end'] ? $d($al['end']) : '']) }}</p>
                                        @if ($notCredited > 0)
                                            <p class="mt-1 text-[13px] text-ink-muted">{{ trans_choice('sales::sales.desk.change.bonus', $notCredited, ['count' => $notCredited]) }}</p>
                                        @endif
                                    </div>
                                    @if ($needsApproval)
                                        {{-- À l'accueil : le gérant confirme sur place avec son code de poste, sans se connecter. --}}
                                        <div class="col-start-2 grid grid-cols-1 gap-2 rounded-sm border border-line bg-surface p-3" wire:key="approval">
                                            @if ($approvedName !== '')
                                                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[14px] font-bold text-success"><x-ui.icon name="circle-check" :size="17" />{{ __('sales::sales.desk.change.approved', ['name' => $approvedName]) }}
                                                    <button type="button" wire:click="clearApproval" class="text-[13px] font-semibold text-ink-muted hover:text-ink hover:underline">{{ __('sales::sales.desk.change.approved_clear') }}</button></p>
                                            @elseif ($approvers === [])
                                                <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="key-round" :size="16" class="mt-0.5 shrink-0 text-ink-muted" /><span class="min-w-0">{{ __('sales::sales.desk.change.no_manager') }}</span></p>
                                            @else
                                                <p class="flex items-center gap-2 text-[14px] font-extrabold"><x-ui.icon name="key-round" :size="16" />{{ __('sales::sales.desk.change.manager_title') }}</p>
                                                <p class="-mt-1 text-[13px] text-ink-muted">{{ __('sales::sales.desk.change.manager_text') }}</p>
                                                <div class="grid grid-cols-1 gap-2 min-[30rem]:grid-cols-[minmax(0,1fr)_8rem_auto]">
                                                    <label class="sr-only" for="f-approver">{{ __('sales::sales.desk.change.manager_pick') }}</label>
                                                    <select id="f-approver" wire:model="approverId" class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                                                        <option value="">{{ __('sales::sales.desk.change.manager_pick') }}</option>
                                                        @foreach ($approvers as $id => $name)
                                                            <option value="{{ $id }}">{{ $name }}</option>
                                                        @endforeach
                                                    </select>
                                                    <label class="sr-only" for="f-approval-pin">{{ __('sales::sales.desk.change.pin') }}</label>
                                                    <input id="f-approval-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" wire:model="approvalPin" wire:keydown.enter.prevent="approveChange" placeholder="{{ __('sales::sales.desk.change.pin') }}"
                                                           class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-center text-[17px] tracking-[0.3em] placeholder:text-[14px] placeholder:tracking-normal focus:border-ink focus:outline-none">
                                                    <button type="button" wire:click="approveChange" wire:loading.attr="disabled" wire:target="approveChange" class="ng-press h-11 rounded-sm bg-ink px-4 text-[14px] font-bold text-ink-inverse disabled:opacity-50">{{ __('sales::sales.desk.change.confirm') }}</button>
                                                </div>
                                                @if ($approvalError !== '')
                                                    <p role="alert" class="text-[13px] font-bold text-danger">{{ $approvalError }}</p>
                                                @endif
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @elseif ($al['lost'] > 0)
                                <div role="alert" class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2.5 gap-y-2 rounded-sm border border-danger bg-danger-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="circle-alert" :size="18" class="mt-0.5 text-danger" />
                                    <div class="min-w-0">
                                        <p class="font-extrabold text-danger">{{ trans_choice('sales::sales.desk.start.lost_title', $al['lost'], ['count' => $al['lost'], 'name' => $client?->name ?? '']) }}</p>
                                        <p class="mt-0.5">{{ __('sales::sales.desk.start.lost_text', ['from' => $d($al['start']), 'to' => $d((string) $standing?->coveredUntil)]) }}</p>
                                    </div>
                                    @if ($al['after'] || ($change && $changeRefusal === null))
                                        <div class="col-start-2 flex flex-wrap gap-2">
                                            @if ($al['after'])
                                                <button type="button" wire:click="startAfter({{ $al['index'] }})" class="ng-press inline-flex min-h-10 items-center rounded-sm border border-line-control bg-surface px-3.5 py-1.5 text-left text-[14px] leading-snug font-bold hover:border-ink">{{ __('sales::sales.desk.start.use_after', ['date' => $d($al['after'])]) }}</button>
                                            @endif
                                            @if ($change && $changeRefusal === null)
                                                <button type="button" wire:click="startChange({{ $al['index'] }})" class="ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm bg-ink px-3.5 py-1.5 text-left text-[14px] leading-snug font-bold text-ink-inverse"><x-ui.icon name="repeat" :size="15" />{{ __('sales::sales.desk.change.use', ['amount' => $change->credit->format($locale)]) }}</button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @elseif ($al['afterOn'])
                                <div class="flex items-start gap-2.5 rounded-sm border border-success/40 bg-success-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="check" :size="18" class="mt-0.5 text-success" />
                                    <div class="min-w-0">
                                        <p class="font-extrabold text-success">{{ __('sales::sales.desk.start.none_lost') }}</p>
                                        <p class="mt-0.5">{{ $al['end'] ? __('sales::sales.desk.start.none_lost_text', ['offer' => $offerName, 'from' => $d($al['start']), 'to' => $d($al['end'])]) : __('sales::sales.desk.start.none_lost_open', ['offer' => $offerName, 'from' => $d($al['start'])]) }}</p>
                                    </div>
                                </div>
                            @elseif ($al['gap'] && ($standing?->coverage ?? []) !== [])
                                @php $gapDays = (int) \Carbon\CarbonImmutable::parse($al['gap'][0])->diffInDays(\Carbon\CarbonImmutable::parse($al['gap'][1])) + 1; @endphp
                                <div role="status" class="flex items-start gap-2.5 rounded-sm border border-warning bg-warning-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="circle-alert" :size="18" class="mt-0.5 text-warning" />
                                    <div class="min-w-0">
                                        <p class="font-extrabold">{{ trans_choice('sales::sales.desk.start.gap_title', $gapDays, ['count' => $gapDays, 'name' => $client?->name ?? '']) }}</p>
                                        <p class="mt-0.5">{{ __('sales::sales.desk.start.gap_text', ['from' => $d($al['gap'][0]), 'to' => $d($al['gap'][1])]) }}</p>
                                    </div>
                                </div>
                            @elseif ($al['start'] > $today)
                                <div role="status" class="flex items-start gap-2.5 rounded-sm border border-line bg-info-soft px-3.5 py-3 text-[14px]">
                                    <x-ui.icon name="calendar-clock" :size="18" class="mt-0.5 text-info" />
                                    <p class="min-w-0">{{ __('sales::sales.desk.start.presale_text', ['date' => $d($al['start'])]) }}</p>
                                </div>
                            @endif
                        </section>
                    @endif

                    {{-- Les produits de la salle : les plus vendus d'abord, avec leur stock --}}
                    @if ($productTiles !== [])
                        <h2 class="-mb-1 text-[15px] font-extrabold">{{ __('sales::sales.desk.products_title') }}</h2>
                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-[repeat(auto-fill,minmax(11.5rem,1fr))]">
                            @foreach ($productTiles as $p)
                                <button type="button" wire:key="product-{{ $p['id'] }}" wire:click="addProduct('{{ $p['id'] }}')" aria-label="{{ __('sales::sales.desk.add_product', ['name' => $p['name'], 'price' => $p['price']]) }}"
                                        @class(['ng-press relative flex min-w-0 flex-col items-start gap-2 rounded-md border-2 bg-surface p-3 text-left',
                                            'border-ink' => $p['inBasket'] > 0,
                                            'border-line hover:border-line-control' => $p['inBasket'] === 0])>
                                    @if ($p['inBasket'] > 0)
                                        <span class="absolute -top-2 -right-2 flex size-6.5 items-center justify-center rounded-full bg-ink text-[13px] font-extrabold text-ink-inverse tabular-nums" aria-hidden="true">{{ $p['inBasket'] }}</span>
                                    @endif
                                    @if ($p['photo'])
                                        <img src="{{ $p['photo'] }}" alt="" loading="lazy" class="size-12 rounded-sm border border-line bg-white object-contain">
                                    @else
                                        <span aria-hidden="true" class="flex size-12 items-center justify-center rounded-sm bg-surface-sunken text-ink-muted"><x-ui.icon :name="$p['icon']" :size="22" /></span>
                                    @endif
                                    <span class="line-clamp-2 min-h-[2.5rem] text-[15px] font-bold leading-tight">{{ $p['name'] }}</span>
                                    <span class="flex w-full flex-wrap items-baseline justify-between gap-x-2">
                                        <b class="text-[16px] font-extrabold tabular-nums">{{ $p['price'] }}</b>
                                        <span @class(['text-[12px] tabular-nums', 'text-ink-muted' => $p['state'] === 'ok', 'font-bold text-warning' => $p['state'] === 'low', 'font-bold text-danger' => $p['state'] === 'negative'])>
                                            {{ match ($p['state']) { 'negative' => __('sales::sales.desk.stock_negative', ['count' => "\u{2212}".abs($p['stock'])]), 'low' => __('sales::sales.desk.stock_low', ['count' => $p['stock']]), default => __('sales::sales.desk.stock_ok', ['count' => $p['stock']]) } }}
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                @endif
            </div>

            {{-- Le ticket --}}
            <aside id="ticket" x-ref="ticket" x-intersect:enter="ticketSeen = true" x-intersect:leave="ticketSeen = false" aria-label="{{ __('sales::sales.desk.ticket') }}" class="grid scroll-mt-20 grid-cols-1 overflow-hidden rounded-md border border-line bg-surface lg:sticky lg:top-20">
                @if ($sale)
                    {{-- Le reçu tel qu'il s'imprime (aperçu), avec son QR code. --}}
                    @php $paper = $tabPaper ?? $receipt; @endphp
                    <p class="px-4 pt-3.5 text-[12px] font-bold uppercase tracking-wider text-ink-muted">{{ $tabPaper ? __('sales::sales.tab.desk_paper') : __('sales::sales.desk.receipt_preview') }}</p>
                    <div class="flex justify-center overflow-hidden bg-surface-sunken px-3 py-5">
                        <div @class(['shadow-[0_18px_30px_-22px_rgb(29_29_27/0.55)]', 'origin-top scale-[0.45] -mb-[60%] w-[190mm]' => ! $paper->layout->format->isThermal()])>
                            @include('sales::partials.receipt-paper', ['r' => $paper])
                        </div>
                    </div>
                @else
                    <p class="px-4 pt-3.5 text-[12px] font-bold uppercase tracking-wider text-ink-muted">{{ __('sales::sales.desk.ticket') }}</p>
                    <ul class="grid grid-cols-1 divide-y divide-line">
                        @foreach ($ticket as $row)
                            @php
                                $q = $row['quote'];
                            @endphp
                            @continue($q === null && ($basketRows !== [] || $walkIn))
                            <li wire:key="line-{{ $row['index'] }}" @class(['grid grid-cols-1 gap-2 px-4 py-3', 'bg-brand-soft/40' => $row['active'] && count($ticket) > 1])>
                                <div class="flex items-start gap-2">
                                    <button type="button" wire:click="editLine({{ $row['index'] }})" class="min-w-0 flex-1 text-left">
                                        <span @class(['block text-[17px] font-extrabold leading-tight', 'text-ink-muted' => $q === null])>{{ $q ? $q->offer->name : ($row['active'] && $pickedTile && $pickedTile['multi'] ? __('sales::sales.desk.pick_duration') : ($hasProducts ? __('sales::sales.desk.pick_item') : __('sales::sales.desk.pick_offer'))) }}</span>
                                        @if ($row['period'] !== '')<span class="mt-0.5 block text-[13px] text-ink-muted">{{ $row['period'] }}</span>@endif
                                    </button>
                                    @if (count($ticket) > 1)
                                        <button type="button" wire:click="removeLine({{ $row['index'] }})" class="shrink-0 rounded-xs p-1 text-ink-muted hover:bg-surface-sunken hover:text-danger" aria-label="{{ __('sales::sales.desk.remove') }}"><x-ui.icon name="x" :size="16" /></button>
                                    @endif
                                </div>

                                @if ($q && $walkIn)
                                    <div role="alert" class="rounded-sm bg-danger-soft px-2.5 py-2 text-[13px] text-danger">
                                        <p class="font-bold">{{ __('sales::sales.errors.offer_needs_client') }}</p>
                                        <p class="mt-0.5">{{ __('sales::sales.walk_in.offer_hint') }}</p>
                                    </div>
                                @endif
                                @if ($q && $row['dated'])
                                    {{-- Le début se choisit dans « Commence » ; ici, ce qu'il coûte, d'un coup d'œil. --}}
                                    @if ($row['lost'] > 0)
                                        <p class="-mt-1 flex items-center gap-1.5 text-[13px] font-bold text-danger"><x-ui.icon name="circle-alert" :size="14" />{{ trans_choice('sales::sales.desk.start.lost_short', $row['lost'], ['count' => $row['lost']]) }}</p>
                                    @elseif ($row['afterOn'])
                                        <p class="-mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-success"><x-ui.icon name="check" :size="14" />{{ __('sales::sales.desk.start.after_short') }}</p>
                                    @elseif ($row['gap'])
                                        <p class="-mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-warning"><x-ui.icon name="calendar-clock" :size="14" />{{ __('sales::sales.desk.start.presale_short', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::day($row['start'], $locale)]) }}</p>
                                    @endif
                                @endif

                                @if ($q)
                                    <dl class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 text-[14px] tabular-nums">
                                        <dt class="text-ink-muted">{{ __('sales::sales.desk.list_price') }}</dt><dd class="text-right text-ink-muted">{{ $q->offer->price->format($locale) }}</dd>
                                        @if ($q->isReduced())
                                            <dt class="min-w-0"><span class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand-soft px-2 py-0.5 text-[13px] font-bold text-brand-ink"><x-ui.icon :name="$q->isPromotion() ? 'percent' : 'shield'" :size="13" class="shrink-0" /><span class="truncate">{{ $q->label }}</span></span></dt>
                                            <dd class="text-right font-bold text-brand-ink">−{{ $q->saving()->format($locale) }}</dd>
                                            @if ($q->isPromotion() && $q->until !== null)
                                                <dd class="col-span-2 text-[12px] text-ink-muted">{{ __('sales::sales.desk.promo_until', ['date' => \App\Modules\Catalog\Presenters\OfferTerms::day($q->until, $locale)]) }}</dd>
                                            @endif
                                        @endif
                                    </dl>
                                    @if ($row['change'] && $totals && $totals['change'])
                                        @php $pc = $totals['change']; @endphp
                                        {{-- L'avoir du changement de formule, avec son calcul. --}}
                                        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 rounded-sm bg-success-soft px-2.5 py-2 text-[14px] tabular-nums">
                                            <p class="min-w-0 font-semibold">{{ trans_choice('sales::sales.desk.change.ticket_line', $pc->right->creditDays, ['count' => $pc->right->creditDays, 'old' => $pc->right->offerName]) }}<span class="block text-[12px] font-normal text-ink-muted">{{ __('sales::sales.desk.change.ticket_hint', ['paid' => $pc->paid?->format($locale) ?? '', 'days' => $pc->right->paidDays, 'count' => $pc->right->creditDays]) }}</span></p>
                                            <p class="text-right font-bold text-success">−{{ $pc->credit->format($locale) }}</p>
                                        </div>
                                    @endif
                                    @if ($q->declined !== [] || $q->blocked !== [])
                                        <ul class="grid gap-1" aria-label="{{ __('sales::sales.desk.price_why') }}">
                                            @foreach ($q->declined as $text)
                                                <li class="flex items-start gap-1.5 text-[13px] text-ink-muted"><x-ui.icon name="info" :size="14" class="mt-0.5 shrink-0" />{{ $text }}</li>
                                            @endforeach
                                            @foreach ($q->blocked as $text)
                                                <li class="flex items-start gap-2 rounded-sm bg-danger-soft px-2.5 py-2 text-[13px] font-semibold text-danger">
                                                    <x-ui.icon name="file-warning" :size="15" class="mt-0.5 shrink-0" />
                                                    <span class="min-w-0">{{ $text }}@if ($clientUrl) <a href="{{ $clientUrl }}#documents" wire:navigate class="whitespace-nowrap font-extrabold underline">{{ __('sales::sales.desk.update_proof') }}</a>@endif</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                        @if ($walkIn && $basketRows === [] && ! $hasOffer)
                            <li class="px-4 py-3 text-[17px] font-extrabold leading-tight text-ink-muted">{{ __('sales::sales.desk.pick_product') }}</li>
                        @endif
                        {{-- Les produits : quantité au doigt, et ce que la vente laisse en stock --}}
                        @foreach ($basketRows as $item)
                            <li wire:key="item-{{ $item['id'] }}" class="grid grid-cols-1 gap-2 px-4 py-3">
                                <div class="flex items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[17px] font-extrabold leading-tight">{{ $item['name'] }}</p>
                                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('sales::sales.desk.unit_price', ['price' => $item['unit']]) }}</p>
                                    </div>
                                    <p class="shrink-0 text-[15px] font-bold tabular-nums">{{ $item['total'] }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <div class="inline-flex items-center rounded-sm border border-line-control bg-surface">
                                        <button type="button" wire:click="lessProduct('{{ $item['id'] }}')" class="ng-press flex size-10 items-center justify-center rounded-l-sm hover:bg-surface-sunken" aria-label="{{ $item['quantity'] > 1 ? __('sales::sales.desk.one_less', ['name' => $item['name']]) : __('sales::sales.desk.remove_product', ['name' => $item['name']]) }}"><x-ui.icon :name="$item['quantity'] > 1 ? 'minus' : 'trash-2'" :size="16" /></button>
                                        <span class="w-9 text-center text-[16px] font-extrabold tabular-nums" aria-live="polite">{{ $item['quantity'] }}</span>
                                        <button type="button" wire:click="addProduct('{{ $item['id'] }}')" class="ng-press flex size-10 items-center justify-center rounded-r-sm hover:bg-surface-sunken" aria-label="{{ __('sales::sales.desk.one_more', ['name' => $item['name']]) }}"><x-ui.icon name="plus" :size="16" /></button>
                                    </div>
                                    @if ($item['negative'])
                                        <span class="rounded-xs bg-danger-soft px-2 py-1 text-[12px] font-bold leading-snug text-danger">{{ __('sales::sales.desk.after_negative', ['count' => "\u{2212}".abs($item['after'])]) }}</span>
                                    @elseif ($item['low'])
                                        <span class="rounded-xs bg-warning-soft px-2 py-1 text-[12px] font-bold leading-snug text-warning">{{ trans_choice('sales::sales.desk.after_low', $item['after'], ['count' => $item['after']]) }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    {{-- Frais d'inscription d'un nouveau client : une ligne ajoutée seule, à part --}}
                    @if ($totals && $totals['fee'])
                        @php
                            $fee = $totals['fee'];
                            $feeFree = $skipFee || $fee->isOffered();
                        @endphp
                        <div class="flex items-start gap-3 border-t border-line bg-surface-sunken/40 px-4 py-3" wire:key="fee-line">
                            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-surface text-ink-muted ring-1 ring-line" aria-hidden="true"><x-ui.icon name="user-plus" :size="16" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[15px] font-extrabold leading-tight">{{ $fee->label }}</p>
                                <p class="mt-0.5 text-[13px] text-ink-muted">{{ $skipFee ? __('sales::sales.desk.fee_skipped') : ($fee->isOffered() ? $fee->offeredLabel : __('sales::sales.desk.fee_new')) }}</p>
                                @if ($canDiscount && ! $fee->isOffered())
                                    <button type="button" wire:click="toggleFee" class="mt-1 text-[13px] font-bold text-brand-ink hover:underline">{{ $skipFee ? __('sales::sales.desk.fee_count') : __('sales::sales.desk.fee_skip') }}</button>
                                @endif
                            </div>
                            <p class="shrink-0 text-right tabular-nums">
                                @if ($feeFree)
                                    <s class="block text-[13px] text-ink-muted">{{ $fee->amount->format($locale) }}</s>
                                @endif
                                <span class="block text-[15px] font-bold">{{ $totals['feeDue']->format($locale) }}</span>
                            </p>
                        </div>
                    @endif

                    @if (! $walkIn && ($ticket[count($ticket) - 1]['quote'] ?? null) !== null)
                        <div class="border-t border-line px-4 py-2.5">
                            <button type="button" wire:click="addLine" class="text-[14px] font-bold text-brand-ink hover:underline">+ {{ __('sales::sales.desk.add_offer') }}</button>
                        </div>
                    @endif

                    {{-- Code promo et remise accueil --}}
                    <div class="grid grid-cols-1 gap-2.5 border-t border-line px-4 py-3">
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

                        @if ($canGive && $totals && $hasOffer && $basketRows === [])
                            {{-- Direction : la formule offerte en entier, vente à 0 F avec un motif. --}}
                            <button type="button" wire:click="toggleGift" aria-pressed="{{ $gift ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm border px-3 text-[13px] font-bold', 'border-ink bg-ink text-ink-inverse' => $gift, 'border-line-control bg-surface hover:border-ink' => ! $gift])>
                                <x-ui.icon name="gift" :size="15" />{{ __('sales::sales.desk.gift') }}
                            </button>
                        @endif
                        @if ($gift && $totals && $hasOffer)
                            <input wire:model="discountReason" aria-label="{{ __('sales::sales.desk.gift_reason') }}" placeholder="{{ __('sales::sales.desk.gift_reason') }}" required class="h-10 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[14px] focus:border-ink focus:outline-none">
                            <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.gift_hint') }}</p>
                        @elseif ($totals && $hasLine && $discountSteps !== [])
                            {{-- Remise : un pourcentage et un motif d'un geste ; au-delà de la part de l'accueil, le code du gérant. --}}
                            @php
                                $discPct = $totals['percent'];
                                $chip = 'ng-press inline-flex min-h-9 items-center rounded-sm border px-2.5 text-[13px] font-bold';
                            @endphp
                            <button type="button" wire:click="toggleDiscount" aria-expanded="{{ $discountOpen ? 'true' : 'false' }}" aria-controls="discount-panel"
                                    @class(['ng-press inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm border border-dashed px-3 text-[13px] font-bold', 'border-ink' => $discPct > 0, 'border-line-control text-ink-muted hover:border-ink hover:text-ink' => $discPct === 0])>
                                <x-ui.icon name="percent" :size="15" />
                                {{ $discPct > 0 ? __('sales::sales.desk.disc.button_on', ['pct' => $discPct]).($discountReason !== '' ? ' · '.mb_strtolower($discountReason) : '') : __('sales::sales.desk.disc.button') }}
                                <x-ui.icon name="chevron-down" :size="15" @class(['transition-transform', 'rotate-180' => $discountOpen]) />
                            </button>
                            @if ($discountOpen || $totals['tooHigh'])
                                <div id="discount-panel" class="grid gap-3 rounded-sm border border-line bg-surface-sunken/60 p-3">
                                    <div role="group" aria-label="{{ __('sales::sales.desk.disc.percent') }}" class="flex flex-wrap gap-1.5">
                                        <button type="button" wire:click="pickDiscount(0)" aria-pressed="{{ $discPct === 0 ? 'true' : 'false' }}" @class([$chip, 'border-ink bg-ink text-ink-inverse' => $discPct === 0, 'border-line-control bg-surface hover:border-ink' => $discPct !== 0])>{{ __('sales::sales.desk.disc.none') }}</button>
                                        @foreach ($discountSteps as $step)
                                            <button type="button" wire:key="disc-{{ $step }}" wire:click="pickDiscount({{ $step }})" aria-pressed="{{ $discPct === $step ? 'true' : 'false' }}"
                                                    @class([$chip, 'tabular-nums', 'border-ink bg-ink text-ink-inverse' => $discPct === $step, 'border-line-control bg-surface hover:border-ink' => $discPct !== $step])>
                                                {{ __('sales::sales.desk.disc.pct', ['pct' => $step]) }}@if (! $canDiscount && $step > $discountFree)<x-ui.icon name="key-round" :size="13" class="ml-1 opacity-70" />@endif
                                            </button>
                                        @endforeach
                                    </div>
                                    @if ($totals['tooHigh'])
                                        <p class="text-[13px] font-bold text-danger">{{ __('sales::sales.desk.disc.too_high', ['max' => $discountMax]) }}</p>
                                    @endif
                                    @if ($discPct > 0)
                                        <div role="group" aria-label="{{ __('sales::sales.desk.discount_reason') }}" class="flex flex-wrap gap-1.5">
                                            @foreach ($discountReasons as $key => $label)
                                                <button type="button" wire:key="reason-{{ $key }}" wire:click="pickReason('{{ $key }}')" aria-pressed="{{ $discountReasonKey === $key ? 'true' : 'false' }}"
                                                        @class([$chip, 'border-ink bg-ink text-ink-inverse' => $discountReasonKey === $key, 'border-line-control bg-surface hover:border-ink' => $discountReasonKey !== $key])>{{ $label }}</button>
                                            @endforeach
                                            <button type="button" wire:click="pickReason('other')" aria-pressed="{{ $discountReasonKey === 'other' ? 'true' : 'false' }}"
                                                    @class([$chip, 'border-ink bg-ink text-ink-inverse' => $discountReasonKey === 'other', 'border-line-control bg-surface hover:border-ink' => $discountReasonKey !== 'other'])>{{ __('sales::sales.desk.disc.other') }}</button>
                                        </div>
                                        @if ($discountReasonKey === 'other' || ($discountReasonKey === '' && $discountReason !== ''))
                                            <input wire:model.live.blur="discountReason" aria-label="{{ __('sales::sales.desk.discount_reason') }}" placeholder="{{ __('sales::sales.desk.discount_reason') }}" maxlength="120" class="h-10 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[14px] focus:border-ink focus:outline-none">
                                        @endif
                                    @endif
                                    <p class="text-[13px] text-ink-muted">{{ $canDiscount ? __('sales::sales.desk.disc.hint_manager', ['max' => $discountMax]) : ($discountFree > 0 ? __('sales::sales.desk.disc.hint', ['free' => $discountFree, 'max' => $discountMax]) : __('sales::sales.desk.disc.hint_none', ['max' => $discountMax])) }}</p>
                                    @if ($discountApprovedName !== '')
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[14px] font-bold text-success"><x-ui.icon name="circle-check" :size="17" />{{ __('sales::sales.desk.disc.approved', ['name' => $discountApprovedName, 'time' => $discountApprovedTime]) }}
                                            <button type="button" wire:click="clearDiscountApproval" class="text-[13px] font-semibold text-ink-muted hover:text-ink hover:underline">{{ __('sales::sales.desk.change.approved_clear') }}</button></p>
                                    @elseif ($discountNeedsCode && ! $totals['tooHigh'])
                                        @if ($discountApprovers === [])
                                            <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="key-round" :size="16" class="mt-0.5 shrink-0 text-ink-muted" /><span class="min-w-0">{{ __('sales::sales.desk.disc.no_manager') }}</span></p>
                                        @else
                                            <p class="flex items-center gap-2 text-[14px] font-extrabold"><x-ui.icon name="key-round" :size="16" />{{ __('sales::sales.desk.disc.manager_title', ['pct' => $discPct]) }}</p>
                                            {{-- Le ticket est étroit : le gérant sur toute la largeur, puis son code et « Confirmer ». --}}
                                            <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                                                <label class="sr-only" for="f-disc-approver">{{ __('sales::sales.desk.change.manager_pick') }}</label>
                                                <select id="f-disc-approver" wire:model="discountApproverId" class="col-span-2 h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                                                    <option value="">{{ __('sales::sales.desk.change.manager_pick') }}</option>
                                                    @foreach ($discountApprovers as $id => $name)
                                                        <option value="{{ $id }}">{{ $name }}</option>
                                                    @endforeach
                                                </select>
                                                <label class="sr-only" for="f-disc-pin">{{ __('sales::sales.desk.change.pin') }}</label>
                                                <input id="f-disc-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" wire:model="discountPin" wire:keydown.enter.prevent="approveDiscount" placeholder="{{ __('sales::sales.desk.change.pin') }}"
                                                       class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-center text-[17px] tracking-[0.3em] placeholder:text-[14px] placeholder:tracking-normal focus:border-ink focus:outline-none">
                                                <button type="button" wire:click="approveDiscount" wire:loading.attr="disabled" wire:target="approveDiscount" class="ng-press h-11 rounded-sm bg-ink px-4 text-[14px] font-bold text-ink-inverse disabled:opacity-50">{{ __('sales::sales.desk.change.confirm') }}</button>
                                            </div>
                                            <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.disc.pin_hint') }}</p>
                                            @if ($discountApprovalError !== '')
                                                <p role="alert" class="text-[13px] font-bold text-danger">{{ $discountApprovalError }}</p>
                                            @endif
                                        @endif
                                    @endif
                                </div>
                            @endif
                        @endif
                    </div>

                    {{-- À payer --}}
                    @if ($totals && $hasLine)
                        <div class="grid grid-cols-1 gap-3 border-t border-line px-4 py-3.5">
                            <dl class="grid grid-cols-[1fr_auto] items-baseline gap-x-3 gap-y-1 text-[14px] tabular-nums">
                                @if ($totals['items'] > 1 || $totals['discount']->isPositive() || $totals['feeDue']->isPositive() || $totals['planCredit']->isPositive())
                                    <dt class="text-ink-muted">{{ __('sales::sales.desk.subtotal') }}</dt><dd class="text-right">{{ $totals['subtotal']->format($locale) }}</dd>
                                @endif
                                @if ($totals['discount']->isPositive())
                                    <dt class="text-ink-muted">{{ $gift ? __('sales::sales.desk.gift_line') : __('sales::sales.desk.discount_line', ['pct' => $totals['percent']]) }}</dt><dd class="text-right font-bold">−{{ $totals['discount']->format($locale) }}</dd>
                                @endif
                                @if ($totals['planCredit']->isPositive())
                                    <dt class="text-ink-muted">{{ __('sales::sales.desk.change.credit') }}</dt><dd class="text-right font-bold text-success">−{{ $totals['planCredit']->format($locale) }}</dd>
                                @endif
                                <dt class="text-[15px] font-bold">{{ __('sales::sales.desk.to_pay') }}</dt><dd class="text-right text-[30px] font-extrabold leading-none ng-condensed">{{ $totals['total']->format($locale) }}</dd>
                            </dl>

                            @if ($gift)
                                {{-- Rien à encaisser. --}}
                            @elseif (! $splitPay)
                                <div role="group" aria-label="{{ __('sales::sales.desk.method') }}" class="grid grid-cols-2 rounded-sm border border-line-control bg-surface p-0.5 min-[25rem]:flex">
                                    @foreach ($methods as $m)
                                        <button type="button" wire:key="pm-{{ $m->value }}" wire:click="pickMethod('{{ $m->value }}')" aria-pressed="{{ $method === $m->value ? 'true' : 'false' }}" @class([$seg, 'px-1.5 text-[13px]', 'bg-ink text-ink-inverse' => $method === $m->value, 'hover:bg-surface-sunken' => $method !== $m->value])>{{ $m->label() }}</button>
                                    @endforeach
                                </div>
                                @if ($method === 'cash')
                                    <div class="flex items-center gap-2 text-[13px]">
                                        <label for="f-amount-0" class="text-ink-muted">{{ __('sales::sales.desk.cash_received') }}</label>
                                        <input id="f-amount-0" inputmode="decimal" wire:model.live.debounce.400ms="payments.0.amount" placeholder="{{ $totals['total']->toDecimalString() }}" class="ml-auto h-9 w-32 rounded-sm border border-line-control bg-surface px-2 text-right text-[14px] tabular-nums focus:border-ink focus:outline-none">
                                    </div>
                                    @if ($totals['rest']->isNegative())
                                        <p class="flex justify-between text-[14px] font-bold"><span>{{ __('sales::sales.desk.too_much') }}</span><span class="tabular-nums">{{ $totals['rest']->negate()->format($locale) }}</span></p>
                                    @elseif ($totals['rest']->isPositive())
                                        <p class="flex justify-between text-[14px] font-bold text-danger"><span>{{ __('sales::sales.desk.rest') }}</span><span class="tabular-nums">{{ $totals['rest']->format($locale) }}</span></p>
                                    @endif
                                @endif
                            @else
                                <div class="grid grid-cols-1 gap-2.5">
                                    @foreach ($payments as $i => $payment)
                                        <div wire:key="pay-{{ $i }}" class="grid grid-cols-1 gap-2 rounded-sm bg-surface-sunken p-2.5">
                                            <div class="grid grid-cols-[minmax(0,1fr)_7.5rem] gap-2">
                                                <label class="sr-only" for="f-method-{{ $i }}">{{ __('sales::sales.desk.method') }}</label>
                                                <select id="f-method-{{ $i }}" wire:model.live="payments.{{ $i }}.method" class="{{ $field }}">
                                                    @foreach ($methods as $m)
                                                        <option value="{{ $m->value }}">{{ $m->label() }}</option>
                                                    @endforeach
                                                </select>
                                                <label class="sr-only" for="f-amount-{{ $i }}">{{ __('sales::sales.desk.amount') }}</label>
                                                <input id="f-amount-{{ $i }}" inputmode="decimal" wire:model.live.debounce.400ms="payments.{{ $i }}.amount" placeholder="{{ __('sales::sales.desk.amount') }}" class="{{ $field }} text-right tabular-nums">
                                            </div>
                                            @if ($payment['method'] !== 'cash')
                                                <input wire:model="payments.{{ $i }}.reference" aria-label="{{ __('sales::sales.desk.reference') }}" placeholder="{{ __('sales::sales.desk.reference') }}" class="{{ $field }} h-10 text-[14px]">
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
                                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-[14px] tabular-nums">
                                        <dt class="text-ink-muted">{{ __('sales::sales.desk.paid') }}</dt><dd class="text-right">{{ $totals['paid']->format($locale) }}</dd>
                                        @if ($totals['rest']->isNegative())
                                            <dt class="font-semibold">{{ __('sales::sales.desk.too_much') }}</dt><dd class="text-right font-semibold">{{ $totals['rest']->negate()->format($locale) }}</dd>
                                        @else
                                            <dt @class(['font-semibold', 'text-danger' => $totals['rest']->isPositive() && ! $totals['credit']])>{{ __('sales::sales.desk.rest') }}</dt><dd @class(['text-right font-semibold', 'text-danger' => $totals['rest']->isPositive() && ! $totals['credit']])>{{ $totals['rest']->format($locale) }}</dd>
                                        @endif
                                    </dl>
                                    @if ($totals['rest']->isPositive())
                                        <p class="text-[13px] text-ink-muted">{{ $totals['credit'] ? __('sales::sales.desk.credit_allowed') : __('sales::sales.desk.credit_refused') }}</p>
                                    @endif
                                </div>
                            @endif
                            @unless ($gift)
                                <button type="button" wire:click="toggleSplit" class="justify-self-start text-[13px] font-semibold text-ink-muted hover:text-ink hover:underline">{{ $splitPay ? __('sales::sales.desk.split_off') : __('sales::sales.desk.split') }}</button>
                            @endunless

                            @if ($coaches !== [])
                                {{-- « Amené par » : le coach qui a fait venir le client (ses commissions viendront du module Personnel). --}}
                                <div role="group" aria-labelledby="brought-by" class="flex flex-wrap items-center gap-1.5 text-[13px]">
                                    <span id="brought-by" class="mr-1 text-ink-muted">{{ __('sales::sales.desk.brought_by') }}</span>
                                    <button type="button" wire:click="pickCoach('')" aria-pressed="{{ $broughtBy === '' ? 'true' : 'false' }}"
                                            @class(['ng-press inline-flex min-h-9 items-center rounded-sm border px-3 font-bold', 'border-ink bg-ink text-ink-inverse' => $broughtBy === '', 'border-line-control bg-surface hover:border-ink' => $broughtBy !== ''])>{{ __('sales::sales.desk.brought_by_none') }}</button>
                                    @foreach ($coaches as $id => $name)
                                        <button type="button" wire:key="coach-{{ $id }}" wire:click="pickCoach('{{ $id }}')" aria-pressed="{{ $broughtBy === (string) $id ? 'true' : 'false' }}"
                                                @class(['ng-press inline-flex min-h-9 items-center rounded-sm border px-3 font-bold', 'border-ink bg-ink text-ink-inverse' => $broughtBy === (string) $id, 'border-line-control bg-surface hover:border-ink' => $broughtBy !== (string) $id])>{{ $name }}</button>
                                    @endforeach
                                </div>
                            @endif

                            @php $askOpen = ! $drawerOpen && $usesCash && $totals['total']->isPositive(); @endphp
                            @if ($askOpen)
                                {{-- Première vente en espèces : on ouvre la caisse avec le fond trouvé dans le tiroir. --}}
                                <div class="grid gap-2.5 rounded-md border border-warning/40 bg-warning-soft p-3.5">
                                    <p class="flex items-center gap-2 text-[15px] font-extrabold text-warning"><x-ui.icon name="banknote" :size="20" />{{ __('sales::sales.desk.open_first_title') }}</p>
                                    <p class="text-[14px] leading-snug">
                                        @if ($drawerLast !== null)
                                            {!! __('sales::sales.desk.open_first_text', ['when' => e($drawerLastWhen), 'amount' => '<b class="whitespace-nowrap">'.e($drawerLast->format($locale)).'</b>']) !!}
                                        @else
                                            {{ __('sales::sales.desk.open_first_none') }}
                                        @endif
                                    </p>
                                    @if ($drawerOther || $drawerLast === null)
                                        <div role="group" aria-label="{{ __('sales::sales.drawer.float_label') }}" class="flex flex-wrap items-center gap-1.5">
                                            @foreach ($drawerChoices as $choice)
                                                <button type="button" wire:key="df-{{ $choice['value'] }}" wire:click="pickDrawerFloat({{ $choice['value'] }})" class="ng-press inline-flex min-h-9 items-center rounded-sm border border-line-control bg-surface px-3 text-[13px] font-bold hover:border-ink">{{ $choice['label'] }}</button>
                                            @endforeach
                                            <label class="w-32">
                                                <span class="sr-only">{{ __('sales::sales.drawer.float_label') }}</span>
                                                <input inputmode="decimal" wire:model.live.debounce.300ms="drawerFloat" autocomplete="off" class="h-9 w-full rounded-sm border border-line-control bg-surface px-2 text-right text-[14px] font-bold tabular-nums focus:border-ink focus:outline-none">
                                            </label>
                                        </div>
                                        @if ($drawerLast !== null)
                                            <p class="text-[13px] text-warning">{{ __('sales::sales.drawer.float_signalled') }}</p>
                                        @endif
                                    @endif
                                    <div class="flex flex-wrap gap-2">
                                        @if ($drawerLast !== null && ! $drawerOther)
                                            <button type="button" wire:click="openDrawer" wire:loading.attr="disabled" wire:target="openDrawer" class="ng-press inline-flex h-11 items-center rounded-sm bg-ink px-3.5 text-[14px] font-extrabold text-ink-inverse">{{ __('sales::sales.drawer.open_with', ['amount' => $drawerLast->format($locale)]) }}</button>
                                            <button type="button" wire:click="drawerDifferent" class="ng-press inline-flex h-11 items-center rounded-sm border border-ink/40 bg-surface px-3 text-[14px] font-bold">{{ __('sales::sales.drawer.float_different') }}</button>
                                        @else
                                            <button type="button" wire:click="openDrawer" wire:loading.attr="disabled" wire:target="openDrawer" @disabled(trim($drawerFloat) === '') class="ng-press inline-flex h-11 items-center rounded-sm bg-ink px-3.5 text-[14px] font-extrabold text-ink-inverse disabled:opacity-50">{{ __('sales::sales.drawer.open_button') }}</button>
                                            @if ($drawerLast !== null)
                                                <button type="button" wire:click="drawerDifferent" class="ng-press inline-flex h-11 items-center rounded-sm border border-ink/40 bg-surface px-3 text-[14px] font-bold">{{ __('sales::sales.drawer.float_same') }}</button>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if ($sourceQuote)
                                {{-- La vente d'un pro-forma : le panier est revenu tel quel, aux prix garantis s'il en a encore, sinon aux prix du jour. --}}
                                <div class="grid gap-1.5 rounded-sm border border-line bg-surface-sunken px-3.5 py-3 text-[14px] leading-snug">
                                    <p class="flex items-start gap-2 font-bold"><x-ui.icon name="file-text" :size="17" class="mt-px shrink-0" /><span>{{ __('sales::sales.quote.desk_from', ['reference' => $sourceQuote['reference'], 'total' => $sourceQuote['total']]) }}</span></p>
                                    @if ($sourceQuote['held'])
                                        <p class="flex items-start gap-2 font-semibold text-success"><x-ui.icon name="shield" :size="16" class="mt-px shrink-0" />{{ __('sales::sales.quote.desk_held', ['date' => $sourceQuote['until']]) }}</p>
                                    @endif
                                    @if ($sourceQuote['expired'])
                                        <p class="font-semibold text-warning">{{ __('sales::sales.quote.desk_expired', ['date' => $sourceQuote['until']]) }}</p>
                                    @endif
                                    @if ($sourceQuote['differs'])
                                        <p class="font-semibold text-warning">{{ __('sales::sales.quote.desk_differs', ['then' => $sourceQuote['total'], 'now' => $sourceQuote['now']]) }}</p>
                                    @endif
                                    <p class="flex flex-wrap gap-x-3 text-[13px]">
                                        <a href="{{ $sourceQuote['url'] }}" class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.quote.desk_open') }}</a>
                                        <button type="button" wire:click="forgetQuote" class="font-semibold text-ink-muted hover:text-ink hover:underline">{{ __('sales::sales.quote.desk_forget') }}</button>
                                    </p>
                                </div>
                            @endif

                            @if ($error !== '')
                                <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
                            @endif

                            <button type="submit" @disabled($askOpen) class="ng-press flex h-13 w-full items-center justify-center gap-2 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-50" wire:loading.attr="disabled" wire:target="save">
                                {{ $gift ? __('sales::sales.desk.gift_save') : __('sales::sales.desk.collect', ['total' => $totals['total']->format($locale)]) }}
                            </button>
                            @php
                                $canQuote = ! $gift && ! $sourceQuote;
                                $canTab = $tabOn && $client && ! $gift && ! $hasOffer && $basketRows !== [];
                                $side = 'ng-press flex h-11 min-w-0 flex-[1_1_9rem] items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-[14px] font-bold hover:border-ink disabled:opacity-50';
                            @endphp
                            @if ($canQuote || $canTab)
                                <div class="-mt-1 flex flex-wrap gap-2">
                                    @if ($canQuote)
                                        {{-- Une entreprise demande un pro-forma avant de payer : rien n'est encaissé, la caisse ne bouge pas. --}}
                                        <button type="button" wire:click="openQuote" wire:loading.attr="disabled" wire:target="openQuote" class="{{ $side }}">
                                            <x-ui.icon name="file-text" :size="16" class="shrink-0" />{{ __('sales::sales.quote.desk_button') }}
                                        </button>
                                    @endif
                                    @if ($canTab)
                                        {{-- Produits seuls d'un client connu : il les prend maintenant et paiera plus tard. --}}
                                        <button type="button" wire:click="putOnTab" wire:loading.attr="disabled" wire:target="putOnTab" class="{{ $side }} flex-[1_1_12rem]">
                                            <x-ui.icon name="notebook-pen" :size="16" class="shrink-0" /><span class="truncate">{{ __('sales::sales.tab.desk_button') }}</span>
                                        </button>
                                    @endif
                                </div>
                                @if ($canTab && $tabLimit !== null)
                                    @php $tabLeft = max(0, $tabLimit->amountMinor - ($tabDue?->amountMinor ?? 0)); @endphp
                                    <p @class(['-mt-1.5 text-[13px]', 'font-semibold text-warning' => $totals['total']->amountMinor > $tabLeft, 'text-ink-muted' => $totals['total']->amountMinor <= $tabLeft])>{{ __('sales::sales.tab.desk_left', ['left' => \App\Support\Money\Money::of($tabLeft, $tabLimit->currency->code)->format($locale), 'limit' => $tabLimit->format($locale)]) }}</p>
                                @endif
                            @endif
                            <details class="text-[13px]">
                                <summary class="cursor-pointer font-semibold text-ink-muted hover:text-ink">{{ __('sales::sales.desk.note') }}</summary>
                                <textarea id="f-note" wire:model="note" rows="2" class="mt-2 w-full rounded-sm border border-line-control bg-surface px-3 py-2 text-[14px]"></textarea>
                            </details>
                        </div>
                    @endif
                @endif
            </aside>

            {{-- Au téléphone, le ticket est sous les tuiles : son total reste à portée de pouce. --}}
            @if ($bar)
                <div x-show="! ticketSeen" x-transition.opacity class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] shadow-[0_-4px_16px_rgb(0_0_0/0.06)] lg:hidden">
                    <button type="button" @click="$refs.ticket.scrollIntoView({ behavior: 'smooth', block: 'start' })" class="ng-press flex h-12 w-full items-center gap-3 rounded-sm bg-ink px-4 text-left text-ink-inverse">
                        <span class="min-w-0 flex-1 truncate text-[14px] font-semibold">{{ trans_choice('sales::sales.desk.bar_items', $totals['items'], ['count' => $totals['items']]) }}</span>
                        <b class="shrink-0 text-[17px] font-extrabold tabular-nums">{{ $totals['total']->format($locale) }}</b>
                        <span class="inline-flex shrink-0 items-center gap-1 text-[14px] font-bold text-brand">{{ __('sales::sales.desk.see_ticket') }}<x-ui.icon name="chevron-down" :size="16" /></span>
                    </button>
                </div>
            @endif
        </form>
        @endif
        @if ($quoteDrawer)
            @include('sales::partials.quote-drawer', ['d' => $quoteDrawer])
        @endif
    @endif
</div>
