<x-mail::message>
# {{ __('sales::sales.invoice.mail.title_'.$p->kind->value, ['reference' => $p->reference], $p->locale) }}

{{ __('sales::sales.invoice.mail.intro_'.$p->kind->value, ['brand' => $p->issuer['name'], 'customer' => $p->customerName, 'date' => $p->date], $p->locale) }}

@if ($p->cancels)
{{ $p->cancels }}@if ($p->reason) {{ __('sales::sales.invoice.reason', ['reason' => $p->reason], $p->locale) }}@endif

@endif
<x-mail::table>
| | |
|:--|--:|
@foreach ($p->lines as $line)
| {{ $line['label'] }}@if ($line['detail'] !== [])<br><small>{{ implode(' · ', $line['detail']) }}</small>@endif | {{ $line['amount'] }} |
@endforeach
| **{{ __('sales::sales.receipt.total', [], $p->locale) }}** | **{{ $p->total }}** |
</x-mail::table>

@if ($p->words)
{{ $p->words }}
@endif

@if ($p->paymentNote)
{{ $p->paymentNote }}
@endif

@if ($p->emecef)
**{{ __('sales::sales.emecef.paper.title', [], $p->locale) }}**<br>
{{ __('sales::sales.emecef.paper.code', [], $p->locale) }} {{ $p->emecef['code'] }}<br>
{{ __('sales::sales.emecef.paper.nim', [], $p->locale) }} {{ $p->emecef['nim'] }} · {{ __('sales::sales.emecef.paper.counters', [], $p->locale) }} {{ $p->emecef['counters'] }} · {{ $p->emecef['at'] }}

@endif
@if ($p->validity)
**{{ $p->validity }}**
@endif

<x-mail::button :url="$p->link">
{{ __('sales::sales.invoice.mail.button_'.$p->kind->value, [], $p->locale) }}
</x-mail::button>

{{ $p->issuer['name'] }}@if ($p->issuer['place'] !== '') · {{ $p->issuer['place'] }}@endif
@if ($p->issuer['tax_id'] !== '')<br>{{ __('sales::sales.receipt.tax_id', ['id' => $p->issuer['tax_id']], $p->locale) }}@endif
</x-mail::message>
