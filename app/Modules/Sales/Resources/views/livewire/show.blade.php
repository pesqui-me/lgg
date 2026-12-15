{{-- La vente : à gauche ce qui a été vendu, payé, rendu, puis l'historique ; à droite ce qu'on peut en faire
     (rembourser, annuler dans les 15 minutes, facture, reçu). Le remboursement et la facture s'ouvrent dans un tiroir. --}}
@php
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base';
    $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $ghost = 'ng-press inline-flex h-12 w-full items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink';
    $money = fn (int $minor): string => \App\Support\Money\Money::of($minor, $sale->currency)->format($locale);
    $initials = $client ? collect(preg_split('/\s+/u', trim($client->name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') : '';
    $lastCash = $sale->payments->filter(fn ($p) => $p->amount_minor > 0 && $p->method === \App\Modules\Sales\Enums\PaymentMethod::Cash)->keys()->last();
    $cancelledSale = $status === \App\Modules\Sales\Enums\SaleStatus::Cancelled;
    $base = (int) $sale->lines->reject(fn ($l) => $l->isRegistrationFee())->sum('total_minor');
    $pct = $sale->discount_minor > 0 && $base > 0 ? intdiv($sale->discount_minor * 200 + $base, $base * 2) : 0;
    $receiptFacts = array_filter([
        $emailedTo !== '' ? __('sales::sales.receipt.mail_queued', ['email' => $emailedTo]) : null,
        $emailedTo === '' && $sale->receipt_emailed_at !== null ? __('sales::sales.receipt.mailed_on', ['date' => $sale->receipt_emailed_at->setTimezone($tz)->locale($locale)->isoFormat('D MMM, HH:mm')]) : null,
        $sale->prints->isNotEmpty() ? trans_choice('sales::sales.receipt.printed_times', $sale->prints->count(), ['count' => $sale->prints->count(), 'date' => $sale->prints->last()->created_at->setTimezone($tz)->locale($locale)->isoFormat('D MMM, HH:mm')]) : null,
    ]);
@endphp
<div class="grid gap-5">
    <header>
        <a href="{{ route('sales.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('sales::sales.list.title') }}</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('sales::sales.show.title', ['reference' => $saleRef]) }}</h1>
            <x-ui.badge :tone="$status->tone()">{{ $status->label() }}</x-ui.badge>
        </div>
        <p class="mt-1 text-ink-muted">
            {{ ucfirst($at->locale($locale)->isoFormat('dddd D MMMM, LT')) }}@if ($seller !== '') · {{ $sale->tab_id !== null ? __('sales::sales.tab.show_by', ['name' => $seller]) : __('sales::sales.show.sold_by', ['name' => $seller]) }}@endif · {{ $branch?->name }}
        </p>
    </header>

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <section class="grid min-w-0 gap-4">
            @if ($done)
                @php
                    $what = $done->lines->map(fn ($l) => ($l->quantity > 1 ? $l->quantity.' × ' : '').($doneLabels[$l->sale_line_id] ?? ''))->implode(', ');
                    $how = $done->method !== null ? \App\Modules\Sales\Queries\SaleHistory::by($done->method) : __('sales::sales.history.as_paid');
                @endphp
                <div role="status" wire:key="done-{{ $done->public_id }}" class="flex items-start gap-3 rounded-md border border-success/30 bg-success-soft px-4 py-3.5 text-success">
                    <x-ui.icon name="check" :size="22" class="mt-0.5 shrink-0" />
                    <div class="min-w-0">
                        <p class="text-base font-extrabold">
                            @if ($done->isCancel())
                                {{ __('sales::sales.refund.done_cancel') }}
                            @elseif ($done->amount_minor > 0)
                                {{ __('sales::sales.refund.done_title', ['amount' => $done->amount()->format($locale), 'method' => $how]) }}
                            @else
                                {{ __('sales::sales.refund.done_return') }}
                            @endif
                        </p>
                        <p class="mt-0.5 text-sm text-ink">
                            @if ($done->isCancel() && $done->amount_minor > 0)
                                {{ __('sales::sales.refund.done_cancel_text', ['amount' => $done->amount()->format($locale), 'method' => $how]) }}
                            @elseif (! $done->isCancel())
                                {{ $what }}.
                            @endif
                            {{ __('sales::sales.history.reason', ['reason' => $done->reasonText()]) }}
                        </p>
                    </div>
                </div>
            @endif

            @if ($doneInvoiceDoc)
                @php
                    $docRef = $doneInvoiceDoc->reference($branchCode);
                    $cancelledRef = $doneInvoiceDoc->isCredit() ? $sale->invoices->firstWhere('id', $doneInvoiceDoc->cancels_id)?->reference($branchCode) : null;
                @endphp
                <div role="status" wire:key="invoice-done-{{ $doneInvoiceDoc->public_id }}" class="flex items-start gap-3 rounded-md border border-success/30 bg-success-soft px-4 py-3.5 text-success">
                    <x-ui.icon :name="$doneInvoiceDoc->isCredit() ? 'file-x' : 'file-text'" :size="22" class="mt-0.5 shrink-0" />
                    <div class="min-w-0">
                        <p class="text-base font-extrabold">{{ __($doneInvoiceDoc->isCredit() ? 'sales::sales.invoice.done_credit' : 'sales::sales.invoice.done_invoice', ['reference' => $docRef]) }}</p>
                        <p class="mt-0.5 text-sm text-ink">
                            @if ($doneInvoiceDoc->isCredit())
                                {{ __('sales::sales.invoice.done_credit_text', ['invoice' => (string) $cancelledRef]) }}
                            @else
                                {{ $doneInvoiceDoc->customer_email !== null ? __('sales::sales.invoice.done_sent', ['email' => $doneInvoiceDoc->customer_email]) : __('sales::sales.invoice.done_no_email') }}
                                {{ __('sales::sales.invoice.done_frozen') }}
                            @endif
                            <a href="{{ route('sales.invoice', $doneInvoiceDoc->public_id) }}" target="_blank" class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.invoice.open_short') }}</a>
                        </p>
                    </div>
                </div>
            @endif

            @if ($sale->refunded_at !== null && $sale->refunds->isEmpty())
                <x-ui.alert tone="warning">{{ __('sales::sales.show.refunded', ['date' => $sale->refunded_at->setTimezone($tz)->locale($locale)->isoFormat('LL'), 'reason' => $sale->refund_reason]) }}</x-ui.alert>
            @endif

            @if ($error !== '' && ! $refunding)
                <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
            @endif

            <div class="overflow-hidden rounded-md border border-line bg-surface">
                <div class="flex items-center gap-3 border-b border-line px-4 py-3.5 sm:px-5">
                    @if ($client)
                        <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-ink text-[15px] font-extrabold text-ink-inverse">{{ $initials }}</span>
                        <div class="min-w-0">
                            <a href="{{ route('clients.show', $client->publicId) }}" wire:navigate class="font-extrabold hover:underline">{{ $client->name }}</a>
                            <p class="text-[13px] text-ink-muted"><span class="font-mono">{{ $client->code }}</span>@if ($broughtBy !== '') · {{ __('sales::sales.show.brought_by', ['name' => $broughtBy]) }}@endif</p>
                        </div>
                    @else
                        <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon name="user" :size="20" /></span>
                        <div class="min-w-0">
                            <p class="font-extrabold">{{ __('sales::sales.walk_in.name') }}</p>
                            @if ($broughtBy !== '')
                                <p class="text-[13px] text-ink-muted">{{ __('sales::sales.show.brought_by', ['name' => $broughtBy]) }}</p>
                            @endif
                        </div>
                    @endif
                    @if ($fromQuote)
                        {{-- La vente tirée d'un pro-forma (« Transformer en vente ») : le lien vers le pro-forma. --}}
                        <a href="{{ $fromQuote['url'] }}" class="ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-full border border-line-control px-3 py-1 text-[13px] font-bold hover:border-ink"><x-ui.icon name="file-text" :size="15" /><span class="whitespace-nowrap">{{ __('sales::sales.quote.show_from', ['reference' => $fromQuote['reference']]) }}</span></a>
                    @endif
                </div>

                <ul class="divide-y divide-line tabular-nums">
                    @foreach ($sale->lines as $line)
                        @php
                            $back = $returned[$line->id] ?? null;
                        @endphp
                        <li wire:key="line-{{ $line->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 sm:px-5">
                            <div class="min-w-0 flex-1">
                                <p @class(['font-bold', 'line-through decoration-ink-muted' => $back && $back['all'] && ! $cancelledSale])>{{ $line->label }}</p>
                                @if ($line->isProduct())
                                    <p class="text-[13px] text-ink-muted">{{ __('sales::sales.show.qty_unit', ['qty' => $line->quantity, 'price' => $line->unitPrice($sale->currency)->format($locale)]) }}</p>
                                @endif
                                @if ($line->starts_on)
                                    <p class="text-[13px] text-ink-muted">{{ __('sales::sales.show.starts', ['date' => $line->starts_on->locale($locale)->isoFormat('LL')]) }}</p>
                                @endif
                                @if ($line->price_label !== null && $line->listPrice($sale->currency) !== null)
                                    <p class="text-[13px] font-semibold text-brand-ink">{{ __($line->isRegistrationFee() ? 'sales::sales.show.fee_rate' : 'sales::sales.show.rate', ['label' => $line->price_label, 'price' => $line->listPrice($sale->currency)->format($locale)]) }}</p>
                                @endif
                            </div>
                            @if ($back && ! $cancelledSale)
                                <x-ui.badge tone="neutral">{{ $back['all'] ? __('sales::sales.show.line_refunded') : __('sales::sales.show.line_refunded_part', ['count' => $back['count'], 'qty' => $line->quantity]) }}</x-ui.badge>
                            @endif
                            <span class="whitespace-nowrap font-extrabold">{{ $line->total($sale->currency)->format($locale) }}</span>
                        </li>
                    @endforeach
                </ul>

                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 border-t border-line px-4 py-3 text-[15px] tabular-nums sm:px-5">
                    @if ($sale->discount_minor > 0)
                        @php
                            $giftSale = $sale->planChange === null && $sale->total_minor === 0;
                        @endphp
                        <dt class="text-ink-muted">{{ $giftSale ? __('sales::sales.desk.gift_line') : __('sales::sales.desk.discount_line', ['pct' => $pct]) }} <span class="text-sm">· {{ $sale->discount_reason }}@if ($discountBy !== '') · {{ __('sales::sales.show.discount_by', ['name' => $discountBy]) }}@endif</span></dt>
                        <dd class="text-right whitespace-nowrap text-success">− {{ $sale->discount()->format($locale) }}</dd>
                    @endif
                    @if ($sale->planChange)
                        <dt class="text-ink-muted">{{ trans_choice('sales::sales.desk.change.ticket_line', $sale->planChange->credit_days, ['count' => $sale->planChange->credit_days, 'old' => $sale->planChange->offer_name]) }} <span class="block text-sm">{{ __('sales::sales.desk.change.formula', ['paid' => $sale->planChange->paid($sale->currency)->format($locale), 'days' => $sale->planChange->paid_days, 'count' => $sale->planChange->credit_days]) }}</span></dt>
                        <dd class="text-right whitespace-nowrap text-success">− {{ $sale->credit()->format($locale) }}</dd>
                    @endif
                    <div class="col-span-2 mt-1 border-t border-line" aria-hidden="true"></div>
                    <dt class="pt-1 text-[17px] font-extrabold">{{ __('sales::sales.desk.total') }}</dt>
                    <dd class="pt-1 text-right text-[24px] font-extrabold leading-none whitespace-nowrap ng-condensed">{{ $sale->total()->format($locale) }}</dd>
                    @foreach ($sale->payments as $i => $p)
                        <dt @class(['text-ink-muted' => $p->amount_minor > 0, 'font-bold text-danger' => $p->amount_minor < 0])>
                            @if ($p->amount_minor < 0)
                                {{ $p->sale_refund_id !== null && $cancelledSale ? __('sales::sales.show.cancel_line') : __('sales::sales.show.refund_line') }} · {{ $p->method->label() }}
                            @elseif ($i === $lastCash && $sale->change_minor > 0)
                                {{ __('sales::sales.show.cash_change', ['received' => $money($p->amount_minor + $sale->change_minor), 'change' => $sale->change()->format($locale)]) }}
                            @else
                                {{ $p->method->label() }}@if ($p->reference) · {{ $p->reference }}@endif
                            @endif
                            <span class="text-[13px]">· {{ $p->created_at->setTimezone($tz)->locale($locale)->isoFormat($p->created_at->setTimezone($tz)->isSameDay($at) ? 'LT' : 'D MMM, LT') }}</span>
                        </dt>
                        <dd @class(['text-right whitespace-nowrap', 'font-bold text-danger' => $p->amount_minor < 0])>{{ $p->amount_minor < 0 ? '− '.$money(-$p->amount_minor) : $p->amount()->format($locale) }}</dd>
                    @endforeach
                    @if ($sale->refunded_at === null && $sale->balance()->isPositive())
                        <dt class="font-bold">{{ __('sales::sales.desk.rest') }}</dt><dd class="text-right font-bold whitespace-nowrap">{{ $sale->balance()->format($locale) }}</dd>
                    @endif
                </dl>
                @if ($approver !== '')
                    <p class="flex items-center gap-1.5 border-t border-line px-4 py-2.5 text-sm text-ink-muted sm:px-5"><x-ui.icon name="key-round" :size="14" />{{ __('sales::sales.desk.change.confirmed_by', ['name' => $approver]) }}</p>
                @endif

                @if ($canPay && $sale->refunded_at === null && $sale->balance()->isPositive())
                    <form wire:submit="pay" class="grid gap-3 border-t border-line bg-surface-sunken px-4 py-4 sm:grid-cols-[10rem_9rem_minmax(0,1fr)_auto] sm:items-end sm:px-5">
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
                @elseif ($tabUrl)
                    {{-- Sur l'ardoise : le client règle l'ardoise entière, en une ou plusieurs fois. --}}
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 border-t border-line bg-surface-sunken px-4 py-3 text-[14px] sm:px-5">
                        <x-ui.icon name="notebook-pen" :size="16" class="shrink-0" />
                        <span class="min-w-0">{{ $sale->refunded_at === null && $sale->balance()->isPositive() ? __('sales::sales.tab.show_open', ['name' => $client?->name ?? '']) : __('sales::sales.tab.show_settled', ['name' => $client?->name ?? '']) }}</span>
                        <a href="{{ $tabUrl }}" wire:navigate class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.tab.see_tab') }}</a>
                    </p>
                @endif
            </div>

            <section aria-labelledby="history-title" class="rounded-md border border-line bg-surface px-4 py-3.5 sm:px-5">
                <h2 id="history-title" class="mb-2.5 text-[15px] font-extrabold">{{ __('sales::sales.history.title') }}</h2>
                <ol class="grid gap-2.5">
                    @foreach ($history as $h)
                        <li class="grid grid-cols-[4.25rem_minmax(0,1fr)] gap-3 text-[14px]">
                            <span class="font-bold text-ink-muted tabular-nums">{{ $h['time'] }}</span>
                            <span class="flex min-w-0 items-start gap-2 leading-snug">
                                <x-ui.icon :name="$h['icon']" :size="15" @class(['mt-0.5 shrink-0', 'text-success' => $h['tone'] === 'success', 'text-danger' => $h['tone'] === 'danger', 'text-ink-muted' => $h['tone'] === 'neutral']) />
                                <span class="min-w-0">{{ $h['text'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </section>

        {{-- Ce qu'on peut faire de la vente. --}}
        <aside class="grid gap-2.5 rounded-md border border-line bg-surface p-4 lg:sticky lg:top-4"
               x-data="{ printed: {{ $sale->prints->isNotEmpty() ? 'true' : 'false' }}, print(url) { let f = document.getElementById('ng-print-frame'); if (! f) { f = document.createElement('iframe'); f.id = 'ng-print-frame'; f.title = 'print'; f.setAttribute('aria-hidden', 'true'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0'; document.body.appendChild(f); } f.src = url; this.printed = true; } }">
            @if ($refundable)
                <button type="button" wire:click="openRefund" class="ng-press inline-flex h-13 w-full items-center justify-center gap-2 rounded-sm bg-ink px-4 text-base font-extrabold text-ink-inverse">
                    <x-ui.icon name="undo-2" :size="18" />{{ __('sales::sales.refund.button') }}
                </button>
            @endif
            @if ($canCancel)
                @if (! $cancelling)
                    <button type="button" wire:click="openCancel" class="{{ $ghost }} text-danger">
                        <x-ui.icon name="x" :size="18" />{{ __('sales::sales.cancel.button') }}
                    </button>
                @else
                    <form wire:submit="cancel" class="grid gap-3 rounded-sm border-2 border-danger/40 bg-danger-soft/40 p-3" aria-labelledby="cancel-title">
                        <p id="cancel-title" class="text-[15px] font-extrabold">{{ __('sales::sales.cancel.title') }}</p>
                        <p class="text-[13px] leading-snug">{{ $sale->paid()->isPositive() ? __('sales::sales.cancel.explain', ['amount' => $sale->paid()->format($locale)]) : __('sales::sales.cancel.explain_free') }}</p>
                        <fieldset>
                            <legend class="mb-1.5 text-[13px] font-bold">{{ __('sales::sales.refund.why') }}</legend>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($cancelReasons as $why)
                                    <button type="button" wire:click="pickCancelWhy('{{ $why->value }}')" aria-pressed="{{ $cancelWhy === $why->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $cancelWhy === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                                @endforeach
                            </div>
                        </fieldset>
                        @if ($cancelWhy === 'other')
                            <x-ui.input name="cancelOther" wire:model="cancelOther" :label="__('sales::sales.refund.other_label')" />
                        @endif
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button type="submit" variant="danger" :disabled="$cancelWhy === ''">{{ __('sales::sales.cancel.confirm') }}</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="$set('cancelling', false)">{{ __('sales::sales.cancel.keep') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            @endif

            @if ($canInvoice)
                <button type="button" wire:click="openInvoice" class="{{ $ghost }}"><x-ui.icon name="file-text" :size="18" />{{ __('sales::sales.invoice.button') }}</button>
            @endif
            @if ($invoice)
                <div class="grid gap-1.5">
                    <a href="{{ route('sales.invoice', $invoice->public_id) }}" target="_blank" class="{{ $ghost }}"><x-ui.icon name="file-text" :size="18" />{{ __('sales::sales.invoice.open', ['reference' => $invoice->reference($branchCode)]) }}</a>
                    <p class="text-[13px] leading-snug text-ink-muted">
                        {{ __('sales::sales.invoice.for_customer', ['name' => $invoice->customer_name]) }}@if ($invoice->customer_email !== null) · @if ($invoiceSentTo !== ''){{ __('sales::sales.invoice.sent_again', ['email' => $invoiceSentTo]) }}@else<button type="button" wire:click="emailInvoice" class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.invoice.send_again') }}</button>@endif @endif
                    </p>
                    @if ($invoiceOutdated)
                        <p class="flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2 text-[13px] leading-snug"><x-ui.icon name="file-warning" :size="15" class="mt-px shrink-0" /><span>{{ $canRefund ? __('sales::sales.invoice.outdated') : __('sales::sales.invoice.outdated_ask') }}</span></p>
                    @endif
                    @if ($canRefund && ! $crediting)
                        <button type="button" wire:click="openCredit" class="inline-flex min-h-10 items-center gap-1.5 self-start text-[14px] font-bold text-danger hover:underline"><x-ui.icon name="file-x" :size="16" />{{ __('sales::sales.invoice.credit_button') }}</button>
                    @elseif ($canRefund)
                        <form wire:submit="creditInvoice" class="grid gap-3 rounded-sm border-2 border-danger/40 bg-danger-soft/40 p-3" aria-labelledby="credit-title">
                            <p id="credit-title" class="text-[15px] font-extrabold">{{ __('sales::sales.invoice.credit_title') }}</p>
                            <p class="text-[13px] leading-snug">{{ __('sales::sales.invoice.credit_explain') }}</p>
                            <x-ui.input name="creditWhy" wire:model.live.debounce.300ms="creditWhy" :label="__('sales::sales.invoice.credit_why')" maxlength="200" />
                            @if ($invoiceError !== '' && ! $invoicing)
                                <p role="alert" class="text-[13px] font-bold text-danger">{{ $invoiceError }}</p>
                            @endif
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button type="submit" variant="danger" :disabled="mb_strlen(trim($creditWhy)) < 3">{{ __('sales::sales.invoice.credit_confirm') }}</x-ui.button>
                                <x-ui.button variant="ghost" wire:click="$set('crediting', false)">{{ __('sales::sales.invoice.credit_keep') }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                </div>
            @endif
            @php
                $pastDocs = $sale->invoices->reject(fn ($i) => $invoice !== null && $i->id === $invoice->id);
            @endphp
            @if ($pastDocs->isNotEmpty())
                <div class="grid gap-1">
                    <p class="text-[13px] font-bold text-ink-muted">{{ __('sales::sales.invoice.past') }}</p>
                    <ul class="grid gap-0.5">
                        @foreach ($pastDocs as $doc)
                            <li wire:key="doc-{{ $doc->public_id }}">
                                <a href="{{ route('sales.invoice', $doc->public_id) }}" target="_blank" class="inline-flex min-h-9 items-center gap-2 text-[14px] hover:underline">
                                    <x-ui.icon :name="$doc->isCredit() ? 'file-x' : 'file-text'" :size="15" class="shrink-0 text-ink-muted" />
                                    <span class="font-mono font-bold">{{ $doc->reference($branchCode) }}</span>
                                    <span class="text-ink-muted">{{ $doc->isCredit() ? __('sales::sales.invoice.credit_short') : __('sales::sales.invoice.cancelled_short') }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <button type="button" x-on:click="print('{{ $printUrl }}')" class="{{ $ghost }}">
                <x-ui.icon name="printer" :size="18" /><span x-text="printed ? @js(__('sales::sales.receipt.reprint')) : @js(__('sales::sales.receipt.print_receipt'))">{{ $sale->prints->isNotEmpty() ? __('sales::sales.receipt.reprint') : __('sales::sales.receipt.print_receipt') }}</span>
            </button>
            <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="{{ $ghost }}"><x-ui.icon name="message-circle" :size="18" />{{ __('sales::sales.receipt.whatsapp_button') }}</a>
            @if ($emailTo !== null && $canPay)
                <button type="button" wire:click="emailReceipt" class="{{ $ghost }}"><x-ui.icon name="mail" :size="18" />{{ $sale->receipt_emailed_at !== null || $emailedTo !== '' ? __('sales::sales.receipt.email_again') : __('sales::sales.receipt.email_button') }}</button>
            @endif
            <a href="{{ route('sales.receipt', $sale->public_id) }}" target="_blank" class="inline-flex h-10 items-center justify-center text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.receipt.open') }}</a>

            @if ($receiptFacts !== [])
                <p class="flex items-start gap-2 text-[13px] text-ink-muted"><x-ui.icon name="receipt" :size="15" class="mt-px shrink-0" /><span>{{ implode(' · ', $receiptFacts) }}</span></p>
            @endif
            @if ($canCancel)
                <p class="text-[13px] leading-snug text-ink-muted">{{ __('sales::sales.cancel.until', ['time' => $cancelUntil]) }}</p>
            @elseif ($refundable && $cancelPassed && $sale->created_by !== null)
                <p class="text-[13px] leading-snug text-ink-muted">{{ __('sales::sales.cancel.passed', ['time' => $cancelUntil]) }}</p>
            @elseif ($refundable && ! $cancelPassed && $sale->refunds->isEmpty())
                <p class="text-[13px] leading-snug text-ink-muted">{{ __('sales::sales.cancel.seller_only', ['time' => $cancelUntil]) }}</p>
            @endif
        </aside>
    </div>

    @if ($drawer)
        @include('sales::partials.refund-drawer')
    @endif
    @if ($invoiceDrawer)
        @include('sales::partials.invoice-drawer')
    @endif
</div>
