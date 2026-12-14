{{-- Page hors connexion : gardée par le service worker, elle ne dépend d'aucun autre fichier. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('shell::shell.app.offline.title') }} · {{ $name }}</title>
    <style>
        :root { color-scheme: light; --brand: {{ preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : '#1d1d1b' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 24px; background: #f6f5f2; color: #1d1d1b;
               font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { width: 100%; max-width: 420px; background: #fff; border: 1px solid #e4e2dc; border-radius: 12px; padding: 28px; }
        .trait { width: 14px; height: 40px; background: var(--brand); transform: skewX(-12deg); border-radius: 2px; margin-bottom: 20px; }
        h1 { margin: 0 0 8px; font-size: 24px; line-height: 1.2; }
        p { margin: 0 0 20px; color: #5f5d57; }
        button { font: inherit; font-weight: 700; height: 44px; padding: 0 20px; border: 0; border-radius: 8px; background: #1d1d1b; color: #fff; cursor: pointer; }
        button:active { transform: scale(.98); }
        small { display: block; margin-top: 20px; color: #5f5d57; }
    </style>
</head>
<body>
<main>
    <div class="trait" aria-hidden="true"></div>
    <h1>{{ __('shell::shell.app.offline.title') }}</h1>
    <p>{{ __('shell::shell.app.offline.text') }}</p>
    <button type="button" onclick="location.reload()">{{ __('shell::shell.app.offline.retry') }}</button>
    <small>{{ $name }}</small>
</main>
<script>window.addEventListener('online', () => location.reload());</script>
</body>
</html>
