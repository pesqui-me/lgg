<x-mail::message>
# {{ __('sales::sales.receipt.mail.title', ['reference' => $r->reference], $r->locale) }}

{{ __('sales::sales.receipt.mail.intro', ['brand' => $r->layout->name, 'when' => $r->when], $r->locale) }}

<x-mail::table>
| | |
|:--|--:|
@foreach ($r->lines as $line)
| {{ $line['label'] }}@if ($line['sub'] !== [])<br><small>{{ implode(' · ', $line['sub']) }}</small>@endif | {{ $line['amount'] }} |
@endforeach
@foreach ($r->adjustments as $line)
| {{ $line['label'] }} | {{ $line['amount'] }} |
@endforeach
| **{{ __('sales::sales.receipt.total', [], $r->locale) }}** | **{{ $r->total }}** |
@foreach ($r->payments as $line)
| {{ $line['label'] }} | {{ $line['amount'] }} |
@endforeach
</x-mail::table>

@if ($r->words)
{{ $r->words }}
@endif

<x-mail::button :url="$r->link">
{{ __('sales::sales.receipt.mail.button', [], $r->locale) }}
</x-mail::button>

{{ $r->layout->footer }}<br>
{{ $r->layout->name }}@if ($r->layout->place !== '') · {{ $r->layout->place }}@endif
</x-mail::message>
