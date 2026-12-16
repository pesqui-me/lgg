@php
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base';
@endphp
<div class="grid max-w-3xl gap-6">
    <div>
        <a href="{{ route('sales.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('sales::sales.list.title') }}</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('sales::sales.show.title', ['reference' => $saleRef]) }}</h1>
            <x-ui.badge :tone="$status->tone()">{{ $status->label() }}</x-ui.badge>
        </div>
        <p class="mt-1 text-ink-muted">{{ $at->locale($locale)->isoFormat('LL, HH:mm') }} · {{ $branch?->name }}</p>
    </div>

    <x-ui.card :title="__('sales::sales.desk.client')">
        @if ($client)
            <a href="{{ route('clients.show', $client->publicId) }}" wire:navigate class="font-semibold text-brand-ink hover:underline">{{ $client->name }}</a>
            <span class="ml-1 font-mono text-sm text-ink-muted">{{ $client->code }}</span>
        @else
            <span class="font-semibold">{{ __('sales::sales.walk_in.name') }}</span>
        @endif
        @if ($broughtBy !== '')
            <span class="text-sm text-ink-muted">· {{ __('sales::sales.show.brought_by', ['name' => $broughtBy]) }}</span>
        @endif
    </x-ui.card>

    <x-ui.card :title="__('sales::sales.show.items')" flush>
        <ul class="divide-y divide-line">
            @foreach ($sale->lines as $line)
                <li class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3 sm:px-6">
                    <span>
                        <span class="font-semibold">{{ $line->label }}</span>
                        @if ($line->isProduct())
                            <span class="block text-sm text-ink-muted">{{ __('sales::sales.show.qty_unit', ['qty' => $line->quantity, 'price' => $line->unitPrice($sale->currency)->format($locale)]) }}</span>
                        @endif
                        @if ($line->starts_on)
                            <span class="block text-sm text-ink-muted">{{ __('sales::sales.show.starts', ['date' => $line->starts_on->locale($locale)->isoFormat('LL')]) }}</span>
                        @endif
                        @if ($line->price_label !== null && $line->listPrice($sale->currency) !== null)
                            <span class="block text-sm font-semibold text-brand-ink">{{ __($line->isRegistrationFee() ? 'sales::sales.show.fee_rate' : 'sales::sales.show.rate', ['label' => $line->price_label, 'price' => $line->listPrice($sale->currency)->format($locale)]) }}</span>
                        @endif
                    </span>
                    <span class="tabular-nums">{{ $line->total($sale->currency)->format($locale) }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-line px-4 py-3 text-[15px] sm:px-6">
            @if ($sale->discount_minor > 0)
                <dt class="text-ink-muted">{{ $sale->planChange === null && $sale->total_minor === 0 ? __('sales::sales.desk.gift_line') : __('sales::sales.desk.discount') }} <span class="text-sm">({{ $sale->discount_reason }}@if ($discountBy !== '') · {{ __('sales::sales.show.discount_by', ['name' => $discountBy]) }}@endif)</span></dt><dd class="text-right whitespace-nowrap tabular-nums">− {{ $sale->discount()->format($locale) }}</dd>
            @endif
            @if ($sale->planChange)
                <dt class="text-ink-muted">{{ trans_choice('sales::sales.desk.change.ticket_line', $sale->planChange->credit_days, ['count' => $sale->planChange->credit_days, 'old' => $sale->planChange->offer_name]) }} <span class="block text-sm">{{ __('sales::sales.desk.change.formula', ['paid' => $sale->planChange->paid($sale->currency)->format($locale), 'days' => $sale->planChange->paid_days, 'count' => $sale->planChange->credit_days]) }}</span></dt><dd class="text-right whitespace-nowrap tabular-nums text-success">− {{ $sale->credit()->format($locale) }}</dd>
            @endif
            <dt class="font-bold">{{ __('sales::sales.desk.total') }}</dt><dd class="text-right font-bold whitespace-nowrap tabular-nums">{{ $sale->total()->format($locale) }}</dd>
        </dl>
        @if ($approver !== '')
            <p class="flex items-center gap-1.5 border-t border-line px-4 py-2.5 text-sm text-ink-muted sm:px-6"><x-ui.icon name="key-round" :size="14" />{{ __('sales::sales.desk.change.confirmed_by', ['name' => $approver]) }}</p>
        @endif
    </x-ui.card>

    <x-ui.card :title="__('sales::sales.desk.payments')" flush>
        <ul class="divide-y divide-line">
            @foreach ($sale->payments as $p)
                <li class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-3 sm:px-6">
                    <span>
                        <span class="font-medium">{{ $p->amount_minor < 0 ? __('sales::sales.show.refund_line') : $p->method->label() }}</span>
                        <span class="text-sm text-ink-muted">· {{ $p->created_at->setTimezone($tz)->locale($locale)->isoFormat('L HH:mm') }}@if ($p->reference) · {{ $p->reference }}@endif</span>
                    </span>
                    <span @class(['tabular-nums', 'text-danger' => $p->amount_minor < 0])>{{ $p->amount()->format($locale) }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-line px-4 py-3 text-[15px] sm:px-6">
            <dt class="text-ink-muted">{{ __('sales::sales.desk.paid') }}</dt><dd class="text-right whitespace-nowrap tabular-nums">{{ $sale->paid()->format($locale) }}</dd>
            @if ($sale->refunded_at === null)
                <dt class="font-semibold">{{ __('sales::sales.desk.rest') }}</dt><dd class="text-right font-semibold whitespace-nowrap tabular-nums">{{ $sale->balance()->format($locale) }}</dd>
            @endif
        </dl>

        @if ($canPay && $sale->refunded_at === null && $sale->balance()->isPositive())
            <form wire:submit="pay" class="grid gap-3 border-t border-line bg-surface-sunken px-4 py-4 sm:grid-cols-[10rem_9rem_minmax(0,1fr)_auto] sm:items-end sm:px-6">
                <div class="grid gap-1.5">
                    <label for="f-method" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.method') }}</label>
                    <select id="f-method" wire:model="method" class="{{ $field }}">
                        @foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach
                    </select>
                </div>
                <x-ui.input name="amount" inputmode="decimal" wire:model="amount" :label="__('sales::sales.desk.amount')" />
                <x-ui.input name="reference" wire:model="reference" :label="__('sales::sales.desk.reference')" />
                <x-ui.button type="submit" variant="secondary">{{ __('sales::sales.show.collect') }}</x-ui.button>
            </form>
        @endif
    </x-ui.card>

    @if ($sale->refunded_at !== null)
        <x-ui.alert tone="warning">{{ __('sales::sales.show.refunded', ['date' => $sale->refunded_at->setTimezone($tz)->locale($locale)->isoFormat('LL'), 'reason' => $sale->refund_reason]) }}</x-ui.alert>
    @endif

    @if ($error !== '')
        <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
    @endif

    {{-- Le reçu : imprimer (original, puis duplicata), WhatsApp, e-mail ; ce qui en a déjà été fait. --}}
    <div class="flex flex-wrap items-center gap-2.5"
         x-data="{ printed: {{ $sale->prints->isNotEmpty() ? 'true' : 'false' }}, print(url) { let f = document.getElementById('ng-print-frame'); if (! f) { f = document.createElement('iframe'); f.id = 'ng-print-frame'; f.title = 'print'; f.setAttribute('aria-hidden', 'true'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0'; document.body.appendChild(f); } f.src = url; this.printed = true; } }">
        <button type="button" x-on:click="print('{{ $printUrl }}')" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-ink px-4 text-[15px] font-bold text-ink-inverse">
            <x-ui.icon name="printer" :size="17" /><span x-text="printed ? @js(__('sales::sales.receipt.reprint')) : @js(__('sales::sales.receipt.print_receipt'))">{{ $sale->prints->isNotEmpty() ? __('sales::sales.receipt.reprint') : __('sales::sales.receipt.print_receipt') }}</span>
        </button>
        <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink"><x-ui.icon name="message-circle" :size="17" />{{ __('sales::sales.receipt.whatsapp_button') }}</a>
        @if ($emailTo !== null && $canPay)
            <button type="button" wire:click="emailReceipt" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink"><x-ui.icon name="mail" :size="17" />{{ $sale->receipt_emailed_at !== null || $emailedTo !== '' ? __('sales::sales.receipt.email_again') : __('sales::sales.receipt.email_button') }}</button>
        @endif
        <a href="{{ route('sales.receipt', $sale->public_id) }}" target="_blank" class="inline-flex h-11 items-center px-2 text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.receipt.open') }}</a>
        @if ($canRefund && $sale->refunded_at === null && ! $refunding)
            <button type="button" wire:click="$set('refunding', true)" class="text-sm font-medium text-danger hover:underline">{{ __('sales::sales.show.refund') }}</button>
        @endif
    </div>

    @php
        $receiptFacts = array_filter([
            $emailedTo !== '' ? __('sales::sales.receipt.mail_queued', ['email' => $emailedTo]) : null,
            $emailedTo === '' && $sale->receipt_emailed_at !== null ? __('sales::sales.receipt.mailed_on', ['date' => $sale->receipt_emailed_at->setTimezone($tz)->locale($locale)->isoFormat('D MMM, HH:mm')]) : null,
            $sale->prints->isNotEmpty() ? trans_choice('sales::sales.receipt.printed_times', $sale->prints->count(), ['count' => $sale->prints->count(), 'date' => $sale->prints->last()->created_at->setTimezone($tz)->locale($locale)->isoFormat('D MMM, HH:mm')]) : null,
        ]);
    @endphp
    @if ($receiptFacts !== [])
        <p class="-mt-3 flex flex-wrap items-center gap-x-2 text-[13px] text-ink-muted"><x-ui.icon name="receipt" :size="15" class="shrink-0" />{{ implode(' · ', $receiptFacts) }}</p>
    @endif

    @if ($refunding)
        <x-ui.card :title="__('sales::sales.show.refund')">
            <p class="mb-4 text-sm text-ink-muted">{{ __('sales::sales.show.refund_hint', ['amount' => $sale->paid()->format($locale)]) }}</p>
            <form wire:submit="refund" class="grid gap-3 sm:grid-cols-[10rem_minmax(0,1fr)] sm:items-end">
                <div class="grid gap-1.5">
                    <label for="f-refund-method" class="text-[13px] font-semibold tracking-wide">{{ __('sales::sales.desk.method') }}</label>
                    <select id="f-refund-method" wire:model="refundMethod" class="{{ $field }}">
                        @foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach
                    </select>
                </div>
                <x-ui.input name="refundReason" wire:model="refundReason" :label="__('sales::sales.show.refund_reason')" />
                <div class="flex gap-2 sm:col-span-2">
                    <x-ui.button type="submit" variant="danger">{{ __('sales::sales.show.confirm_refund') }}</x-ui.button>
                    <x-ui.button variant="ghost" wire:click="$set('refunding', false)">{{ __('sales::sales.show.close') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif
</div>
