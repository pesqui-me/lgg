@php
    $p = fn (string $key, array $replace = []): string => __('catalog::catalog.page.'.$key, $replace);
    $d = fn (string $key, array $replace = []): string => __('catalog::catalog.drawer.'.$key, $replace);
    $r = fn (string $key, array $replace = []): string => __('catalog::catalog.rates.'.$key, $replace);
    $tones = [
        'membership' => 'bg-ink text-ink-inverse',
        'pass' => 'bg-brand-soft text-brand-ink',
        'single' => 'bg-surface-sunken text-ink',
        'trial' => 'bg-success-soft text-success',
    ];
    $states = [
        'on_sale' => 'bg-success-soft text-success',
        'draft' => 'bg-surface-sunken text-ink-muted',
        'archived' => 'bg-surface-sunken text-ink-muted',
    ];
    $dots = ['brand' => 'bg-brand', 'success' => 'bg-success', 'muted' => 'bg-line-control', 'ink' => 'bg-ink'];
    $tabs = ['prix' => $p('tabs.prices'), 'regles' => $p('tabs.rules'), 'vitrine' => $p('tabs.showcase'), 'historique' => $p('tabs.history')];
@endphp
<div class="grid grid-cols-1 gap-5" x-data="{ ask: false }">
    <header class="grid gap-3">
        <a href="{{ route('catalog.offers') }}" wire:navigate class="w-fit text-[13px] font-semibold text-brand-ink hover:underline">{{ $p('back') }}</a>
        <div class="flex flex-wrap items-start gap-x-6 gap-y-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-sm {{ $tones[$offer['kind']] }}"><x-ui.icon :name="$offer['icon']" :size="20" /></span>
                    <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $offer['name'] }}</h1>
                    <span class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $offer['family'] }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[12px] font-bold {{ $states[$offer['status']] }}">
                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $offer['statusLabel'] }}
                    </span>
                    @if ($reservedTo !== '')
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-[12px] font-bold text-warning"><x-ui.icon name="shield" :size="13" />{{ $r('reserved_badge', ['name' => $reservedTo]) }}</span>
                    @endif
                </div>
                <p class="mt-2.5 flex flex-wrap items-center gap-2 text-[13px] text-ink-muted">
                    <span class="rounded-xs bg-surface-sunken px-1.5 py-0.5 font-mono text-[13px] font-bold text-ink">{{ $offer['code'] }}</span>
                    @if ($offer['locked'])
                        <x-ui.icon name="lock" :size="13" />
                    @endif
                    <span>{{ $offer['codeText'] }}</span>
                </p>
            </div>
            @if ($canManage)
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    @if ($offer['archived'])
                        <x-ui.button class="h-12" wire:click="restore" wire:loading.attr="disabled" wire:target="restore"><x-ui.icon name="refresh-cw" :size="18" />{{ $p('restore') }}</x-ui.button>
                    @else
                        <x-ui.button variant="ghost" class="h-12" :href="route('catalog.offers.create', ['depuis' => $offer['publicId']])" wire:navigate><x-ui.icon name="copy" :size="18" />{{ $p('duplicate') }}</x-ui.button>
                        <x-ui.button variant="ghost" class="h-12" x-on:click="ask = ! ask" x-bind:aria-expanded="ask"><x-ui.icon name="archive" :size="18" />{{ $p('archive') }}</x-ui.button>
                        @unless ($offer['draft'] && ! $offer['priced'])
                            <x-ui.button variant="secondary" class="h-12" :href="route('catalog.offers.edit', $offer['publicId'])" wire:navigate><x-ui.icon name="pencil" :size="18" />{{ $p('edit') }}</x-ui.button>
                        @endunless
                        @if ($offer['draft'] && ! $offer['priced'])
                            <x-ui.button class="h-12" :href="route('catalog.offers.edit', $offer['publicId'])" wire:navigate><x-ui.icon name="tag" :size="18" />{{ __('catalog::catalog.list.set_prices') }}</x-ui.button>
                        @elseif ($offer['draft'])
                            <x-ui.button class="h-12" wire:click="publish" wire:loading.attr="disabled" wire:target="publish"><x-ui.icon name="check" :size="18" :stroke="2.25" />{{ $p('publish') }}</x-ui.button>
                        @else
                            <x-ui.button class="h-12" wire:click="openChange" wire:loading.attr="disabled" wire:target="openChange"><x-ui.icon name="tag" :size="18" />{{ $p('change_price') }}</x-ui.button>
                        @endif
                    @endif
                </div>
            @endif
        </div>

        @if ($canManage && ! $offer['archived'])
            <section x-show="ask" x-cloak x-transition.opacity.duration.150ms role="alertdialog" aria-labelledby="archive-title"
                     class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-md border border-line bg-surface p-4 sm:p-5">
                <div class="min-w-0 flex-[1_1_24rem]">
                    <h2 id="archive-title" class="text-[17px] font-extrabold">{{ $p('archive_title', ['name' => $offer['name']]) }}</h2>
                    <p class="mt-1 text-[14px] text-ink-muted">{{ $figures['active'] > 0 ? trans_choice('catalog::catalog.page.archive_text', $figures['active'], ['count' => $figures['active']]) : $p('archive_text_none') }}</p>
                </div>
                <div class="ml-auto flex gap-2">
                    <x-ui.button variant="ghost" x-on:click="ask = false">{{ $p('cancel') }}</x-ui.button>
                    <x-ui.button variant="dark" wire:click="archive" x-on:click="ask = false">{{ $p('archive') }}</x-ui.button>
                </div>
            </section>
        @endif
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="circle-check" :size="18" class="text-success" />{{ $notice }}
        </p>
    @endif
    @if ($error !== '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" />{{ $error }}
        </p>
    @endif
    @if ($offer['archived'])
        <p class="flex items-center gap-2 rounded-sm bg-surface-sunken px-4 py-3 text-[14px] font-semibold text-ink-muted"><x-ui.icon name="archive" :size="17" />{{ $p('archived_banner') }}</p>
    @elseif ($offer['draft'])
        <p class="flex items-center gap-2 rounded-sm bg-surface-sunken px-4 py-3 text-[14px] font-semibold text-ink-muted"><x-ui.icon name="pencil" :size="17" />{{ $p('draft_banner') }}</p>
    @endif

    {{-- Les chiffres --}}
    <section aria-label="{{ $p('figures') }}" @class(['grid grid-cols-2 gap-3', 'lg:grid-cols-4' => count($figures['tiles']) === 4, 'lg:grid-cols-3' => count($figures['tiles']) === 3])>
        @foreach ($figures['tiles'] as $tile)
            <div wire:key="fig-{{ $tile['key'] }}" class="min-w-0 rounded-md border border-line bg-surface px-4 py-3.5">
                <p class="text-[12.5px] font-bold text-ink-muted">{{ $tile['label'] }}</p>
                <p class="mt-1 text-[21px] font-extrabold leading-tight tabular-nums [overflow-wrap:anywhere] sm:text-[26px]">{{ $tile['value'] }}</p>
                @if ($tile['note'] !== '')
                    <p class="mt-0.5 line-clamp-2 text-[12.5px] text-ink-muted" title="{{ $tile['note'] }}">{{ $tile['note'] }}</p>
                @endif
            </div>
        @endforeach
    </section>

    {{-- Les nouveaux prix programmés --}}
    @foreach ($schedules as $i => $schedule)
        <section wire:key="schedule-{{ $i }}" class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-md border border-brand/50 bg-brand-soft px-4 py-3.5 sm:px-5">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand text-on-brand"><x-ui.icon name="calendar" :size="18" /></span>
            <div class="min-w-0 flex-[1_1_22rem]">
                <p class="text-[15px] font-extrabold">{{ $schedule['title'] }}</p>
                <p class="mt-0.5 text-[14px]">{{ $schedule['text'] }}</p>
            </div>
            @if ($canManage)
                <x-ui.button variant="secondary" class="ml-auto" wire:click="cancelSchedule" wire:loading.attr="disabled" wire:target="cancelSchedule">{{ $p('schedule_cancel') }}</x-ui.button>
            @endif
        </section>
    @endforeach

    {{-- Onglets --}}
    <div role="tablist" aria-label="{{ $offer['name'] }}" class="flex gap-1 overflow-x-auto border-b border-line">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="showTab('{{ $key }}')"
                    @class(['ng-press -mb-px h-11 border-b-2 px-3.5 text-[15px] font-semibold', 'border-ink text-ink' => $tab === $key, 'border-transparent text-ink-muted hover:text-ink' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'prix')
        <div id="panel-prix" role="tabpanel" aria-labelledby="tab-prix" class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section aria-labelledby="prices-title" class="min-w-0 rounded-md border border-line bg-surface">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-4 py-3.5 sm:px-5">
                <h2 id="prices-title" class="text-[17px] font-extrabold">{{ $p('prices_title') }}</h2>
                @if ($sameEverywhere)
                    <span class="text-[13px] font-semibold text-ink-muted">{{ $p('same_everywhere') }}</span>
                @elseif ($ownPrices !== '')
                    <span class="text-[13px] font-semibold text-ink-muted">{{ $ownPrices }}</span>
                @endif
            </div>
            <div class="sm:overflow-x-auto">
                <table class="w-full text-left max-sm:block">
                    <thead class="max-sm:hidden">
                        <tr class="text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted">
                            <th scope="col" class="h-10 px-5">{{ $p('col_duration') }}</th>
                            @foreach ($columns as $column)
                                <th scope="col" class="px-5 text-right">{{ $column['name'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="max-sm:block">
                        @foreach ($grid as $row)
                            <tr wire:key="grid-{{ $row['code'] }}" class="border-t border-line align-top max-sm:grid max-sm:grid-cols-1 max-sm:gap-2 max-sm:px-4 max-sm:py-3 sm:first:border-t-0">
                                <th scope="row" class="px-5 py-3.5 font-normal max-sm:p-0">
                                    <span class="block text-[16px] font-bold">{{ $row['label'] }}</span>
                                    <span class="mt-0.5 block font-mono text-[12px] font-semibold text-ink-muted">{{ $row['code'] }}</span>
                                </th>
                                @foreach ($row['cells'] as $c => $cell)
                                    <td class="px-5 py-3.5 text-right max-sm:flex max-sm:items-start max-sm:justify-between max-sm:gap-3 max-sm:p-0 max-sm:text-left">
                                        @if (count($columns) > 1)
                                            <span class="text-[13px] font-semibold text-ink-muted sm:hidden">{{ $columns[$c]['name'] }}</span>
                                        @endif
                                        <span class="block max-sm:text-right">
                                            @if ($cell['price'] !== null)
                                                @if ($cell['promo'] !== null)
                                                    <span class="block text-[12px] text-ink-muted"><s class="tabular-nums">{{ $cell['promo']['was'] }}</s> · {{ $cell['promo']['name'] }}</span>
                                                @endif
                                                <span @class(['block text-[17px] font-extrabold tabular-nums', 'text-brand-ink' => $cell['promo'] !== null])>{{ $cell['price'] }}</span>
                                                @if ($cell['per'] !== null)
                                                    <span class="mt-0.5 block text-[12.5px] text-ink-muted">{{ $cell['per'] }}@if ($cell['saving'] > 0) <span class="font-bold text-success">−{{ $cell['saving'] }} %</span>@endif</span>
                                                @endif
                                                @if ($cell['next'] !== null)
                                                    <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-brand-soft px-2 py-0.5 text-[12px] font-bold text-brand-ink"><x-ui.icon name="calendar" :size="12" />{{ $cell['next'] }}</span>
                                                @endif
                                            @else
                                                <span class="text-[14px] font-semibold text-ink-muted">{{ $p('not_sold') }}</span>
                                            @endif
                                        </span>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($offer['kind'] !== 'trial')
                <p class="flex items-start gap-2 border-t border-line px-4 py-3 text-[13px] text-ink-muted sm:px-5"><x-ui.icon name="info" :size="15" class="mt-0.5 shrink-0" />{{ $r('lowest_note') }}</p>
            @endif
        </section>

        @if ($offer['kind'] !== 'trial')
            <div class="grid min-w-0 grid-cols-1 content-start gap-4">
            <section aria-labelledby="rates-title" class="min-w-0 rounded-md border border-line bg-surface">
                <div class="flex items-center gap-3 border-b border-line px-4 py-3 sm:px-5">
                    <h2 id="rates-title" class="flex-1 text-[17px] font-extrabold">{{ $r('title') }}</h2>
                    @if ($canRate)
                        <x-ui.button variant="ghost" class="h-10 border border-line-control px-3 text-[14px]" wire:click="openRate" wire:loading.attr="disabled" wire:target="openRate"><x-ui.icon name="plus" :size="16" />{{ $r('add') }}</x-ui.button>
                    @endif
                </div>
                @forelse ($rates as $rate)
                    <div wire:key="rate-{{ $rate['publicId'] }}" x-data="{ drop: false }" class="flex gap-3 border-t border-line px-4 py-3.5 first-of-type:border-t-0 sm:px-5">
                        <span @class(['flex size-9 shrink-0 items-center justify-center rounded-sm', 'bg-brand-soft text-brand-ink' => $rate['audience'] === 'convention', 'bg-surface-sunken text-ink' => $rate['audience'] !== 'convention'])><x-ui.icon :name="$rate['icon']" :size="18" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                                <p class="min-w-0 flex-1 text-[15px] font-extrabold">{{ $rate['name'] }}</p>
                                @if ($canRate)
                                    <div class="flex items-center gap-1" x-show="! drop">
                                        <button type="button" wire:click="openRate('{{ $rate['publicId'] }}')" class="ng-press h-8 rounded-xs px-2 text-[13px] font-semibold text-brand-ink hover:bg-brand-soft">{{ $r('edit') }}</button>
                                        <button type="button" x-on:click="drop = true" class="ng-press h-8 rounded-xs px-2 text-[13px] font-semibold text-ink-muted hover:bg-surface-sunken hover:text-danger">{{ $r('remove') }}</button>
                                    </div>
                                @endif
                            </div>
                            <p class="mt-0.5 text-[13px] text-ink-muted">{{ $rate['sub'] }}</p>
                            <p class="mt-1.5 text-[14px] tabular-nums">
                                @foreach ($rate['prices'] as $i => $price)
                                    @if ($i > 0)<span class="text-ink-muted"> · </span>@endif<span class="whitespace-nowrap">{{ $price['label'] }} <b>{{ $price['price'] }}</b></span>
                                @endforeach
                            </p>
                            @if ($rate['warning'] !== '')
                                <p class="mt-1.5 flex items-start gap-1.5 text-[13px] font-semibold text-warning"><x-ui.icon name="circle-alert" :size="14" class="mt-0.5 shrink-0" />{{ $rate['warning'] }}</p>
                            @endif
                            @if ($canRate)
                                <div x-show="drop" x-cloak x-transition.opacity.duration.150ms role="alertdialog" aria-label="{{ $r('remove_title', ['name' => $rate['name']]) }}" class="mt-2.5 rounded-sm bg-surface-sunken px-3 py-2.5">
                                    <p class="text-[13px] font-semibold">{{ $r('remove_text') }}</p>
                                    <div class="mt-2 flex gap-2">
                                        <x-ui.button variant="ghost" class="h-9 px-3 text-[13px]" x-on:click="drop = false">{{ $p('cancel') }}</x-ui.button>
                                        <x-ui.button variant="dark" class="h-9 px-3 text-[13px]" wire:click="removeRate('{{ $rate['publicId'] }}')" x-on:click="drop = false">{{ $r('remove') }}</x-ui.button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="px-4 py-5 sm:px-5">
                        <p class="text-[14px] font-semibold">{{ $r('empty') }}</p>
                        <p class="mt-1 text-[13px] text-ink-muted">{{ $r('empty_hint') }}</p>
                    </div>
                @endforelse
            </section>

            <section aria-labelledby="promos-title" class="min-w-0 rounded-md border border-line bg-surface">
                <div class="flex items-center gap-3 border-b border-line px-4 py-3 sm:px-5">
                    <h2 id="promos-title" class="flex-1 text-[17px] font-extrabold">{{ __('catalog::catalog.promotions.title') }}</h2>
                    @if ($canRate)
                        <x-ui.button variant="ghost" :href="route('catalog.promotions.create', ['offre' => $offer['publicId']])" wire:navigate class="h-10 border border-line-control px-3 text-[14px]"><x-ui.icon name="plus" :size="16" />{{ __('catalog::catalog.promotions.add') }}</x-ui.button>
                    @endif
                </div>
                @forelse ($promotions as $promo)
                    @php($promoTag = $canRate ? 'a' : 'div')
                    <{{ $promoTag }} wire:key="promo-{{ $promo['publicId'] }}" @if ($canRate) href="{{ route('catalog.promotions.edit', $promo['publicId']) }}" wire:navigate @endif
                        @class(['flex items-center gap-3 border-t border-line px-4 py-3 first-of-type:border-t-0 sm:px-5', 'hover:bg-surface-sunken/60' => $canRate])>
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="text-[15px] font-extrabold">{{ $promo['name'] }}</span>
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] font-bold {{ $promo['tone'] }}"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $promo['stateLabel'] }}</span>
                            </span>
                            <span class="mt-0.5 block text-[13px] text-ink-muted">{{ $promo['line'] }}</span>
                        </span>
                        @if ($canRate)<x-ui.icon name="chevron-right" :size="16" class="shrink-0 text-ink-muted" />@endif
                    </{{ $promoTag }}>
                @empty
                    <div class="px-4 py-5 sm:px-5">
                        <p class="text-[14px] font-semibold">{{ __('catalog::catalog.promotions.empty') }}</p>
                        <p class="mt-1 text-[13px] text-ink-muted">{{ __('catalog::catalog.promotions.empty_hint') }}</p>
                    </div>
                @endforelse
            </section>
            </div>
        @endif
        </div>
    @elseif ($tab === 'regles')
        <section id="panel-regles" role="tabpanel" aria-labelledby="tab-regles" class="rounded-md border border-line bg-surface">
            <div class="flex items-center gap-4 border-b border-line px-4 py-3.5 sm:px-5">
                <h2 class="text-[17px] font-extrabold">{{ $p('rules_title') }}</h2>
                @if ($canManage && ! $offer['archived'])
                    <a href="{{ route('catalog.offers.edit', ['offer' => $offer['publicId'], 'etape' => 3]) }}" wire:navigate class="ml-auto text-[14px] font-semibold text-brand-ink hover:underline">{{ $p('edit') }}</a>
                @endif
            </div>
            <dl>
                @foreach ($rules as $i => $rule)
                    <div wire:key="rule-{{ $i }}" class="grid gap-1 border-t border-line px-4 py-3.5 first:border-t-0 sm:grid-cols-[14rem_1fr] sm:gap-5 sm:px-5">
                        <dt class="text-[14px] font-semibold text-ink-muted">{{ $rule['label'] }}</dt>
                        <dd>
                            <span class="block text-[15px] font-bold">{{ $rule['value'] }}</span>
                            @if ($rule['note'] !== '')
                                <span class="mt-0.5 block text-[13px] text-ink-muted">{{ $rule['note'] }}</span>
                            @endif
                            @if (($rule['settings'] ?? false) && $canManage)
                                <a href="{{ route('settings.registration-fee') }}" wire:navigate class="mt-1 inline-block text-[13px] font-semibold text-brand-ink hover:underline">{{ $p('rule_fee_settings') }}</a>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @elseif ($tab === 'vitrine')
        <livewire:catalog.offer-showcase :offer="$offer['publicId']" wire:key="showcase-{{ $offer['publicId'] }}" />
    @else
        <section id="panel-historique" role="tabpanel" aria-labelledby="tab-historique" class="rounded-md border border-line bg-surface px-4 py-4 sm:px-5">
            <h2 class="sr-only">{{ $p('history_title') }}</h2>
            <ol class="relative grid gap-4 before:absolute before:top-2 before:bottom-2 before:left-[5px] before:w-px before:bg-line">
                @foreach ($history as $i => $item)
                    <li wire:key="history-{{ $i }}" class="relative grid grid-cols-[auto_1fr] gap-x-3.5">
                        <span class="relative mt-1.5 size-[11px] rounded-full ring-4 ring-surface {{ $dots[$item['tone']] }}" aria-hidden="true"></span>
                        <div class="min-w-0">
                            <p class="text-[12.5px] font-semibold text-ink-muted">{{ $item['date'] }}</p>
                            <p class="text-[15px]">{{ $item['text'] }}</p>
                            @if ($item['who'] !== '')
                                <p class="text-[12.5px] text-ink-muted">{{ $item['who'] }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    {{-- Tiroir « Changer le prix » --}}
    @if ($change !== null)
        <div class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" x-on:keydown.escape.window="$wire.closeChange()">
            <section role="dialog" aria-modal="true" aria-labelledby="change-title" x-trap.noscroll="true"
                     class="flex max-h-[92dvh] w-full flex-col rounded-t-lg bg-surface shadow-sheet sm:max-h-none sm:max-w-[34rem] sm:rounded-none">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <h2 id="change-title" class="text-xl font-extrabold leading-tight">{{ $d('title', ['name' => $offer['name']]) }}</h2>
                    <button type="button" wire:click="closeChange" class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $d('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <div class="grid flex-1 content-start gap-5 overflow-y-auto px-5 py-4">
                    @if (count($change['branches']) > 1)
                        <div class="grid gap-2">
                            <p class="text-[14px] font-bold">{{ $d('where') }}</p>
                            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $d('where') }}">
                                @foreach ($change['branches'] as $branch)
                                    <button type="button" wire:key="cb-{{ $branch['id'] }}" wire:click="toggleChangeBranch({{ $branch['id'] }})" aria-pressed="{{ $branch['on'] ? 'true' : 'false' }}"
                                            @class(['ng-press inline-flex h-11 items-center gap-2 rounded-full border px-4 text-[15px] font-semibold', 'border-ink bg-ink text-ink-inverse' => $branch['on'], 'border-line-control bg-surface hover:border-ink' => ! $branch['on']])>
                                        @if ($branch['on'])<x-ui.icon name="check" :size="16" :stroke="2.25" />@endif{{ $branch['name'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="grid gap-3">
                        <p class="text-[14px] font-bold">{{ $d('new_prices') }}</p>
                        @foreach ($change['rows'] as $i => $row)
                            <div wire:key="cr-{{ $row['publicId'] }}" class="grid grid-cols-[minmax(0,1fr)_11rem] items-center gap-x-3">
                                <label for="cp-{{ $i }}" class="min-w-0">
                                    <span class="block text-[15px] font-bold">{{ $row['label'] }}</span>
                                    <span class="block truncate text-[12.5px] text-ink-muted" title="{{ $row['today'] }}">{{ $row['today'] }}</span>
                                </label>
                                <div @class(['flex h-12 items-center rounded-sm border bg-surface focus-within:border-ink', 'border-line-control' => $row['direction'] === 'same', 'border-warning' => $row['direction'] === 'up', 'border-success' => $row['direction'] === 'down'])>
                                    @if ($row['direction'] !== 'same')
                                        <x-ui.icon :name="$row['direction'] === 'up' ? 'arrow-up' : 'arrow-down'" :size="15" @class(['ml-2.5', 'text-warning' => $row['direction'] === 'up', 'text-success' => $row['direction'] === 'down']) />
                                    @endif
                                    <input id="cp-{{ $i }}" type="text" inputmode="decimal" autocomplete="off" wire:model.blur.live="changePrices.{{ $row['publicId'] }}"
                                           class="h-full w-full min-w-0 bg-transparent px-3 text-right text-[17px] font-bold tabular-nums outline-none">
                                    <span class="whitespace-nowrap pr-3 text-[13px] font-semibold text-ink-muted">{{ $change['symbol'] }}</span>
                                </div>
                            </div>
                        @endforeach
                        @if ($change['canRecalc'])
                            <div>
                                <button type="button" wire:click="recalc" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm px-3 text-[14px] font-semibold text-brand-ink hover:bg-brand-soft">
                                    <x-ui.icon name="calculator" :size="16" />{{ $d('recalc') }}
                                </button>
                                <p class="px-3 text-[12.5px] text-ink-muted">{{ $d('recalc_hint', ['label' => $change['firstLabel']]) }}</p>
                            </div>
                        @endif
                    </div>

                    <div class="grid gap-2">
                        <p class="text-[14px] font-bold">{{ $d('when') }}</p>
                        <div role="group" aria-label="{{ $d('when') }}" class="inline-flex w-fit rounded-sm border border-line-control bg-surface p-0.5">
                            <button type="button" wire:click="$set('when', 'now')" aria-pressed="{{ $when === 'now' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $when === 'now', 'hover:bg-surface-sunken' => $when !== 'now'])>{{ $d('now') }}</button>
                            <button type="button" wire:click="$set('when', 'date')" aria-pressed="{{ $when === 'date' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $when === 'date', 'hover:bg-surface-sunken' => $when !== 'date'])>{{ $d('date') }}</button>
                        </div>
                        @if ($when === 'date')
                            <div class="flex flex-wrap items-center gap-3">
                                <label for="change-from" class="sr-only">{{ $d('date') }}</label>
                                <input id="change-from" type="date" wire:model.live="from" min="{{ $change['minDate'] }}" max="{{ $change['maxDate'] }}"
                                       class="h-12 rounded-sm border border-line-control bg-surface px-3.5 text-[16px] font-semibold focus:border-ink focus:outline-none">
                                @if ($change['inDays'] !== '')
                                    <span class="text-[14px] text-ink-muted">{{ $change['inDays'] }}</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="rounded-md bg-surface-sunken px-4 py-3.5">
                        <p class="text-[14px] font-bold">{{ $d('impact_title') }}</p>
                        <ul class="mt-1.5 grid gap-1.5 text-[14px]">
                            @foreach ($change['impact'] as $line)
                                <li class="flex gap-2"><x-ui.icon name="check" :size="15" class="mt-0.5 text-success" />{{ $line }}</li>
                            @endforeach
                        </ul>
                    </div>

                    @if ($changeError !== '')
                        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[14px] font-semibold text-danger">
                            <x-ui.icon name="circle-alert" :size="17" />{{ $changeError }}
                        </p>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-line px-5 py-3.5">
                    <x-ui.button variant="ghost" class="h-12 max-sm:hidden" wire:click="closeChange">{{ $p('cancel') }}</x-ui.button>
                    <x-ui.button class="h-12 max-sm:w-full" wire:click="applyChange" wire:loading.attr="disabled" wire:target="applyChange,changePrices,from">{{ $change['confirm'] }}</x-ui.button>
                </div>
            </section>
        </div>
    @endif

    {{-- Tiroir « Tarif réservé » --}}
    @if ($rateForm !== null)
        <div class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" x-on:keydown.escape.window="$wire.closeRate()">
            <section role="dialog" aria-modal="true" aria-labelledby="rate-title" x-trap.noscroll="true"
                     class="flex max-h-[92dvh] w-full flex-col rounded-t-lg bg-surface shadow-sheet sm:max-h-none sm:max-w-[34rem] sm:rounded-none">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="rate-title" class="text-xl font-extrabold leading-tight">{{ $rateForm['editing'] ? $r('drawer_edit') : $r('drawer_add') }}</h2>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $offer['name'] }}</p>
                    </div>
                    <button type="button" wire:click="closeRate" class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $d('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <div class="grid flex-1 content-start gap-5 overflow-y-auto px-5 py-4">
                    @if (! $rateForm['editing'])
                        <div class="grid gap-2">
                            <p class="text-[14px] font-bold">{{ $r('for_whom') }}</p>
                            <div role="group" aria-label="{{ $r('for_whom') }}" class="inline-flex w-fit rounded-sm border border-line-control bg-surface p-0.5">
                                <button type="button" wire:click="$set('rateAudience', 'convention')" aria-pressed="{{ $rateAudience === 'convention' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $rateAudience === 'convention', 'hover:bg-surface-sunken' => $rateAudience !== 'convention'])>{{ $r('audience_convention') }}</button>
                                <button type="button" wire:click="$set('rateAudience', 'proof')" aria-pressed="{{ $rateAudience === 'proof' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $rateAudience === 'proof', 'hover:bg-surface-sunken' => $rateAudience !== 'proof'])>{{ $r('audience_proof') }}</button>
                            </div>
                        </div>
                    @endif

                    @if ($rateAudience === 'convention')
                        <div class="grid gap-1.5">
                            <label for="rate-convention" class="text-[14px] font-bold">{{ $r('convention') }}</label>
                            @if ($rateForm['conventions'] === [] && $rateConvention === '')
                                <p class="rounded-sm bg-surface-sunken px-3.5 py-3 text-[14px]">{{ $r('no_convention') }}
                                    @if ($rateForm['canConfigure'])<a href="{{ route('settings.conventions') }}" wire:navigate class="font-semibold text-brand-ink hover:underline">{{ $r('no_convention_link') }}</a>@endif
                                </p>
                            @else
                                <select id="rate-convention" wire:model="rateConvention" @disabled($rateForm['editing']) class="h-12 w-full rounded-sm border border-line-control bg-surface px-3 text-[16px] font-semibold disabled:bg-surface-sunken">
                                    @foreach ($rateForm['conventions'] as $id => $convention)
                                        <option value="{{ $id }}">{{ trans_choice('catalog::catalog.rates.convention_option', $convention['members'], ['name' => $convention['name'], 'count' => $convention['members']]) }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[13px] text-ink-muted">{{ $r('convention_hint') }}</p>
                            @endif
                        </div>
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid content-start gap-1.5">
                                <label for="rate-proof" class="text-[14px] font-bold">{{ $r('proof') }}</label>
                                <select id="rate-proof" wire:model="rateProof" @disabled($rateForm['editing']) class="h-12 w-full rounded-sm border border-line-control bg-surface px-3 text-[16px] font-semibold disabled:bg-surface-sunken">
                                    @foreach ($rateForm['proofs'] as $kind => $label)
                                        <option value="{{ $kind }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid content-start gap-1.5">
                                <label for="rate-name" class="text-[14px] font-bold">{{ $r('name') }}</label>
                                <input id="rate-name" type="text" maxlength="40" wire:model="rateName" placeholder="{{ $r('name_placeholder') }}" autocomplete="off"
                                       class="h-12 w-full rounded-sm border border-line-control bg-surface px-3.5 text-[16px] font-semibold focus:border-ink focus:outline-none">
                            </div>
                            <p class="text-[13px] text-ink-muted sm:col-span-2">{{ $r('proof_hint') }}</p>
                        </div>
                    @endif

                    <div class="grid gap-3">
                        <div>
                            <p class="text-[14px] font-bold">{{ $r('prices') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $r('prices_hint') }}</p>
                        </div>
                        @foreach ($rateForm['rows'] as $i => $row)
                            <div wire:key="rr-{{ $row['publicId'] }}" class="grid grid-cols-[minmax(0,1fr)_11rem] items-center gap-x-3">
                                <label for="rp-{{ $i }}" class="min-w-0">
                                    <span class="block text-[15px] font-bold">{{ $row['label'] }}</span>
                                    <span @class(['block truncate text-[12.5px]', 'font-semibold text-warning' => $row['state'] === 'dearer', 'text-ink-muted' => $row['state'] !== 'dearer']) title="{{ $row['public'] }}">{{ $row['state'] === 'dearer' ? $r('not_lower') : $row['public'] }}</span>
                                </label>
                                <div @class(['flex h-12 items-center rounded-sm border bg-surface focus-within:border-ink', 'border-line-control' => in_array($row['state'], ['empty', 'invalid'], true), 'border-warning' => $row['state'] === 'dearer', 'border-success' => $row['state'] === 'lower'])>
                                    @if ($row['state'] === 'lower')
                                        <x-ui.icon name="arrow-down" :size="15" class="ml-2.5 text-success" />
                                    @endif
                                    <input id="rp-{{ $i }}" type="text" inputmode="decimal" autocomplete="off" wire:model.blur.live="ratePrices.{{ $row['publicId'] }}" placeholder="—"
                                           class="h-full w-full min-w-0 bg-transparent px-3 text-right text-[17px] font-bold tabular-nums outline-none">
                                    <span class="whitespace-nowrap pr-3 text-[13px] font-semibold text-ink-muted">{{ $rateForm['symbol'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <p class="flex items-start gap-2 rounded-md bg-surface-sunken px-4 py-3 text-[13px]"><x-ui.icon name="info" :size="15" class="mt-0.5 shrink-0 text-ink-muted" />{{ $r('lowest_note') }}</p>

                    @if ($rateError !== '')
                        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[14px] font-semibold text-danger">
                            <x-ui.icon name="circle-alert" :size="17" />{{ $rateError }}
                        </p>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-line px-5 py-3.5">
                    <x-ui.button variant="ghost" class="h-12 max-sm:hidden" wire:click="closeRate">{{ $p('cancel') }}</x-ui.button>
                    <x-ui.button class="h-12 max-sm:w-full" wire:click="saveRate" wire:loading.attr="disabled" wire:target="saveRate,ratePrices">{{ $r('save') }}</x-ui.button>
                </div>
            </section>
        </div>
    @endif
</div>
