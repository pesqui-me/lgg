{{-- Ardoises (accueil) : en haut les ardoises ouvertes de la salle ; dessous, celle choisie, ce que le client a pris et,
     à droite, ce qu'il doit sur le plafond, « Régler l'ardoise » et « Ajouter un produit ». --}}
@php
    $t = fn (string $key, array $replace = []): string => __('sales::sales.tab.'.$key, $replace);
    $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $ghost = 'ng-press inline-flex h-12 w-full items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink';
    $primary = 'ng-press flex h-13 w-full items-center justify-center gap-2 rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:cursor-not-allowed disabled:bg-surface-sunken disabled:text-ink-muted';
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base focus:border-ink focus:outline-none';
    $initials = fn ($c): string => $c === null ? '?' : mb_strtoupper(collect(preg_split('/\s+/u', trim($c->name)) ?: [])->filter()->take(2)->map(fn (string $w): string => mb_substr($w, 0, 1))->implode(''));
    $first = fn ($c): string => $c === null ? '' : ($c->firstName !== '' ? $c->firstName : $c->name);
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
        @if ($branchId !== null && $cards !== [])
            <p class="text-[15px] text-ink-muted">{{ trans_choice('sales::sales.tab.summary', count($cards), ['count' => count($cards), 'total' => $total->format($locale), 'limit' => $limit->format($locale)]) }}</p>
        @endif
    </header>

    @if ($branchId === null)
        <x-ui.alert tone="warning">{{ __('sales::sales.desk.pick_branch') }}</x-ui.alert>
    @else
        @unless ($enabled)
            <x-ui.alert tone="info">{{ $t('disabled') }}</x-ui.alert>
        @endunless

        @if ($cards === [] && $tab === null)
            <section class="grid justify-items-start gap-3 rounded-md border border-line bg-surface p-6 sm:p-8">
                <span class="flex size-14 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon name="notebook-pen" :size="26" /></span>
                <h2 class="text-[22px] font-extrabold">{{ $t('empty_title') }}</h2>
                <p class="max-w-[56ch] text-[15px] text-ink-muted">{{ $t('empty_text') }}</p>
                <a href="{{ route('sales.create') }}" wire:navigate class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-ink px-4 text-[15px] font-bold text-ink-inverse"><x-ui.icon name="shopping-cart" :size="17" />{{ $t('go_desk') }}</a>
            </section>
        @else
            @if ($cards !== [])
                <nav aria-label="{{ $t('open_list') }}" class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17.5rem),1fr))] gap-2.5">
                    @foreach ($cards as $card)
                        @php $current = $tab !== null && $tab->public_id === $card['id']; @endphp
                        <button type="button" wire:key="card-{{ $card['id'] }}" wire:click="select('{{ $card['id'] }}')" @if ($current) aria-current="true" @endif
                                @class(['ng-press flex min-w-0 items-center gap-2.5 rounded-md border-2 px-3.5 py-3 text-left', 'border-ink bg-brand-soft' => $current, 'border-line bg-surface hover:border-line-control' => ! $current])>
                            <span aria-hidden="true" @class(['flex size-10 shrink-0 items-center justify-center rounded-full text-[14px] font-extrabold', 'bg-ink text-ink-inverse' => $current, 'bg-surface-sunken' => ! $current])>{{ $initials($card['client']) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[15px] font-extrabold">{{ $card['client']?->name ?? $t('unknown_client') }}</span>
                                <span @class(['block truncate text-[13px]', 'font-bold text-danger' => $card['near'], 'font-bold text-warning' => ! $card['near'] && $card['late'], 'text-ink-muted' => ! $card['near'] && ! $card['late']])>
                                    {{ $card['near'] ? $t('card_near', ['age' => trans_choice('sales::sales.tab.age_short', $card['age'], ['count' => $card['age']])]) : trans_choice('sales::sales.tab.age_short', $card['age'], ['count' => $card['age']]) }}@if ($card['reminded']) · {{ $t('card_reminded') }}@endif
                                </span>
                            </span>
                            <span class="shrink-0 text-[15px] font-extrabold whitespace-nowrap tabular-nums">{{ $card['due']->format($locale) }}</span>
                        </button>
                    @endforeach
                </nav>
            @endif

            @if ($tab !== null)
                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <section class="grid min-w-0 grid-cols-1 gap-3.5">
                        <div class="flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface p-3.5">
                            @if ($client?->photoUrl)
                                <img src="{{ $client->photoUrl }}" alt="" class="size-14 shrink-0 rounded-full object-cover">
                            @else
                                <span aria-hidden="true" class="flex size-14 shrink-0 items-center justify-center rounded-full bg-ink text-[18px] font-extrabold text-ink-inverse">{{ $initials($client) }}</span>
                            @endif
                            <div class="min-w-0 flex-[1_1_14rem]">
                                <h2 class="text-[20px] font-extrabold leading-tight">{{ $client?->name ?? $t('unknown_client') }}</h2>
                                <p class="mt-0.5 text-[14px] text-ink-muted">
                                    @if ($client)<span class="font-mono">{{ $client->code }}</span>@endif
                                    @if ($status) · {{ $status->label }}@endif
                                    @if ($client?->email) · <span class="break-all">{{ $client->email }}</span>@endif
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($sellUrl)
                                    <a href="{{ $sellUrl }}" wire:navigate class="ng-press inline-flex h-11 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3.5 text-[14px] font-bold hover:border-ink"><x-ui.icon name="shopping-cart" :size="16" />{{ $t('sell_to', ['name' => $first($client)]) }}</a>
                                @endif
                                @if ($clientUrl)
                                    <a href="{{ $clientUrl }}" wire:navigate class="ng-press inline-flex h-11 items-center gap-1.5 rounded-sm px-3 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">{{ $t('profile') }}</a>
                                @endif
                            </div>
                        </div>

                        @if ($done !== '')
                            <p role="status" wire:key="done-{{ md5($done) }}" class="flex items-start gap-2.5 rounded-md border border-success/30 bg-success-soft px-4 py-3 text-[15px] font-bold text-success">
                                <x-ui.icon name="check" :size="20" class="mt-px shrink-0" /><span>{{ $done }}</span>
                            </p>
                        @endif

                        @if (! $due->isPositive())
                            <div class="flex items-start gap-3 rounded-md border border-success/30 bg-success-soft px-4 py-3.5 text-success">
                                <x-ui.icon name="circle-check" :size="24" class="mt-px shrink-0" />
                                <div>
                                    <p class="text-[17px] font-extrabold">{{ $t('settled_title') }}</p>
                                    <p class="mt-0.5 text-[14px] text-ink">{{ $emailTo !== null ? $t('settled_mailed', ['email' => $emailTo]) : $t('settled_text') }}</p>
                                </div>
                            </div>
                        @elseif ($late)
                            <div class="flex items-start gap-3 rounded-md border border-warning/40 bg-warning-soft px-4 py-3">
                                <x-ui.icon name="clock" :size="20" class="mt-0.5 shrink-0 text-warning" />
                                <p class="text-[14px] leading-snug">
                                    <b>{{ trans_choice('sales::sales.tab.late_title', $age, ['count' => $age]) }}</b>
                                    {{ $remindedOn !== null ? $t('late_reminded', ['name' => $first($client), 'date' => $remindedOn]) : ($client?->email ? $t('late_soon') : $t('late_no_email', ['name' => $first($client)])) }}
                                    {{ $t('late_tip') }}
                                </p>
                            </div>
                        @endif

                        <div class="overflow-hidden rounded-md border border-line bg-surface">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 border-b border-line px-4 py-3">
                                <h3 class="text-[16px] font-extrabold">{{ $t('taken_by', ['name' => $first($client)]) }}</h3>
                                <p class="ms-auto text-[13px] text-ink-muted">{{ $t('stock_note', ['date' => $opened]) }}</p>
                            </div>
                            @if ($removeError !== '')
                                <p role="alert" class="border-b border-line bg-danger-soft px-4 py-2 text-[14px] font-bold text-danger">{{ $removeError }}</p>
                            @endif
                            <ul class="divide-y divide-line">
                                @foreach ($rows as $row)
                                    <li wire:key="row-{{ $row['id'] }}" @class(['px-4 py-2.5', 'bg-surface-sunken/60' => $asking === $row['id']])>
                                        <div class="flex items-center gap-3">
                                            <div class="flex min-w-0 flex-1 flex-col-reverse sm:flex-row sm:items-center sm:gap-3">
                                                <span class="text-[12px] text-ink-muted sm:w-[6.5rem] sm:shrink-0 sm:text-[13px]">{{ $row['when'] }}</span>
                                                <span @class(['min-w-0 flex-1 text-[15px] font-bold', 'text-ink-muted line-through' => $row['removed']])>{{ $row['label'] }}</span>
                                            </div>
                                            @if ($row['removed'])
                                                <span class="hidden shrink-0 rounded-full bg-surface-sunken px-2.5 py-0.5 text-[12px] font-bold text-ink-muted sm:inline">{{ $t('removed_pill', ['why' => $row['why']]) }}</span>
                                            @endif
                                            <span @class(['shrink-0 text-[15px] font-extrabold whitespace-nowrap tabular-nums', 'text-ink-muted line-through' => $row['removed']])>{{ $row['amount']->format($locale) }}</span>
                                            @if ($row['removable'])
                                                <button type="button" wire:click="ask({{ $row['id'] }})" aria-expanded="{{ $asking === $row['id'] ? 'true' : 'false' }}" aria-label="{{ $t('remove_label', ['label' => $row['label']]) }}"
                                                        class="ng-press -me-2 flex size-10 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink"><x-ui.icon name="x" :size="18" /></button>
                                            @else
                                                <span class="-me-2 size-10 shrink-0" aria-hidden="true"></span>
                                            @endif
                                        </div>
                                        @if ($row['removed'])
                                            <p class="mt-0.5 text-[12px] text-ink-muted sm:hidden">{{ $t('removed_pill', ['why' => $row['why']]) }}</p>
                                        @endif
                                        @if ($asking === $row['id'])
                                            <div role="group" aria-label="{{ $t('remove_why') }}" class="mt-2 flex flex-wrap items-center gap-1.5 sm:ps-[7.25rem]">
                                                <span class="me-1 text-[13px] font-bold">{{ $t('remove_why') }}</span>
                                                @foreach ($removeReasons as $why)
                                                    <button type="button" wire:key="why-{{ $row['id'] }}-{{ $why->value }}" wire:click="removeLine({{ $row['id'] }}, '{{ $why->value }}')" wire:loading.attr="disabled" class="{{ $chip }} {{ $off }} min-h-9 text-[13px]">{{ $why->label() }}</button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        @if ($history !== [])
                            <div class="overflow-hidden rounded-md border border-line bg-surface">
                                <h3 class="border-b border-line px-4 py-3 text-[16px] font-extrabold">{{ $t('payments_title') }}</h3>
                                <ul class="divide-y divide-line">
                                    @foreach ($history as $i => $payment)
                                        <li wire:key="pay-{{ $i }}" class="flex items-center gap-3 px-4 py-2.5">
                                            <div class="flex min-w-0 flex-1 flex-col-reverse sm:flex-row sm:items-center sm:gap-3">
                                                <span class="text-[12px] text-ink-muted sm:w-[6.5rem] sm:shrink-0 sm:text-[13px]">{{ $payment['when'] }}</span>
                                                <span class="min-w-0 flex-1 text-[15px]">{{ $payment['method'] }}@if ($payment['by'] !== '')<span class="text-ink-muted"> · {{ $payment['by'] }}</span>@endif</span>
                                            </div>
                                            <span class="shrink-0 text-[15px] font-extrabold whitespace-nowrap tabular-nums text-success">{{ $payment['amount']->format($locale) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>

                    <aside aria-label="{{ $t('due_label') }}" class="grid grid-cols-1 gap-3.5 rounded-md border border-line bg-surface p-4.5 lg:sticky lg:top-20">
                        <div>
                            <p class="text-[14px] font-bold text-ink-muted">{{ $t('due_label') }}</p>
                            <p class="text-[40px] leading-none font-extrabold tabular-nums ng-condensed">{{ $due->format($locale) }}</p>
                        </div>
                        @php
                            $gaugeLabel = $due->isPositive()
                                ? ($due->greaterThan($limit) || $due->equals($limit) ? $t('gauge_full', ['limit' => $limit->format($locale)]) : $t('gauge_left', ['left' => $limit->minus($due)->format($locale), 'limit' => $limit->format($locale)]))
                                : $t('gauge_none');
                        @endphp
                        <div>
                            <div role="img" aria-label="{{ $gaugeLabel }}" class="h-3 overflow-hidden rounded-full bg-surface-sunken">
                                <div @class(['h-full rounded-full', 'bg-danger' => $percent >= 90, 'bg-brand' => $percent >= 70 && $percent < 90, 'bg-success' => $percent < 70]) style="width: {{ $percent }}%"></div>
                            </div>
                            <p class="mt-1.5 text-[13px] text-ink-muted">{{ $gaugeLabel }}</p>
                        </div>

                        @if ($mode === 'add')
                            <div class="grid grid-cols-1 gap-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('takes', ['name' => $first($client)]) }}</p>
                                    <button type="button" wire:click="toIdle" class="ng-press -me-2 inline-flex h-9 items-center rounded-sm px-2 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">{{ $pendingRows !== [] ? $t('back') : $t('finished') }}</button>
                                </div>
                                @if ($addError !== '')
                                    <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] leading-snug font-semibold text-danger">{{ $addError }}</p>
                                @endif
                                @if ($pendingRows !== [])
                                    <ul class="grid gap-1 rounded-sm bg-surface-sunken p-2.5 text-[14px]">
                                        @foreach ($pendingRows as $p)
                                            <li wire:key="pending-{{ $p['id'] }}" class="flex items-center gap-2">
                                                <button type="button" wire:click="lessProduct('{{ $p['id'] }}')" aria-label="{{ $t('less', ['label' => $p['label']]) }}" class="ng-press flex size-8 shrink-0 items-center justify-center rounded-sm border border-line-control bg-surface"><x-ui.icon name="minus" :size="14" /></button>
                                                <span class="min-w-0 flex-1 font-semibold">{{ $p['label'] }}</span>
                                                <span class="font-bold whitespace-nowrap tabular-nums">{{ $p['amount']->format($locale) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <button type="button" wire:click="confirmAdd" wire:loading.attr="disabled" wire:target="confirmAdd" class="{{ $primary }}">{{ $t('put', ['amount' => $pendingTotal->format($locale)]) }}</button>
                                @endif
                                <label class="flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-ink-muted focus-within:border-ink">
                                    <x-ui.icon name="search" :size="16" />
                                    <span class="sr-only">{{ $t('search_product') }}</span>
                                    <input type="search" wire:model.live.debounce.250ms="productSearch" autocomplete="off" placeholder="{{ $t('search_product') }}" class="h-full min-w-0 flex-1 border-0 bg-transparent text-[15px] text-ink outline-none placeholder:text-ink-muted">
                                </label>
                                <div class="grid grid-cols-2 gap-2">
                                    @forelse ($products as $product)
                                        @php $count = $adding[$product->publicId] ?? 0; @endphp
                                        <button type="button" wire:key="tile-{{ $product->publicId }}" wire:click="addProduct('{{ $product->publicId }}')" wire:loading.attr="disabled"
                                                @class(['ng-press relative grid min-h-16 content-start gap-0.5 rounded-sm border-2 px-2.5 py-2 text-left', 'border-ink bg-brand-soft' => $count > 0, 'border-line bg-surface hover:border-line-control' => $count === 0])>
                                            <span class="line-clamp-2 text-[14px] font-bold leading-tight">{{ $product->name }}</span>
                                            <span class="text-[14px] font-extrabold tabular-nums">{{ $product->price->format($locale) }}</span>
                                            @if ($count > 0)
                                                <span class="absolute -end-1.5 -top-1.5 flex size-6 items-center justify-center rounded-full bg-ink text-[12px] font-extrabold text-ink-inverse">{{ $count }}</span>
                                            @endif
                                        </button>
                                    @empty
                                        <p class="col-span-2 text-[14px] text-ink-muted">{{ $t('no_product') }}</p>
                                    @endforelse
                                </div>
                            </div>
                        @elseif ($mode === 'pay')
                            <div class="grid grid-cols-1 gap-3">
                                <div role="group" aria-label="{{ $t('how_much') }}" class="grid grid-cols-2 gap-0.5 rounded-sm border border-line-control bg-surface p-0.5">
                                    @foreach ($parts as $p)
                                        <button type="button" wire:key="part-{{ $p['key'] }}" wire:click="pickPart('{{ $p['key'] }}')" aria-pressed="{{ $part === $p['key'] ? 'true' : 'false' }}"
                                                @class(['ng-press min-h-10 rounded-[5px] px-2 text-[14px] font-bold tabular-nums', 'bg-ink text-ink-inverse' => $part === $p['key'], 'hover:bg-surface-sunken' => $part !== $p['key']])>{{ $p['label'] }}</button>
                                    @endforeach
                                </div>
                                @if ($part === 'other')
                                    <div>
                                        <label for="f-tab-other" class="mb-1 block text-[13px] font-semibold">{{ $t('other_label') }}</label>
                                        <input id="f-tab-other" inputmode="decimal" wire:model.live.debounce.400ms="other" autocomplete="off" placeholder="{{ $due->toDecimalString() }}" class="{{ $field }} text-right tabular-nums">
                                    </div>
                                @endif
                                <div role="group" aria-label="{{ __('sales::sales.desk.method') }}" class="grid grid-cols-2 gap-0.5 rounded-sm border border-line-control bg-surface p-0.5">
                                    @foreach ($methods as $m)
                                        <button type="button" wire:key="m-{{ $m->value }}" wire:click="pickMethod('{{ $m->value }}')" aria-pressed="{{ $method === $m->value ? 'true' : 'false' }}"
                                                @class(['ng-press min-h-10 rounded-[5px] px-2 text-[14px] font-bold', 'bg-ink text-ink-inverse' => $method === $m->value, 'hover:bg-surface-sunken' => $method !== $m->value])>{{ $m->label() }}</button>
                                    @endforeach
                                </div>
                                @if ($method === 'cash')
                                    <div class="flex items-center gap-2 text-[13px]">
                                        <label for="f-tab-given" class="text-ink-muted">{{ __('sales::sales.desk.cash_received') }}</label>
                                        <input id="f-tab-given" inputmode="decimal" wire:model.live.debounce.400ms="given" autocomplete="off" placeholder="{{ $amount?->toDecimalString() }}" class="ms-auto h-9 w-32 rounded-sm border border-line-control bg-surface px-2 text-right text-[14px] tabular-nums focus:border-ink focus:outline-none">
                                    </div>
                                    @if ($change !== null)
                                        <p class="flex justify-between rounded-sm bg-warning-soft px-3 py-2 text-[15px] font-extrabold"><span>{{ __('sales::sales.desk.too_much') }}</span><span class="tabular-nums">{{ $change->format($locale) }}</span></p>
                                    @endif
                                @else
                                    <input wire:model="reference" aria-label="{{ __('sales::sales.desk.reference') }}" placeholder="{{ __('sales::sales.desk.reference') }}" class="{{ $field }} h-10 text-[14px]">
                                @endif
                                @if ($amount !== null && $amount->isPositive())
                                    <p class="text-[14px] leading-snug">{{ $amount->lessThan($due) ? $t('pay_left', ['left' => $due->minus($amount)->format($locale)]) : $t('pay_all') }} {{ $emailTo !== null ? $t('pay_mail') : '' }}</p>
                                @endif
                                @if ($payError !== '')
                                    <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2 text-[14px] font-semibold text-danger">{{ $payError }}</p>
                                @endif
                                <button type="button" wire:click="pay" wire:loading.attr="disabled" wire:target="pay" @disabled($amount === null || ! $amount->isPositive()) class="{{ $primary }}">
                                    {{ $amount !== null && $amount->isPositive() ? $t('collect', ['amount' => $amount->format($locale)]) : $t('collect_empty') }}
                                </button>
                                <button type="button" wire:click="toIdle" class="{{ $ghost }} h-11 text-[14px]">{{ $t('keep') }}</button>
                            </div>
                        @elseif ($mode === 'cancel')
                            <div role="group" aria-labelledby="tab-cancel-title" class="grid gap-3 rounded-sm border-2 border-danger/40 bg-danger-soft/40 p-3.5">
                                <p id="tab-cancel-title" class="text-[16px] font-extrabold">{{ $t('cancel_title') }}</p>
                                <p class="text-[14px] leading-snug">{{ $t('cancel_text', ['amount' => $due->format($locale)]) }}</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($cancelReasons as $why)
                                        <button type="button" wire:key="cw-{{ $why->value }}" wire:click="pickCancelWhy('{{ $why->value }}')" aria-pressed="{{ $cancelWhy === $why->value ? 'true' : 'false' }}" @class([$chip, $on => $cancelWhy === $why->value, $off => $cancelWhy !== $why->value])>{{ $why->label() }}</button>
                                    @endforeach
                                </div>
                                @if ($cancelWhy !== '')
                                    <p class="text-[13px] text-ink-muted">{{ $cancelWhy === 'written_off' ? $t('cancel_written_off') : $t('cancel_restock') }}</p>
                                @endif
                                @if ($cancelError !== '')
                                    <p role="alert" class="text-[13px] font-bold text-danger">{{ $cancelError }}</p>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button variant="danger" wire:click="cancelTab" wire:loading.attr="disabled" wire:target="cancelTab" :disabled="$cancelWhy === ''">{{ $t('cancel_confirm') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="toIdle">{{ $t('cancel_keep') }}</x-ui.button>
                                </div>
                            </div>
                        @else
                            <div class="grid grid-cols-1 gap-2.5">
                                <button type="button" wire:click="toPay" @disabled(! $due->isPositive()) class="{{ $primary }}">{{ $t('pay_button') }}</button>
                                @if ($enabled)
                                    <button type="button" wire:click="toAdd" class="{{ $ghost }}"><x-ui.icon name="plus" :size="18" />{{ $t('add_button') }}</button>
                                @endif
                                <div class="flex flex-wrap items-center justify-between gap-1" x-data="{ print(url) { let f = document.getElementById('ng-print-frame'); if (! f) { f = document.createElement('iframe'); f.id = 'ng-print-frame'; f.title = 'print'; f.setAttribute('aria-hidden', 'true'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0'; document.body.appendChild(f); } f.src = url; } }">
                                    <button type="button" x-on:click="print('{{ $printUrl }}')" class="ng-press inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-sm px-2 text-[14px] font-bold text-ink hover:bg-surface-sunken"><x-ui.icon name="printer" :size="16" />{{ $t('print') }}</button>
                                    <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="ng-press inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-sm px-2 text-[14px] font-bold text-ink hover:bg-surface-sunken"><x-ui.icon name="message-circle" :size="16" />{{ $t('whatsapp') }}</a>
                                </div>
                            </div>
                        @endif

                        <p class="border-t border-line pt-3 text-[13px] leading-snug text-ink-muted">
                            {{ $t('rules_note') }}
                            @if ($canCancel && $due->isPositive() && $mode === 'idle')
                                <button type="button" wire:click="toCancel" class="font-bold text-danger underline-offset-2 hover:underline">{{ $t('cancel_button') }}</button>
                            @endif
                        </p>
                    </aside>
                </div>
            @endif
        @endif
    @endif
</div>
