<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:24px;background:#f6f5f2;font-family:Arial,Helvetica,sans-serif;color:#1d1d1b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;">
        <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">{{ $intro }}</p>
        <p style="margin:0 0 16px;font-size:34px;font-weight:bold;letter-spacing:8px;">{{ $code }}</p>
        <p style="margin:0 0 8px;font-size:14px;line-height:1.5;color:#5d5a53;">{{ $validity }}</p>
        <p style="margin:0;font-size:13px;line-height:1.5;color:#5d5a53;">{{ $warning }}</p>
    </div>
</body>
</html>
