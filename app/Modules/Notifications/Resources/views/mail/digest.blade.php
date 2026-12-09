<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><title>{{ $heading }}</title></head>
<body style="margin:0;padding:24px;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <h1 style="margin:0 0 16px;font-size:20px;">{{ $heading }}</h1>
        @foreach ($messages as $message)
            <div style="padding:12px 0;border-top:1px solid #e7e5e4;">
                <p style="margin:0 0 4px;font-size:15px;font-weight:bold;">{{ $message->title }}</p>
                <p style="margin:0;font-size:14px;line-height:1.5;">{{ $message->body }}</p>
            </div>
        @endforeach
    </div>
</body>
</html>
