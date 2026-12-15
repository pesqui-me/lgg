{{--
    Le papier du reçu, au format de la salle : ticket thermique (80 ou 58 mm, police à chasse fixe)
    ou page A4. Sert à l'impression, au reçu en ligne, à l'aperçu de la caisse et des réglages.
    $r : Receipt ; $qr : dessiner le QR code du lien ; $sample : aperçu des réglages (pas de QR).
--}}
@php
    $format = $r->layout->format;
    $thermal = $format->isThermal();
    $narrow = $format === \App\Modules\Sales\Enums\ReceiptFormat::Thermal58;
    $qr ??= true;
    $l = $r->locale;
    $title = $r->title ?? __('sales::sales.receipt.title', [], $l);
@endphp
<article data-receipt-paper data-format="{{ $format->value }}" lang="{{ str_replace('_', '-', $l) }}"
         @class([
             'ng-paper mx-auto bg-white text-[#1d1d1b] print:shadow-none',
             'w-[80mm] px-[4mm] pt-[5mm] pb-[6mm] font-mono text-[12px] leading-[1.45]' => $thermal && ! $narrow,
             'w-[58mm] px-[2.5mm] pt-[4mm] pb-[5mm] font-mono text-[10.5px] leading-[1.4]' => $narrow,
             'w-full max-w-[190mm] px-[12mm] py-[12mm] font-sans text-[14px] leading-normal print:max-w-none print:p-0' => ! $thermal,
         ])>
    <header @class(['text-center', 'flex items-start justify-between gap-6 text-left' => ! $thermal])>
        <div @class(['min-w-0', 'grid gap-1' => ! $thermal])>
            @if (! $thermal && $r->layout->logoUrl)
                <img src="{{ $r->layout->logoUrl }}" alt="{{ $r->layout->name }}" class="mb-1 h-12 w-auto">
            @endif
            <p @class(['font-sans font-black italic leading-tight ng-condensed', 'text-[20px]' => $thermal && ! $narrow, 'text-[16px]' => $narrow, 'text-[22px]' => ! $thermal])>{{ $r->layout->name }}</p>
            <p @class(['mt-0.5', 'text-[13px] text-[#5d5a53]' => ! $thermal])>
                {{ collect([$r->layout->place, $r->layout->phone])->filter()->implode(' · ') }}
                @if ($r->layout->taxId !== '')<br>{{ __('sales::sales.receipt.tax_id', ['id' => $r->layout->taxId], $l) }}@endif
            </p>
        </div>
        @unless ($thermal)
            <div class="shrink-0 text-right">
                <p class="text-[22px] font-extrabold uppercase tracking-wide">{{ $title }}</p>
                <p class="font-mono text-[15px] font-bold">{{ $r->reference }}</p>
                <p data-copy @if (! $r->isCopy()) hidden @endif class="font-mono text-[13px] font-extrabold">*** {{ __('sales::sales.receipt.copy', [], $l) }} ***</p>
            </div>
        @endunless
    </header>

    @if ($thermal)
        <p class="mt-2.5 text-center font-extrabold uppercase">{{ $title }} {{ $r->reference }}</p>
        <p data-copy @if (! $r->isCopy()) hidden @endif class="text-center font-extrabold">*** {{ __('sales::sales.receipt.copy', [], $l) }} ***</p>
        <p class="text-center">{{ $r->when }}@if ($r->cashier !== '') · {{ $r->cashier }}@endif</p>
        <p class="mt-2">{{ $r->client }}</p>
        <p class="my-2 border-t border-dashed border-[#8b877e]"></p>
    @else
        <dl class="mt-8 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 border-y border-[#e2dfd8] py-4 text-[14px]">
            <dt class="text-[#5d5a53]">{{ __('sales::sales.receipt.date', [], $l) }}</dt><dd>{{ $r->when }}@if ($r->cashier !== '') · {{ $r->cashier }}@endif</dd>
            <dt class="text-[#5d5a53]">{{ __('sales::sales.receipt.client', [], $l) }}</dt><dd class="font-semibold">{{ $r->client }}</dd>
        </dl>
    @endif

    <div @class(['grid gap-0.5', 'mt-6 gap-2' => ! $thermal])>
        @unless ($thermal)
            <p class="flex justify-between border-b border-[#1d1d1b] pb-1.5 text-[12px] font-bold uppercase tracking-wider text-[#5d5a53]"><span>{{ __('sales::sales.receipt.item', [], $l) }}</span><span>{{ __('sales::sales.receipt.amount', [], $l) }}</span></p>
        @endunless
        @foreach ($r->lines as $line)
            <div>
                <p class="flex justify-between gap-2"><span class="min-w-0 break-words">{{ $line['label'] }}</span><span class="shrink-0 whitespace-nowrap tabular-nums">{{ $line['amount'] }}</span></p>
                @foreach ($line['sub'] as $sub)
                    <p @class(['text-[#5d5a53]', 'text-[12px]' => ! $thermal])>{{ $sub }}</p>
                @endforeach
            </div>
        @endforeach
        @foreach ($r->adjustments as $line)
            <div>
                <p class="flex justify-between gap-2"><span class="min-w-0">{{ $line['label'] }}</span><span class="shrink-0 whitespace-nowrap tabular-nums">{{ $line['amount'] }}</span></p>
                @if ($line['sub'] !== '')<p @class(['text-[#5d5a53]', 'text-[12px]' => ! $thermal])>{{ $line['sub'] }}</p>@endif
            </div>
        @endforeach
    </div>

    <p @class(['my-2 border-t border-dashed border-[#8b877e]' => $thermal, 'mt-3 border-t border-[#1d1d1b]' => ! $thermal])></p>
    <p @class(['flex justify-between gap-2 font-extrabold', 'text-[15px]' => $thermal && ! $narrow, 'text-[13px]' => $narrow, 'pt-1 text-[18px]' => ! $thermal])>
        <span class="uppercase">{{ $r->totalLabel ?? __('sales::sales.receipt.total', [], $l) }}</span><span class="whitespace-nowrap tabular-nums">{{ $r->total }}</span>
    </p>
    <div @class(['grid gap-0.5', 'mt-2 gap-1 text-[14px]' => ! $thermal])>
        @foreach ($r->payments as $p)
            <p class="flex justify-between gap-2"><span class="min-w-0">{{ $p['label'] }}</span><span class="shrink-0 whitespace-nowrap tabular-nums">{{ $p['amount'] }}</span></p>
        @endforeach
        @if ($r->rest !== '')
            <p class="flex justify-between gap-2 font-bold"><span>{{ __('sales::sales.desk.rest', [], $l) }}</span><span class="whitespace-nowrap tabular-nums">{{ $r->rest }}</span></p>
        @endif
    </div>
    @if ($r->refunded)
        <p @class(['mt-2 text-center font-extrabold uppercase', 'border border-[#1d1d1b] py-1' => $thermal, 'rounded-sm border-2 border-[#b42318] py-2 text-[#b42318]' => ! $thermal])>{{ __($r->cancelled ? 'sales::sales.receipt.cancelled_stamp' : 'sales::sales.receipt.refunded_stamp', [], $l) }}</p>
    @endif
    @if ($r->stamp !== null)
        <p @class(['mt-2 text-center font-extrabold uppercase', 'border border-[#1d1d1b] py-1' => $thermal, 'rounded-sm border-2 border-[#1f7a4d] py-2 text-[#1f7a4d]' => ! $thermal])>{{ $r->stamp }}</p>
    @endif
    @if ($r->words)
        <p @class(['mt-2', 'text-[11px]' => $thermal, 'mt-4 text-[13px] italic' => ! $thermal])>{{ $r->words }}</p>
    @endif
    @if ($r->approver !== '')
        <p @class(['mt-1 text-[#5d5a53]', 'text-[11px]' => $thermal, 'text-[13px]' => ! $thermal])>{{ __('sales::sales.desk.change.confirmed_by', ['name' => $r->approver], $l) }}</p>
    @endif

    <footer @class(['mt-3 text-center', 'mt-10 flex items-end justify-between gap-6 border-t border-[#e2dfd8] pt-5 text-left' => ! $thermal])>
        @if ($qr && ! ($sample ?? false))
            <div @class(['flex flex-col items-center gap-1', 'order-2 shrink-0' => ! $thermal])>
                <div wire:ignore data-ng-qr="{{ $r->link }}" x-data x-init="window.ngQrInto && ngQrInto($el, $el.dataset.ngQr)"
                     @class(['bg-white', 'size-[26mm]' => $thermal && ! $narrow, 'size-[22mm]' => $narrow, 'size-[28mm]' => ! $thermal])></div>
                <p @class(['text-[11px]' => $thermal, 'text-[12px] text-[#5d5a53]' => ! $thermal])>{{ $r->scan ?? __('sales::sales.receipt.scan', [], $l) }}</p>
            </div>
        @endif
        <p @class(['font-semibold', 'mt-1 text-[11px]' => $thermal, 'text-[15px]' => ! $thermal])>{{ $r->layout->footer }}</p>
    </footer>
</article>
