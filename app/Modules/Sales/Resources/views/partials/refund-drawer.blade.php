{{-- Tiroir « Rembourser » : à droite sur ordinateur, en bas sur téléphone. On coche ce qui est rendu
     (quantité pour un produit, remis en stock ou abîmé), le motif, par où l'argent sort ; à l'accueil,
     le gérant tape son code. Le bouton dit combien sort. --}}
@php
    $d = $drawer;
    $why = $refundWhy;
    $ready = $d['any'] && $why !== '' && ($why !== 'other' || mb_strlen(trim($refundOther)) >= 5);
@endphp
<div wire:key="refund-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="refund-title" x-on:keydown.escape.window="$wire.closeRefund()">
    <form wire:submit="refund" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-[31rem] sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="refund-title" class="text-xl font-extrabold">{{ __('sales::sales.refund.title') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('sales::sales.refund.pick') }}@if ($d['discountPct'] > 0) {{ __('sales::sales.refund.discount_back', ['pct' => $d['discountPct']]) }}@endif</p>
            </div>
            <button type="button" wire:click="closeRefund" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('sales::sales.show.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            <ul class="grid gap-2.5">
                @foreach ($d['rows'] as $row)
                    @php
                        $line = $row['line'];
                    @endphp
                    <li wire:key="rf-{{ $line->id }}" @class(['grid gap-2 rounded-sm border-2 p-3', 'border-ink bg-warning-soft' => $row['on'], 'border-line bg-surface' => ! $row['on']])>
                        <div class="flex items-center gap-2.5">
                            <button type="button" role="checkbox" aria-checked="{{ $row['on'] ? 'true' : 'false' }}" wire:click="toggleLine({{ $line->id }})" aria-label="{{ __('sales::sales.refund.line_label', ['name' => $line->label]) }}"
                                    @class(['ng-press flex size-7 shrink-0 items-center justify-center rounded-[6px] border-2 border-ink', 'bg-ink text-ink-inverse' => $row['on'], 'bg-surface' => ! $row['on']])>
                                @if ($row['on'])<x-ui.icon name="check" :size="16" :stroke="3" />@endif
                            </button>
                            <span class="min-w-0 flex-1 text-[15px] font-bold">{{ $line->left() > 1 && ! $line->product ? $line->left().' × ' : '' }}{{ $line->label }}</span>
                            <span class="whitespace-nowrap text-[15px] font-extrabold tabular-nums">{{ $row['amount'] }}</span>
                        </div>
                        @if ($row['on'] && $line->product)
                            <div class="flex flex-wrap items-center gap-2.5 pl-[2.375rem]">
                                @if ($line->left() > 1)
                                    <div class="inline-flex items-center rounded-sm border border-line-control bg-surface">
                                        <button type="button" wire:click="lessLine({{ $line->id }})" @disabled($row['qty'] <= 1) class="ng-press flex size-9 items-center justify-center rounded-l-sm hover:bg-surface-sunken disabled:opacity-40" aria-label="{{ __('sales::sales.refund.less') }}"><x-ui.icon name="minus" :size="14" /></button>
                                        <span class="min-w-12 text-center text-[14px] font-extrabold tabular-nums">{{ __('sales::sales.refund.qty_of', ['qty' => $row['qty'], 'left' => $line->left()]) }}</span>
                                        <button type="button" wire:click="moreLine({{ $line->id }})" @disabled($row['qty'] >= $line->left()) class="ng-press flex size-9 items-center justify-center rounded-r-sm hover:bg-surface-sunken disabled:opacity-40" aria-label="{{ __('sales::sales.refund.more') }}"><x-ui.icon name="plus" :size="14" /></button>
                                    </div>
                                @endif
                                <button type="button" role="switch" aria-checked="{{ $row['restock'] ? 'true' : 'false' }}" wire:click="toggleStock({{ $line->id }})"
                                        class="ng-press inline-flex h-9 items-center gap-2 rounded-full py-1 pl-1 pr-2 text-[13px] font-semibold hover:bg-surface/60">
                                    <span aria-hidden="true" @class(['relative h-6 w-10 rounded-full transition-colors', 'bg-success' => $row['restock'], 'bg-line-control' => ! $row['restock']])>
                                        <span @class(['absolute top-1 size-4 rounded-full bg-surface shadow-float transition-[left]', 'left-5' => $row['restock'], 'left-1' => ! $row['restock']])></span>
                                    </span>
                                    {{ $row['restock'] ? __('sales::sales.refund.restock') : __('sales::sales.refund.damaged') }}
                                </button>
                            </div>
                        @elseif ($row['on'] && $row['note'] !== '')
                            <p class="pl-[2.375rem] text-[13px] leading-snug text-ink-muted">{{ $row['note'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            <fieldset>
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ __('sales::sales.refund.why') }}</legend>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($d['reasons'] as $reason)
                        <button type="button" wire:click="pickWhy('{{ $reason->value }}')" aria-pressed="{{ $why === $reason->value ? 'true' : 'false' }}" class="ng-press inline-flex min-h-10 items-center rounded-sm border px-3 py-1.5 text-sm font-bold {{ $why === $reason->value ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink' }}">{{ $reason->label() }}</button>
                    @endforeach
                </div>
                @if ($why === 'other')
                    <div class="mt-2.5">
                        <x-ui.input name="refundOther" wire:model.live.debounce.300ms="refundOther" :label="__('sales::sales.refund.other_label')" />
                    </div>
                @endif
            </fieldset>

            @if ($d['out']->isPositive())
                <fieldset>
                    <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ __('sales::sales.refund.money_out') }}</legend>
                    <div role="group" class="grid grid-cols-2 gap-1 rounded-sm bg-surface-sunken p-1 sm:grid-cols-4">
                        @foreach ($refundMethods as $m)
                            <button type="button" wire:click="pickRefundMethod('{{ $m->value }}')" aria-pressed="{{ $refundMethod === $m->value ? 'true' : 'false' }}"
                                    @class(['ng-press h-10 rounded-[6px] px-2 text-[14px] font-bold', 'bg-surface shadow-float' => $refundMethod === $m->value, 'text-ink-muted hover:text-ink' => $refundMethod !== $m->value])>{{ $m->label() }}</button>
                        @endforeach
                    </div>
                    <p class="mt-2 text-[13px] text-ink-muted">
                        {{ $d['methodHint'] === 'cash' ? __('sales::sales.refund.hint_cash', ['amount' => $d['out']->format($locale)]) : __('sales::sales.refund.hint_other', ['amount' => $d['out']->format($locale)]) }}
                    </p>
                    @if ($d['methodHint'] === 'other')
                        <div class="mt-2.5">
                            <x-ui.input name="refundReference" wire:model="refundReference" :label="__('sales::sales.refund.reference')" />
                        </div>
                    @endif
                </fieldset>
            @elseif ($d['any'])
                <p class="rounded-sm bg-surface-sunken px-3 py-2.5 text-[13px] leading-snug">{{ __('sales::sales.refund.nothing_out', ['amount' => $d['value']->format($locale)]) }}</p>
            @endif

            @if ($d['needsCode'])
                <div class="grid gap-2 rounded-sm border border-line p-3">
                    @if ($d['approvers'] === [])
                        <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="key-round" :size="16" class="mt-0.5 shrink-0 text-ink-muted" /><span class="min-w-0">{{ __('sales::sales.refund.no_manager') }}</span></p>
                    @else
                        <p class="flex items-center gap-2 text-[14px] font-extrabold"><x-ui.icon name="key-round" :size="16" />{{ __('sales::sales.refund.manager_title') }}</p>
                        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9rem]">
                            <label class="sr-only" for="f-rf-approver">{{ __('sales::sales.desk.change.manager_pick') }}</label>
                            <select id="f-rf-approver" wire:model="approverId" class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                                <option value="">{{ __('sales::sales.desk.change.manager_pick') }}</option>
                                @foreach ($d['approvers'] as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <label class="sr-only" for="f-rf-pin">{{ __('sales::sales.desk.change.pin') }}</label>
                            <input id="f-rf-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" wire:model="approverPin" placeholder="{{ __('sales::sales.desk.change.pin') }}"
                                   class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-center text-[17px] tracking-[0.3em] placeholder:text-[14px] placeholder:tracking-normal focus:border-ink focus:outline-none">
                        </div>
                        <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.disc.pin_hint') }}</p>
                    @endif
                    @if ($approvalError !== '')
                        <p role="alert" class="text-[13px] font-bold text-danger">{{ $approvalError }}</p>
                    @endif
                </div>
            @else
                <p class="flex items-start gap-2 text-[13px] text-ink-muted"><x-ui.icon name="shield" :size="16" class="mt-px shrink-0" /><span>{{ __('sales::sales.refund.manager_free') }}</span></p>
            @endif

            @if ($error !== '')
                <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $error }}</p>
            @endif
        </div>

        <div class="border-t border-line px-5 py-4">
            <button type="submit" wire:loading.attr="disabled" wire:target="refund" @disabled(! $ready || ($d['needsCode'] && $d['approvers'] === []))
                    class="ng-press h-[3.25rem] w-full rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:bg-line disabled:text-ink-muted">
                {{ $d['out']->isPositive() ? __('sales::sales.refund.submit', ['amount' => $d['out']->format($locale)]) : __('sales::sales.refund.submit_return') }}
            </button>
        </div>
    </form>
</div>
