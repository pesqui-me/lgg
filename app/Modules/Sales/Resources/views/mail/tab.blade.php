<x-mail::message>
# {{ match (true) {
    $kind === 'reminder' => __('sales::sales.tab.mail.reminder_title', ['due' => $due], $r->locale),
    $settled => __('sales::sales.tab.mail.settled_title', [], $r->locale),
    default => __('sales::sales.tab.mail.paid_title', ['amount' => (string) $paid], $r->locale),
} }}

{{ match (true) {
    $kind === 'reminder' => __('sales::sales.tab.mail.reminder_intro', ['name' => $firstName, 'brand' => $r->layout->name], $r->locale),
    $settled => __('sales::sales.tab.mail.settled_intro', ['name' => $firstName, 'brand' => $r->layout->name], $r->locale),
    default => __('sales::sales.tab.mail.paid_intro', ['name' => $firstName, 'due' => $due], $r->locale),
} }}

<x-mail::table>
| | |
|:--|--:|
@foreach ($r->lines as $line)
| {{ $line['label'] }}<br><small>{{ implode(' · ', $line['sub']) }}</small> | {{ $line['amount'] }} |
@endforeach
@foreach ($r->adjustments as $line)
| {{ $line['label'] }} | {{ $line['amount'] }} |
@endforeach
| **{{ $r->totalLabel }}** | **{{ $r->total }}** |
@foreach ($r->payments as $line)
| {{ $line['label'] }} | {{ $line['amount'] }} |
@endforeach
@if ($r->rest !== '')
| **{{ __('sales::sales.desk.rest', [], $r->locale) }}** | **{{ $r->rest }}** |
@endif
</x-mail::table>

@unless ($settled)
{{ __('sales::sales.tab.mail.how', [], $r->locale) }}
@endunless

<x-mail::button :url="$r->link">
{{ __('sales::sales.tab.mail.button', [], $r->locale) }}
</x-mail::button>

{{ $r->layout->footer }}<br>
{{ $r->layout->name }}@if ($r->layout->place !== '') · {{ $r->layout->place }}@endif
</x-mail::message>
