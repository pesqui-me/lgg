{{--
    Le papier d'une facture, d'un avoir ou d'un pro-forma, au format A4 : en-tête de la salle, entreprise facturée,
    lignes, total, montant en lettres, paiement. Sert à l'impression, à la page en ligne et à
    l'aperçu avant d'émettre ($small : réduit dans le tiroir, sans QR code).
    $p : InvoicePaper.
--}}
@php
    $small ??= false;
    $l = $p->locale;
    $credit = $p->kind === \App\Modules\Sales\Enums\InvoiceKind::Credit;
    $quote = $p->kind === \App\Modules\Sales\Enums\InvoiceKind::Quote;
    $muted = 'text-[#5d5a53]';
    // Une référence (CAL-000418, CAL-F-2026-0007) ne se coupe pas à ses tirets sur un écran étroit.
    $keep = fn (string $text): string => (string) preg_replace('/\b([A-Z]{2,6}(?:-[A-Z])?(?:-\d{4})?-\d{4,6})\b/u', '<span class="whitespace-nowrap">$1</span>', e($text));
@endphp
<article data-invoice-paper lang="{{ str_replace('_', '-', $l) }}"
         @class([
             'ng-paper bg-white font-sans text-[#1d1d1b]',
             'aspect-[210/297] w-full px-5 py-5 text-[11px] leading-[1.45]' => $small,
             'mx-auto w-full max-w-[190mm] px-[6mm] py-[8mm] text-[14px] leading-normal sm:px-[12mm] sm:py-[12mm] print:max-w-none print:p-0' => ! $small,
         ])>
    <header class="flex items-start justify-between gap-4">
        <div class="grid min-w-0 gap-0.5">
            @if ($p->logoUrl && ! $small)
                <img src="{{ $p->logoUrl }}" alt="{{ $p->issuer['name'] }}" class="mb-1 h-12 w-auto">
            @endif
            <p @class(['ng-condensed font-black italic leading-tight', 'text-[18px]' => $small, 'text-[22px]' => ! $small])>{{ $p->issuer['name'] }}</p>
            <p @class([$muted => ! $small])>
                {{ collect([$p->issuer['place'], $p->issuer['phone']])->filter()->implode(' · ') }}
                @if ($p->issuer['tax_id'] !== '')<br><span class="whitespace-nowrap">{{ __('sales::sales.receipt.tax_id', ['id' => $p->issuer['tax_id']], $l) }}</span>@endif
            </p>
        </div>
        <div class="shrink-0 text-right">
            <p @class(['font-extrabold uppercase tracking-wide', 'text-[14px]' => $small, 'text-[24px]' => ! $small, 'text-[#b42318]' => $credit])>{{ $p->kind->label($l) }}</p>
            <p @class(['font-mono font-bold', 'text-[15px]' => ! $small])>{{ $p->reference }}</p>
            <p>{{ $p->date }}</p>
        </div>
    </header>

    @if ($p->cancelledBy)
        <p @class(['rounded-sm border-2 border-[#b42318] text-center font-extrabold text-[#b42318]', 'mt-3 px-2 py-1' => $small, 'mt-6 px-3 py-2' => ! $small])>
            <span class="uppercase">{{ __('sales::sales.invoice.cancelled_stamp', [], $l) }}</span>
            <span class="block font-semibold">{!! $keep($p->cancelledBy) !!}</span>
        </p>
    @endif

    @if ($p->soldAs)
        <p @class(['rounded-sm border-2 border-[#1f7a4d] text-center font-extrabold text-[#1f7a4d]', 'mt-3 px-2 py-1' => $small, 'mt-6 px-3 py-2' => ! $small])>
            <span class="uppercase">{{ __('sales::sales.quote.sold_stamp', [], $l) }}</span>
            <span class="block font-semibold">{!! $keep($p->soldAs) !!}</span>
        </p>
    @elseif ($p->expired)
        <p @class(['rounded-sm border-2 border-[#8b877e] text-center font-extrabold uppercase text-[#5d5a53]', 'mt-3 px-2 py-1' => $small, 'mt-6 px-3 py-2' => ! $small])>{{ __('sales::sales.quote.expired_stamp', [], $l) }}</p>
    @endif

    <div @class(['rounded-sm bg-[#f6f5f2]', 'mt-3.5 mb-3 px-2.5 py-2' => $small, 'mt-8 mb-6 px-4 py-3.5' => ! $small])>
        <p @class(['font-bold uppercase tracking-wider', $muted, 'text-[9px]' => $small, 'text-[11px]' => ! $small])>{{ $quote ? __('sales::sales.quote.made_for', [], $l) : __('sales::sales.invoice.billed_to', [], $l) }}</p>
        <p @class(['font-extrabold', 'text-[16px]' => ! $small])>{{ $p->customerName !== '' ? $p->customerName : '…' }}</p>
        @php
            $who = collect([$p->customerTaxId !== null ? __('sales::sales.receipt.tax_id', ['id' => $p->customerTaxId], $l) : null, $p->customerAddress])->filter()->implode(' · ');
        @endphp
        @if ($who !== '')<p>{{ $who }}</p>@endif
        @if ($p->customerEmail)<p>{{ $p->customerEmail }}</p>@endif
        @if ($p->beneficiary)<p @class([$muted => ! $small])>{{ __('sales::sales.invoice.for_client', ['name' => $p->beneficiary], $l) }}</p>@endif
    </div>

    @if ($p->cancels)
        <p @class(['font-semibold', 'mb-2' => $small, 'mb-5' => ! $small])>{!! $keep($p->cancels) !!}@if ($p->reason) {{ __('sales::sales.invoice.reason', ['reason' => $p->reason], $l) }}@endif</p>
    @endif

    <table class="w-full border-collapse">
        <thead>
            <tr @class(['border-b border-[#1d1d1b] text-left font-bold', 'text-[12px] uppercase tracking-wider '.$muted => ! $small])>
                <th scope="col" @class(['font-[inherit]', 'pb-1' => $small, 'pb-2' => ! $small])>{{ __('sales::sales.receipt.item', [], $l) }}</th>
                <th scope="col" @class(['text-right font-[inherit]', 'pb-1' => $small, 'pb-2' => ! $small])>{{ __('sales::sales.receipt.amount', [], $l) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($p->lines as $line)
                <tr class="align-top">
                    <td @class(['pr-3', 'py-[3px]' => $small, 'py-2' => ! $small])>
                        <span class="break-words">{{ $line['label'] }}</span>
                        @foreach ($line['detail'] as $detail)
                            <span @class(['block', $muted, 'text-[12px]' => ! $small])>{{ $detail }}</span>
                        @endforeach
                    </td>
                    <td @class(['whitespace-nowrap text-right tabular-nums', 'py-[3px]' => $small, 'py-2' => ! $small])>{{ $line['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr @class(['border-t border-[#1d1d1b] font-extrabold', 'text-[13px]' => $small, 'text-[18px]' => ! $small])>
                <th scope="row" @class(['text-left font-[inherit] uppercase', 'pt-1.5' => $small, 'pt-2.5' => ! $small])>{{ __('sales::sales.receipt.total', [], $l) }}</th>
                <td @class(['whitespace-nowrap text-right tabular-nums', 'pt-1.5' => $small, 'pt-2.5' => ! $small])>{{ $p->total }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($p->words)
        <p @class(['italic', 'mt-2' => $small, 'mt-6' => ! $small])>{{ $p->words }}</p>
    @endif
    @if ($p->paymentNote)
        <p @class(['mt-1.5' => $small, 'mt-2' => ! $small])>{!! $keep($p->paymentNote) !!}</p>
    @endif
    @if ($p->validity)
        <p @class(['font-semibold', 'mt-1.5' => $small, 'mt-3' => ! $small])>{{ $p->validity }}</p>
    @endif

    {{-- Facture normalisée (e-MECeF) : les éléments de sécurité rendus par la DGI, et son QR code. --}}
    @if ($p->emecef)
        <section data-emecef @class(['flex items-start justify-between gap-4 rounded-sm border border-[#1d1d1b]', 'mt-3 px-3 py-2' => $small, 'mt-6 px-4 py-3' => ! $small])>
            <div class="grid min-w-0 gap-0.5 text-[13px]">
                <p class="text-[12px] font-extrabold uppercase tracking-wider">{{ __('sales::sales.emecef.paper.title', [], $l) }}</p>
                <p>{{ __('sales::sales.emecef.paper.code', [], $l) }} <span class="font-mono font-bold break-all">{{ $p->emecef['code'] }}</span></p>
                <p>{{ __('sales::sales.emecef.paper.nim', [], $l) }} <span class="font-mono">{{ $p->emecef['nim'] }}</span> · {{ __('sales::sales.emecef.paper.counters', [], $l) }} <span class="font-mono">{{ $p->emecef['counters'] }}</span></p>
                <p>{{ __('sales::sales.emecef.paper.at', [], $l) }} <span class="font-mono">{{ $p->emecef['at'] }}</span></p>
            </div>
            @if ($p->emecef['qr'] !== '' && ! $small)
                <div wire:ignore data-ng-qr="{{ $p->emecef['qr'] }}" x-data x-init="window.ngQrInto && ngQrInto($el, $el.dataset.ngQr)" role="img" aria-label="{{ __('sales::sales.emecef.paper.title', [], $l) }}" class="size-[24mm] shrink-0 bg-white [&>svg]:size-full"></div>
            @endif
        </section>
    @endif

    @unless ($small)
        <footer class="mt-12 flex items-end justify-between gap-6 border-t border-[#e2dfd8] pt-5">
            <p class="text-[15px] font-semibold">{{ $p->issuer['footer'] }}</p>
            @if ($p->link !== '')
                <div class="flex shrink-0 flex-col items-center gap-1">
                    <div wire:ignore data-ng-qr="{{ $p->link }}" x-data x-init="window.ngQrInto && ngQrInto($el, $el.dataset.ngQr)" class="size-[26mm] bg-white"></div>
                    <p class="text-[12px] {{ $muted }}">{{ $quote ? __('sales::sales.quote.scan', [], $l) : __('sales::sales.invoice.scan', [], $l) }}</p>
                </div>
            @endif
        </footer>
    @endunless
</article>
