<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('sales::sales.receipt.title') }} {{ $reference }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } @page { margin: 10mm; } }</style>
</head>
<body class="bg-ground font-sans text-ink">
    <main class="mx-auto my-6 max-w-md rounded-md border border-line bg-surface p-6 print:my-0 print:max-w-none print:border-0 print:p-0">
        <header class="border-b border-line pb-4 text-center">
            @if ($brand->logoUrl)
                <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="mx-auto mb-2 h-12 w-auto">
            @else
                <p class="text-xl font-black">{{ $brand->name }}</p>
            @endif
            @if ($branch)
                <p class="font-semibold">{{ $branch->name }}</p>
                <p class="text-sm text-ink-muted">{{ collect([$branch->address, $branch->city, $branch->phone])->filter()->implode(' · ') }}</p>
            @endif
        </header>

        <section class="grid gap-0.5 border-b border-line py-4 text-sm">
            <p class="text-base font-bold">{{ __('sales::sales.receipt.title') }} {{ $reference }}</p>
            <p>{{ $at->locale($locale)->isoFormat('LL, HH:mm') }}</p>
            @if ($client)
                <p>{{ __('sales::sales.receipt.client') }} : {{ $client->name }} ({{ $client->code }})</p>
            @else
                <p>{{ __('sales::sales.receipt.client') }} : {{ __('sales::sales.walk_in.name') }}</p>
            @endif
        </section>

        <table class="w-full border-b border-line text-sm">
            <tbody>
                @foreach ($sale->lines as $line)
                    <tr>
                        <td class="py-2 pr-2 align-top">
                            {{ $line->label }}
                            @if ($line->isProduct())<span class="block text-xs text-ink-muted">{{ __('sales::sales.show.qty_unit', ['qty' => $line->quantity, 'price' => $line->unitPrice($sale->currency)->format($locale)]) }}</span>@endif
                            @if ($line->starts_on)<span class="block text-xs text-ink-muted">{{ __('sales::sales.show.starts', ['date' => $line->starts_on->locale($locale)->isoFormat('LL')]) }}</span>@endif
                            @if ($line->price_label !== null && $line->listPrice($sale->currency) !== null)<span class="block text-xs text-ink-muted">{{ __($line->isRegistrationFee() ? 'sales::sales.show.fee_rate' : 'sales::sales.show.rate', ['label' => $line->price_label, 'price' => $line->listPrice($sale->currency)->format($locale)]) }}</span>@endif
                        </td>
                        <td class="py-2 text-right align-top whitespace-nowrap tabular-nums">{{ $line->total($sale->currency)->format($locale) }}</td>
                    </tr>
                @endforeach
                @if ($sale->discount_minor > 0)
                    <tr><td class="py-1 pr-2">{{ $sale->planChange === null && $sale->total_minor === 0 ? __('sales::sales.desk.gift_line') : __('sales::sales.desk.discount') }}</td><td class="py-1 text-right whitespace-nowrap tabular-nums">− {{ $sale->discount()->format($locale) }}</td></tr>
                @endif
                @if ($sale->planChange)
                    <tr><td class="py-1 pr-2">{{ trans_choice('sales::sales.desk.change.ticket_line', $sale->planChange->credit_days, ['count' => $sale->planChange->credit_days, 'old' => $sale->planChange->offer_name]) }}<span class="block text-xs text-ink-muted">{{ __('sales::sales.desk.change.formula', ['paid' => $sale->planChange->paid($sale->currency)->format($locale), 'days' => $sale->planChange->paid_days, 'count' => $sale->planChange->credit_days]) }}</span></td><td class="py-1 text-right align-top whitespace-nowrap tabular-nums">− {{ $sale->credit()->format($locale) }}</td></tr>
                @endif
                <tr class="font-bold"><td class="py-2 pr-2">{{ __('sales::sales.desk.total') }}</td><td class="py-2 text-right whitespace-nowrap tabular-nums">{{ $sale->total()->format($locale) }}</td></tr>
            </tbody>
        </table>

        <table class="w-full border-b border-line text-sm">
            <tbody>
                @foreach ($sale->payments as $p)
                    <tr>
                        <td class="py-1 pr-2">{{ $p->amount_minor < 0 ? __('sales::sales.show.refund_line') : $p->method->label() }}@if ($p->reference) <span class="text-ink-muted">({{ $p->reference }})</span>@endif</td>
                        <td class="py-1 text-right whitespace-nowrap tabular-nums">{{ $p->amount()->format($locale) }}</td>
                    </tr>
                @endforeach
                <tr class="font-semibold"><td class="py-2 pr-2">{{ __('sales::sales.desk.rest') }}</td><td class="py-2 text-right whitespace-nowrap tabular-nums">{{ $sale->refunded_at ? '—' : $sale->balance()->format($locale) }}</td></tr>
            </tbody>
        </table>

        @if ($approver !== '')
            <p class="pt-3 text-sm text-ink-muted">{{ __('sales::sales.desk.change.confirmed_by', ['name' => $approver]) }}</p>
        @endif
        <p class="pt-4 text-center text-sm text-ink-muted">{{ $sale->refunded_at ? __('sales::sales.receipt.refunded') : __('sales::sales.receipt.thanks') }}</p>

        <div class="no-print mt-6 flex justify-center">
            <button type="button" onclick="window.print()" class="h-11 rounded-sm bg-brand px-5 font-semibold text-on-brand hover:bg-brand-strong">{{ __('sales::sales.receipt.print') }}</button>
        </div>
    </main>
</body>
</html>
