<x-mail::message>
# {{ __('site::site.receipt.title', ['name' => $order->customer_name]) }}

@if ($order->isReservation())
{{ __('site::site.receipt.intro_reserved', ['brand' => $brandName, 'amount' => $total, 'until' => $until]) }}
@else
{{ $order->total()->isZero() ? __('site::site.receipt.intro_free', ['brand' => $brandName]) : __('site::site.receipt.intro', ['brand' => $brandName]) }}
@endif

<x-mail::panel>
**{{ __('site::site.order.code_label') }}** : {{ $order->code }}<br>
**{{ __('site::site.order.offer') }}** : {{ $order->offer_name }}<br>
**{{ __('site::site.order.club') }}** : {{ $branch?->name }}<br>
**{{ __('site::site.order.amount') }}** : {{ $amount }}@if ($order->price_label !== null && $order->listPrice() !== null) — {{ __('site::site.order.price_rule', ['label' => $order->price_label, 'price' => $order->listPrice()->format($order->locale)]) }}@endif
@if ($fee !== '')
<br>**{{ __('site::site.order.fee') }}** : {{ $fee }}<br>
**{{ $order->isReservation() ? __('site::site.order.total_due') : __('site::site.order.total') }}** : {{ $total }}
@endif
</x-mail::panel>

{{ $order->isReservation() ? __('site::site.order.reserved_next', ['club' => $branch?->name ?? '']) : $next }}

<x-mail::button :url="$url">
{{ __('site::site.receipt.button') }}
</x-mail::button>

{{ $brandName }}
</x-mail::message>
