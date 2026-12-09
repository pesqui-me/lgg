<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <h1 style="margin:0 0 12px;font-size:20px;">{{ $title }}</h1>
        <p style="margin:0;font-size:15px;line-height:1.5;">{{ $body }}</p>
    </div>
</body>
</html>
