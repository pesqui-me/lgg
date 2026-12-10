<x-mail::message>
# {{ __('site::site.receipt.title', ['name' => $order->customer_name]) }}

{{ __('site::site.receipt.intro', ['brand' => $brandName]) }}

<x-mail::panel>
**{{ __('site::site.order.code_label') }}** : {{ $order->code }}<br>
**{{ __('site::site.order.offer') }}** : {{ $order->offer_name }}<br>
**{{ __('site::site.order.club') }}** : {{ $branch?->name }}<br>
**{{ __('site::site.order.amount') }}** : {{ $amount }}
</x-mail::panel>

{{ __('site::site.order.next', ['club' => $branch?->name ?? '']) }}

<x-mail::button :url="$url">
{{ __('site::site.receipt.button') }}
</x-mail::button>

{{ $brandName }}
</x-mail::message>
