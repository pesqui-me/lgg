<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:24px;background:#f6f5f2;font-family:Arial,Helvetica,sans-serif;color:#1d1d1b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;">
        <p style="margin:0 0 20px;font-size:15px;line-height:1.5;">{{ $body }}</p>
        <a href="{{ $url }}" style="display:inline-block;background:#f39000;color:#1d1d1b;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:8px;">{{ $button }}</a>
        <p style="margin:20px 0 0;font-size:12px;color:#5d5a53;word-break:break-all;">{{ $url }}</p>
    </div>
</body>
</html>
