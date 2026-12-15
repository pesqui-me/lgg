<x-mail::message>
{{ $reminder->greeting }}

@foreach ($reminder->lines as $line)
{{ $line }}

@endforeach
@if ($reminder->button !== null && $reminder->url !== null)
<x-mail::button :url="$reminder->url">
{{ $reminder->button }}
</x-mail::button>
@endif

{{ $reminder->sign }}<br>
{{ $reminder->club }}

<x-mail::subcopy>
{{ $reminder->note }}
</x-mail::subcopy>
</x-mail::message>
