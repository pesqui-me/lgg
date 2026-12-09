{{ $heading }}

@foreach ($messages as $message)
- {{ $message->title }} : {{ $message->body }}
@endforeach
