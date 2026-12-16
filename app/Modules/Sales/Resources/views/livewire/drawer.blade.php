{{-- Ma caisse : ouvrir avec le fond trouvé dans le tiroir, noter ce qui sort, puis fermer en trois temps :
     compter à l'aveugle (par coupures ou en tapant le total), comparer avec l'attendu, ranger et fermer. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('sales::sales.drawer.'.$key, $replace);
    $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $primary = 'ng-press flex h-13 w-full items-center justify-center gap-2 rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:cursor-not-allowed disabled:bg-surface-sunken disabled:text-ink-muted';
    $dark = 'ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-ink px-4 text-[15px] font-bold text-ink-inverse hover:bg-ink/90 disabled:opacity-50';
    $ghost = 'ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink';
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base focus:border-ink focus:outline-none';
    $label = 'mb-2 text-[13px] font-bold tracking-wide';
    $mode ??= null;
    $manager ??= false;
    $tills ??= [];
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <div class="min-w-0">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $manager ? $t('nav_manager') : $t('title') }}</h1>
            @if ($mode === 'open')
                <p class="mt-1.5 text-[15px] text-ink-muted">@if ($manager){{ $t('my_drawer') }} · @endif{{ $t('opened_line', ['time' => $openedAt, 'service' => $service]) }}</p>
            @elseif ($mode === 'closed')
                <p class="mt-1.5 text-[15px] text-ink-muted">@if ($manager){{ $t('my_drawer') }} · @endif{{ $t('not_open') }}</p>
            @endif
        </div>
        @if (in_array($mode, ['open', 'closed'], true) && $step === 'day' && ($mode === 'open' || $manager))
            <div class="ms-auto flex flex-wrap items-center gap-2">
                @if ($mode === 'open')
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-3 py-1 text-[13px] font-bold text-success"><span class="size-2 rounded-full bg-success" aria-hidden="true"></span>{{ $t('badge_open') }}</span>
                @endif
                @if ($manager)
                    <a href="{{ route('tabs.index') }}" wire:navigate class="ng-press inline-flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-[14px] font-bold hover:border-ink"><x-ui.icon name="notebook-pen" :size="16" />{{ $t('go_tabs') }}</a>
                @endif
            </div>
        @endif
        @if ($mode === 'open')
            @if ($step !== 'day')
                <ol class="ms-auto flex flex-wrap items-center gap-1.5 text-[13px] font-bold" aria-label="{{ $t('steps_label') }}">
                    @foreach (['count' => $t('step_count'), 'reveal' => $t('step_compare'), 'store' => $t('step_store')] as $key => $name)
                        @php
                            $state = match (true) {
                                $step === 'count' && $key === 'count', $step === 'reveal' && $key !== 'count' => 'now',
                                $step === 'reveal' && $key === 'count' => 'done',
                                default => 'next',
                            };
                        @endphp
                        <li @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1', 'bg-ink text-ink-inverse' => $state === 'now', 'bg-success-soft text-success' => $state === 'done', 'bg-surface-sunken text-ink-muted' => $state === 'next']) @if ($state === 'now') aria-current="step" @endif>
                            @if ($state === 'done')<x-ui.icon name="check" :size="14" :stroke="3" />@else<span class="tabular-nums">{{ $loop->iteration }}</span>@endif
                            {{ $name }}
                        </li>
                    @endforeach
                </ol>
            @endif
        @endif
    </header>

    @if ($branchId === null)
        <x-ui.alert tone="warning">{{ __('sales::sales.desk.pick_branch') }}</x-ui.alert>
    @elseif ($mode === 'report')
        {{-- Le rapport d'une caisse fermée. --}}
        <section class="grid max-w-2xl grid-cols-1 gap-4 rounded-md border border-line bg-surface p-5 sm:p-6">
            <div class="flex items-start gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-success-soft text-success"><x-ui.icon name="check" :size="22" :stroke="2.5" /></span>
                <div class="min-w-0">
                    <h2 class="text-[22px] font-extrabold leading-tight">{{ $report['title'] }}</h2>
                    <p class="text-[14px] text-ink-muted first-letter:uppercase">{{ $report['day'] }} · {{ $report['sub'] }}</p>
                </div>
            </div>
            <dl class="grid grid-cols-1 text-[15px] tabular-nums">
                @foreach ($report['rows'] as $row)
                    <div @class(['flex items-baseline justify-between gap-4 py-1.5', 'mt-1.5 border-t border-line pt-3' => $row['rule']])>
                        <dt @class(['min-w-0', 'font-extrabold' => $row['strong'], 'text-ink-muted' => $row['tone'] === 'muted'])>{{ $row['label'] }}</dt>
                        <dd @class(['m-0 text-right whitespace-nowrap', 'font-extrabold' => $row['strong'], 'text-success' => $row['tone'] === 'success', 'text-danger' => $row['tone'] === 'danger', 'text-warning' => $row['tone'] === 'warning', 'text-ink-muted' => $row['tone'] === 'muted'])>{{ $row['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($report['gapLine'] !== '')
                <p class="rounded-sm bg-surface-sunken px-3 py-2.5 text-[14px] leading-snug">{{ $report['gapLine'] }}</p>
            @endif
            <p class="text-[14px] text-ink-muted">{{ $report['nextLine'] }}</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('drawer.report', ['closing' => $closing->public_id]) }}" target="_blank" rel="noopener" class="{{ $dark }}"><x-ui.icon name="printer" :size="17" />{{ $t('print_report') }}</a>
                <button type="button" wire:click="backFromReport" class="{{ $ghost }}">{{ $t('back_drawer') }}</button>
            </div>
        </section>
    @elseif ($mode === 'closed')
        {{-- Pas de caisse ouverte ici : on l'ouvre avec le fond trouvé dans le tiroir. --}}
        <section class="grid max-w-2xl grid-cols-1 gap-4 rounded-md border border-warning/40 bg-warning-soft p-5 sm:p-6">
            <h2 class="flex items-center gap-2 text-[20px] font-extrabold text-warning"><x-ui.icon name="banknote" :size="22" />{{ $t('open_title') }}</h2>
            @if ($last !== null)
                <p class="text-[15px] leading-snug">{!! $t('open_last', ['when' => e($lastWhen), 'by' => e($lastBy), 'amount' => '<b class="whitespace-nowrap">'.e($last->left()->format($locale)).'</b>']) !!}</p>
            @else
                <p class="text-[15px] leading-snug">{{ $t('open_first') }}</p>
            @endif
            @if ($otherFloat || $last === null)
                <div class="grid gap-2.5">
                    <div role="group" aria-label="{{ $t('float_label') }}" class="flex flex-wrap gap-1.5">
                        @foreach ($floatChoices as $choice)
                            <button type="button" wire:key="fc-{{ $choice['value'] }}" wire:click="pickFloat({{ $choice['value'] }})" class="{{ $chip }} {{ $floatText !== '' && $floatText === \App\Support\Money\Money::of($choice['value'], $currency)->toDecimalString() ? $on : $off }}">{{ $choice['label'] }}</button>
                        @endforeach
                    </div>
                    <label class="grid max-w-xs gap-1.5">
                        <span class="text-[13px] font-bold">{{ $t('float_label') }}</span>
                        <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="floatText" autocomplete="off" class="{{ $field }} text-[17px] font-bold tabular-nums">
                    </label>
                    @if ($last !== null)
                        <p class="text-[13px] text-warning">{{ $t('float_signalled') }}</p>
                    @endif
                </div>
            @endif
            @if ($error !== '')
                <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $error }}</p>
            @endif
            <div class="flex flex-wrap gap-2">
                @if ($last !== null && ! $otherFloat)
                    <button type="button" wire:click="openDrawer" wire:loading.attr="disabled" class="{{ $dark }}">{{ $t('open_with', ['amount' => $last->left()->format($locale)]) }}</button>
                    <button type="button" wire:click="differentFloat" class="{{ $ghost }}">{{ $t('float_different') }}</button>
                @else
                    <button type="button" wire:click="openDrawer" wire:loading.attr="disabled" @disabled(trim($floatText) === '') class="{{ $dark }}">{{ $t('open_button') }}</button>
                    @if ($last !== null)
                        <button type="button" wire:click="differentFloat" class="{{ $ghost }}">{{ $t('float_same') }}</button>
                    @endif
                @endif
            </div>
            <p class="text-[13px] text-ink-muted">{{ $station !== null ? $t('station_line', ['station' => $station]) : $t('personal_line') }}</p>
        </section>
        @if ($last !== null)
            <p class="text-[14px]"><button type="button" wire:click="$set('closingId', '{{ $last->public_id }}')" class="font-bold text-brand-ink underline-offset-2 hover:underline">{{ $t('see_last_report') }}</button></p>
        @endif
    @elseif ($step === 'day')
        <p class="-mt-3 text-[14px] text-ink-muted">{{ implode(' · ', array_filter([$branchName, $station !== null ? $t('station_name', ['station' => $station]) : null, $opener])) }}</p>

        @if ($notice !== '')
            <p role="status" class="flex items-center gap-2 rounded-sm border border-success/30 bg-success-soft px-4 py-3 text-[15px] font-bold text-success"><x-ui.icon name="check" :size="18" />{{ $notice }}</p>
        @endif

        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-[repeat(auto-fill,minmax(12rem,1fr))]">
            <div class="rounded-md border border-line bg-surface p-4">
                <p class="text-[13px] font-bold text-ink-muted">{{ $t('tile_float') }}</p>
                <p class="mt-1 text-[24px] leading-none font-extrabold tabular-nums ng-condensed">{{ $session->float()->format($locale) }}</p>
                <p class="mt-1.5 text-[13px] text-ink-muted">{{ $t('tile_float_sub', ['time' => $openedAt]) }}</p>
            </div>
            <div class="rounded-md border border-line bg-surface p-4">
                <p class="text-[13px] font-bold text-ink-muted">{{ $t('tile_sales') }}</p>
                <p class="mt-1 text-[24px] leading-none font-extrabold tabular-nums ng-condensed">{{ $summary->sales }}</p>
                <p class="mt-1.5 text-[13px] text-ink-muted">{{ trans_choice('sales::sales.drawer.tile_sales_sub', $summary->cashSales, ['count' => $summary->cashSales]) }}</p>
            </div>
            @foreach ($others as $other)
                <div wire:key="tile-{{ $other['method'] }}" class="rounded-md border border-line bg-surface p-4">
                    <p class="text-[13px] font-bold text-ink-muted">{{ $other['label'] }}</p>
                    <p class="mt-1 text-[24px] leading-none font-extrabold tabular-nums ng-condensed">{{ $other['amount']->format($locale) }}</p>
                    <p class="mt-1.5 text-[13px] text-ink-muted">{{ trans_choice('sales::sales.drawer.tile_payments', $other['count'], ['count' => $other['count']]) }}</p>
                </div>
            @endforeach
            <div class="rounded-md border border-line bg-surface p-4">
                <p class="text-[13px] font-bold text-ink-muted">{{ $t('tile_outs') }}</p>
                <p class="mt-1 text-[24px] leading-none font-extrabold tabular-nums ng-condensed">{{ $summary->outs->plus($summary->cashBack)->format($locale) }}</p>
                <p class="mt-1.5 text-[13px] text-ink-muted">{{ trans_choice('sales::sales.drawer.tile_outs_sub', $summary->outCount, ['count' => $summary->outCount]) }}@if ($summary->refundCount > 0) · {{ trans_choice('sales::sales.drawer.tile_refunds', $summary->refundCount, ['count' => $summary->refundCount]) }}@endif</p>
            </div>
        </div>

        <p class="flex items-start gap-2.5 rounded-sm bg-surface-sunken px-4 py-3 text-[14px] leading-snug"><x-ui.icon name="eye-off" :size="18" class="mt-px shrink-0 text-ink-muted" /><span>{{ $t('blind_note') }}</span></p>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="min-w-0 overflow-hidden rounded-md border border-line bg-surface" aria-labelledby="outs-title">
                <div class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
                    <h2 id="outs-title" class="text-[16px] font-extrabold">{{ $t('outs_title') }}</h2>
                    <button type="button" wire:click="openOut" class="ng-press ms-auto inline-flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-[14px] font-bold hover:border-ink"><x-ui.icon name="minus" :size="16" />{{ $t('out_button') }}</button>
                </div>
                @if ($outs === [])
                    <p class="px-4 py-6 text-[14px] text-ink-muted">{{ $t('outs_empty') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($outs as $i => $out)
                            <li wire:key="out-{{ $i }}" class="flex items-center gap-3 px-4 py-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon :name="$out['icon']" :size="17" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-[15px] font-bold">{{ $out['title'] }} <span class="ms-1 text-[13px] font-medium text-ink-muted">{{ $out['time'] }}</span></p>
                                    <p class="text-[13px] leading-snug text-ink-muted">{{ $out['sub'] }}</p>
                                </div>
                                @if ($out['photo'] !== null)
                                    <a href="{{ $out['photo'] }}" target="_blank" rel="noopener" class="ng-press inline-flex h-9 shrink-0 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken"><x-ui.icon name="image" :size="16" /><span class="sr-only sm:not-sr-only">{{ $t('receipt_photo') }}</span></a>
                                @endif
                                <span class="shrink-0 text-[15px] font-extrabold whitespace-nowrap tabular-nums">− {{ $out['amount']->format($locale) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <aside class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-4.5 lg:sticky lg:top-20" aria-labelledby="close-title">
                <h2 id="close-title" class="text-[18px] font-extrabold">{{ $t('close_title') }}</h2>
                <p class="text-[14px] leading-snug text-ink-muted">{{ $t('close_text') }}@if ($managerName !== '') {{ $t('close_remind', ['hour' => $remindHour === 24 ? $t('midnight') : $t('hour', ['hour' => $remindHour]), 'name' => $managerName]) }}@endif</p>
                <button type="button" wire:click="startCount" class="{{ $primary }}"><x-ui.icon name="calculator" :size="20" />{{ $t('count_button') }}</button>
            </aside>
        </div>

        @if ($outOpen)
            @include('sales::partials.cash-out-drawer')
        @endif
    @elseif ($step === 'count')
        @php
            $counts = [];
            foreach ($denominations as $d) {
                $counts[$d['key']] = (int) ($coins[$d['key']] ?? 0);
            }
            $groups = array_filter([
                $t('notes') => array_values(array_filter($denominations, fn (array $d): bool => $d['note'])),
                $t('coins') => array_values(array_filter($denominations, fn (array $d): bool => ! $d['note'])),
            ]);
            $total = $denominations === [] || $byTotal;
        @endphp
        <div x-data="{
                c: @js((object) $counts),
                v: @js((object) array_column($denominations, 'value', 'key')),
                total: @js($total),
                typed: @js($typedTotal),
                money: new Intl.NumberFormat(@js(str_replace('_', '-', $locale)), { style: 'currency', currency: @js($currency), maximumFractionDigits: @js(\App\Support\Money\Money::zero($currency)->currency->minorDigits) }),
                step(k, d) { this.c[k] = Math.max(0, (parseInt(this.c[k], 10) || 0) + d) },
                clean() { return Object.fromEntries(Object.keys(this.c).map((k) => [k, Math.max(0, parseInt(this.c[k], 10) || 0)])) },
                sum() { return Object.keys(this.c).reduce((s, k) => s + (parseInt(this.c[k], 10) || 0) * this.v[k], 0) },
                minor() { const s = String(this.typed || '').replace(/[\s  ]/g, '').replace(',', '.'); const n = parseFloat(s); return isNaN(n) ? 0 : Math.round(n * {{ 10 ** \App\Support\Money\Money::zero($currency)->currency->minorDigits }}) },
                shown() { const m = this.total ? this.minor() : this.sum(); return this.money.format(m / {{ 10 ** \App\Support\Money\Money::zero($currency)->currency->minorDigits }}) },
             }"
             class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="min-w-0 rounded-md border border-line bg-surface" aria-labelledby="count-title">
                <div class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
                    <h2 id="count-title" class="text-[18px] font-extrabold">{{ $t('count_title') }}</h2>
                    @if ($denominations !== [])
                        <div role="group" aria-label="{{ $t('count_how') }}" class="ms-auto grid grid-cols-2 gap-0.5 rounded-sm border border-line-control bg-surface p-0.5 text-[14px] font-bold">
                            <button type="button" x-on:click="total = false" x-bind:aria-pressed="(! total).toString()" x-bind:class="! total ? 'bg-ink text-ink-inverse' : 'hover:bg-surface-sunken'" class="ng-press h-9 rounded-[5px] px-3">{{ $t('by_coins') }}</button>
                            <button type="button" x-on:click="total = true" x-bind:aria-pressed="total.toString()" x-bind:class="total ? 'bg-ink text-ink-inverse' : 'hover:bg-surface-sunken'" class="ng-press h-9 rounded-[5px] px-3">{{ $t('by_total') }}</button>
                        </div>
                    @endif
                </div>
                <div x-show="! total" class="@container grid grid-cols-1 gap-5 p-4">
                    {{-- Deux colonnes seulement quand chaque ligne y tient (coupure, compteur, sous-total). --}}
                    <div class="grid grid-cols-1 gap-5 @min-[42rem]:grid-cols-2 @min-[42rem]:gap-x-10">
                    @foreach ($groups as $title => $list)
                        <fieldset class="@container min-w-0">
                            <legend class="{{ $label }} text-ink-muted uppercase">{{ $title }}</legend>
                            <ul class="grid gap-1.5">
                                @foreach ($list as $d)
                                    <li wire:key="d-{{ $d['key'] }}" class="flex items-center gap-2">
                                        <span aria-hidden="true" @class(['hidden shrink-0 border border-ink/25 bg-surface-sunken @min-[23.5rem]:block', 'h-6 w-11 rounded-[3px]' => $d['note'], 'mx-2 size-7 rounded-full' => ! $d['note']])></span>
                                        <span class="w-24 shrink-0 text-[14px] font-bold whitespace-nowrap tabular-nums">{{ \App\Support\Money\Money::of($d['value'], $currency)->format($locale) }}</span>
                                        <div class="inline-flex items-center rounded-sm border border-line-control bg-surface">
                                            <button type="button" x-on:click="step('{{ $d['key'] }}', -1)" class="ng-press flex size-10 items-center justify-center rounded-l-sm hover:bg-surface-sunken" aria-label="{{ $t('less', ['value' => \App\Support\Money\Money::of($d['value'], $currency)->format($locale)]) }}"><x-ui.icon name="minus" :size="15" /></button>
                                            <input type="text" inputmode="numeric" x-model.number="c['{{ $d['key'] }}']" aria-label="{{ $t('how_many', ['value' => \App\Support\Money\Money::of($d['value'], $currency)->format($locale)]) }}" class="h-10 w-10 border-x border-line-control bg-surface text-center text-[16px] font-extrabold tabular-nums focus:outline-none">
                                            <button type="button" x-on:click="step('{{ $d['key'] }}', 1)" class="ng-press flex size-10 items-center justify-center rounded-r-sm hover:bg-surface-sunken" aria-label="{{ $t('more', ['value' => \App\Support\Money\Money::of($d['value'], $currency)->format($locale)]) }}"><x-ui.icon name="plus" :size="15" /></button>
                                        </div>
                                        <span class="ms-auto hidden text-right text-[13px] font-bold whitespace-nowrap tabular-nums @min-[20rem]:inline" x-bind:class="(parseInt(c['{{ $d['key'] }}'], 10) || 0) > 0 ? '' : 'text-ink-muted'" x-text="(parseInt(c['{{ $d['key'] }}'], 10) || 0) > 0 ? money.format((parseInt(c['{{ $d['key'] }}'], 10) || 0) * {{ $d['value'] }} / {{ 10 ** \App\Support\Money\Money::zero($currency)->currency->minorDigits }}) : '—'"></span>
                                    </li>
                                @endforeach
                            </ul>
                        </fieldset>
                    @endforeach
                    </div>
                </div>
                <div x-show="total" x-cloak class="grid max-w-sm gap-2 p-4">
                    <label class="grid gap-1.5">
                        <span class="text-[14px] font-bold">{{ $t('typed_label') }}</span>
                        <input type="text" inputmode="decimal" x-model="typed" autocomplete="off" class="{{ $field }} h-13 text-[22px] font-extrabold tabular-nums">
                    </label>
                    @if ($denominations !== [])
                        <p class="text-[13px] text-ink-muted">{{ $t('typed_hint') }}</p>
                    @endif
                </div>
            </section>

            <aside class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-4.5 lg:sticky lg:top-20">
                <p class="text-[14px] font-bold text-ink-muted">{{ $t('you_counted') }}</p>
                <p class="text-[38px] leading-none font-extrabold tabular-nums ng-condensed" x-text="shown()" aria-live="polite"></p>
                <p class="text-[13px] leading-snug text-ink-muted">{{ $t('counted_hint') }}</p>
                @if ($error !== '')
                    <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $error }}</p>
                @endif
                <button type="button" x-on:click="total ? $wire.reveal(null, String(typed ?? '')) : $wire.reveal(clean(), null)" wire:loading.attr="disabled" wire:target="reveal" class="{{ $primary }}">{{ $t('done_counting') }}</button>
                <button type="button" wire:click="backToDay" class="ng-press h-10 rounded-sm text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $t('back_drawer') }}</button>
            </aside>
        </div>
    @else
        {{-- Comparer, ranger et fermer. --}}
        @php
            $gapTone = $gap->isZero() ? 'success' : ($gapBig ? 'danger' : 'warning');
            $needWhy = $gapBig && $gapWhy === '';
            $leftShown = $leave === 'other' ? $leaveText : $leave;
        @endphp
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="grid min-w-0 grid-cols-1 gap-5">
                <section class="grid grid-cols-1 gap-4 rounded-md border border-line bg-surface p-4.5" aria-label="{{ $t('step_compare') }}">
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <div class="rounded-sm bg-surface-sunken p-3.5">
                            <p class="text-[13px] font-bold text-ink-muted">{{ $t('counted') }}</p>
                            <p class="mt-1 text-[26px] leading-none font-extrabold tabular-nums ng-condensed">{{ $counted->format($locale) }}</p>
                        </div>
                        <div class="rounded-sm bg-surface-sunken p-3.5">
                            <p class="text-[13px] font-bold text-ink-muted">{{ $t('expected') }}</p>
                            <p class="mt-1 text-[26px] leading-none font-extrabold tabular-nums ng-condensed">{{ $expected->format($locale) }}</p>
                        </div>
                        <div @class(['rounded-sm border p-3.5', 'border-success/30 bg-success-soft text-success' => $gapTone === 'success', 'border-danger/40 bg-danger-soft text-danger' => $gapTone === 'danger', 'border-warning/40 bg-warning-soft text-warning' => $gapTone === 'warning'])>
                            <p class="text-[13px] font-bold">{{ $t('gap') }}</p>
                            <p class="mt-1 text-[26px] leading-none font-extrabold tabular-nums ng-condensed">{{ \App\Modules\Sales\Queries\CashReport::signed($gap, $locale) }}</p>
                        </div>
                    </div>
                    <p class="text-[13px] text-ink-muted tabular-nums">{{ $t('formula', ['float' => $summary->float->format($locale), 'in' => $summary->cashIn->format($locale), 'back' => $summary->cashBack->format($locale), 'outs' => $summary->outs->format($locale)]) }}</p>
                    <p @class(['text-[15px] font-bold', 'text-success' => $gapTone === 'success', 'text-danger' => $gapTone === 'danger', 'text-warning' => $gapTone === 'warning'])>
                        {{ $gap->isZero() ? $t('gap_zero') : ($gapBig ? ($gap->isNegative() ? $t('gap_missing') : $t('gap_extra')) : $t('gap_small', ['tolerance' => $tolerance->format($locale)])) }}
                    </p>
                    @unless ($gap->isZero())
                        <fieldset>
                            <legend class="{{ $label }}">{{ $t('why_title') }} @if ($gapBig)<span class="font-medium text-ink-muted">{{ $t('why_required', ['tolerance' => $tolerance->format($locale)]) }}</span>@endif</legend>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($reasons as $why)
                                    <button type="button" wire:key="why-{{ $why->value }}" wire:click="pickWhy('{{ $why->value }}')" aria-pressed="{{ $gapWhy === $why->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $gapWhy === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                                @endforeach
                            </div>
                            <label class="mt-2.5 grid gap-1.5">
                                <span class="text-[13px] font-bold">{{ $t('why_note') }}</span>
                                <input type="text" wire:model="gapNote" maxlength="300" autocomplete="off" class="{{ $field }}">
                            </label>
                        </fieldset>
                    @endunless
                </section>

                <section class="grid grid-cols-1 gap-4 rounded-md border border-line bg-surface p-4.5" aria-labelledby="store-title">
                    <h2 id="store-title" class="text-[18px] font-extrabold">{{ $t('store_title') }}</h2>
                    <fieldset>
                        <legend class="{{ $label }}">{{ $t('leave_label') }}</legend>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach ($leaveChoices as $choice)
                                <button type="button" wire:key="leave-{{ $choice['value'] }}" wire:click="pickLeave('{{ $choice['value'] }}')" aria-pressed="{{ $leave === $choice['value'] ? 'true' : 'false' }}" class="{{ $chip }} {{ $leave === $choice['value'] ? $on : $off }}">{{ $choice['label'] }}</button>
                            @endforeach
                            <button type="button" wire:click="pickLeave('other')" aria-pressed="{{ $leave === 'other' ? 'true' : 'false' }}" class="{{ $chip }} {{ $leave === 'other' ? $on : $off }}">{{ $t('leave_other') }}</button>
                            @if ($leave === 'other')
                                <label class="w-36">
                                    <span class="sr-only">{{ $t('leave_label') }}</span>
                                    <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="leaveText" autocomplete="off" class="{{ $field }} h-10 font-bold tabular-nums">
                                </label>
                            @endif
                        </div>
                    </fieldset>
                    @if ($handed->isPositive())
                        <div class="flex flex-wrap items-center gap-2 text-[15px]">
                            @if ($managers !== [])
                                <span>{!! $t('hand_to_before', ['amount' => '<b class="whitespace-nowrap">'.e($handed->format($locale)).'</b>']) !!}</span>
                                <label>
                                    <span class="sr-only">{{ $t('hand_to_label') }}</span>
                                    <select wire:model.live="handedTo" class="h-10 rounded-sm border border-line-control bg-surface px-2.5 text-[15px] font-bold focus:border-ink focus:outline-none">
                                        @foreach ($managers as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <span>{{ $t('hand_to_after') }}</span>
                            @else
                                <span>{!! $t('hand_safe', ['amount' => '<b class="whitespace-nowrap">'.e($handed->format($locale)).'</b>']) !!}</span>
                            @endif
                        </div>
                        <p class="-mt-2 text-[13px] text-ink-muted">{{ $t('hand_note') }}</p>
                    @endif
                    @php
                        $toCheck = array_values(array_filter($others, fn (array $o): bool => $o['amount']->isPositive()));
                    @endphp
                    @if ($toCheck !== [])
                        <fieldset>
                            <legend class="{{ $label }}">{{ $t('check_title') }}</legend>
                            <div class="grid gap-2">
                                @foreach ($toCheck as $other)
                                    @php $isOn = in_array($other['method'], $checked, true); @endphp
                                    <button type="button" role="checkbox" aria-checked="{{ $isOn ? 'true' : 'false' }}" wire:key="chk-{{ $other['method'] }}" wire:click="toggleChecked('{{ $other['method'] }}')"
                                            @class(['ng-press flex items-start gap-3 rounded-sm border-2 p-3 text-left', 'border-ink bg-success-soft' => $isOn, 'border-line bg-surface hover:border-line-control' => ! $isOn])>
                                        <span @class(['mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-[6px] border-2 border-ink', 'bg-ink text-ink-inverse' => $isOn])>@if ($isOn)<x-ui.icon name="check" :size="14" :stroke="3" />@endif</span>
                                        <span class="min-w-0">
                                            <span class="block text-[15px] font-bold">{{ $other['label'] }} · {{ $other['amount']->format($locale) }}</span>
                                            <span class="block text-[13px] text-ink-muted">{{ trans_choice('sales::sales.drawer.tile_payments', $other['count'], ['count' => $other['count']]) }} · {{ $other['method'] === 'card' ? $t('check_card') : $t('check_phone') }}</span>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <fieldset>
                        <legend class="{{ $label }}">{{ $t('next_title') }}</legend>
                        <div role="group" class="grid grid-cols-1 gap-0.5 rounded-sm border border-line-control bg-surface p-0.5 text-[14px] font-bold sm:grid-cols-2">
                            <button type="button" wire:click="$set('handover', true)" aria-pressed="{{ $handover ? 'true' : 'false' }}" @class(['ng-press min-h-10 rounded-[5px] px-3 py-2', 'bg-ink text-ink-inverse' => $handover, 'hover:bg-surface-sunken' => ! $handover])>{{ $t('next_handover') }}</button>
                            <button type="button" wire:click="$set('handover', false)" aria-pressed="{{ $handover ? 'false' : 'true' }}" @class(['ng-press min-h-10 rounded-[5px] px-3 py-2', 'bg-ink text-ink-inverse' => ! $handover, 'hover:bg-surface-sunken' => $handover])>{{ $t('next_end') }}</button>
                        </div>
                        <p class="mt-2 text-[13px] text-ink-muted">{{ $handover ? $t('next_handover_hint', ['amount' => $leftShown !== '' && is_numeric($leftShown) && $leave !== 'other' ? \App\Support\Money\Money::of((int) $leftShown, $currency)->format($locale) : '…']) : $t('next_end_hint') }}</p>
                    </fieldset>
                </section>
            </div>

            <aside class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface p-4.5 lg:sticky lg:top-20">
                <dl class="grid gap-1.5 text-[15px] tabular-nums">
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted">{{ $t('counted') }}</dt><dd class="m-0 font-bold">{{ $counted->format($locale) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted">{{ $t('leave_short') }}</dt><dd class="m-0 font-bold">{{ $counted->minus($handed)->format($locale) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-line pt-1.5"><dt class="text-ink-muted">{{ $t('hand_short') }}</dt><dd class="m-0 font-extrabold">{{ $handed->format($locale) }}</dd></div>
                </dl>
                @if ($error !== '')
                    <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $error }}</p>
                @endif
                @if ($needWhy)
                    <p class="text-[13px] font-bold text-danger">{{ $t('pick_why') }}</p>
                @endif
                <button type="button" wire:click="close" wire:loading.attr="disabled" wire:target="close" @disabled($needWhy) class="{{ $primary }}"><x-ui.icon name="lock" :size="19" />{{ $t('close_button') }}</button>
                <button type="button" wire:click="recount" class="ng-press h-10 rounded-sm text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $t('recount') }}</button>
            </aside>
        </div>
    @endif

    @if ($manager && in_array($mode, ['open', 'closed'], true) && $step === 'day')
        {{-- Pour le gérant : toutes les caisses de la salle aujourd'hui, la sienne comprise. --}}
        <section class="min-w-0 overflow-hidden rounded-md border border-line bg-surface" aria-labelledby="tills-title">
            <h2 id="tills-title" class="border-b border-line px-4 py-3 text-[16px] font-extrabold">{{ $t('tills_title') }}</h2>
            @if ($tills === [])
                <p class="px-4 py-6 text-[14px] text-ink-muted">{{ $t('tills_empty') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($tills as $i => $till)
                        <li wire:key="till-{{ $i }}" class="flex items-start gap-3 px-4 py-3">
                            <span @class(['mt-2 size-2.5 shrink-0 rounded-full', 'bg-success' => $till['open'], 'bg-line-control' => ! $till['open']]) aria-hidden="true"></span>
                            <div class="min-w-0 flex-1 sm:flex sm:items-center sm:gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="text-[15px] font-bold">{{ $till['who'] }}</p>
                                    <p class="text-[13px] leading-snug text-ink-muted">{{ $till['line'] }}</p>
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 sm:mt-0 sm:shrink-0">
                                    @if ($till['amount'] !== '')
                                        <span @class(['text-[15px] font-extrabold whitespace-nowrap tabular-nums', 'text-success' => $till['tone'] === 'success', 'text-warning' => $till['tone'] === 'warning', 'text-danger' => $till['tone'] === 'danger'])>{{ $till['amount'] }}</span>
                                    @endif
                                    @if ($till['report'] !== null)
                                        <button type="button" wire:click="$set('closingId', '{{ $till['report'] }}')" class="ng-press -ms-2 inline-flex h-9 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken sm:ms-0"><x-ui.icon name="file-text" :size="16" />{{ $t('till_report') }}</button>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
