{{-- Le rapport d'une caisse fermée, à imprimer (A4 ou ticket : la page tient dans une colonne étroite). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('sales::sales.drawer.report.print_title') }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/receipt.js'])
    <style>@page { margin: 12mm; } @media print { .no-print { display: none !important; } html, body { background: #fff !important; } }</style>
</head>
<body class="min-h-screen bg-ground font-sans text-ink print:min-h-0">
    <main data-receipt data-printed="0" data-auto="0" class="mx-auto grid max-w-md gap-5 px-4 py-6 print:block print:max-w-none print:p-0">
        <article class="grid gap-4 rounded-md bg-surface p-6 shadow-[0_18px_30px_-22px_rgb(29_29_27/0.55)] ring-1 ring-line print:rounded-none print:p-0 print:shadow-none print:ring-0">
            <header class="grid gap-0.5 border-b border-line pb-3">
                <p class="text-[20px] font-black italic tracking-tight ng-condensed">{{ $brand->name }}</p>
                <h1 class="text-[17px] font-extrabold">{{ __('sales::sales.drawer.report.print_title') }}</h1>
                <p class="text-[14px] text-ink-muted first-letter:uppercase">{{ $report['day'] }}</p>
                <p class="text-[14px]">{{ $report['title'] }} · {{ $report['sub'] }}</p>
            </header>
            <dl class="grid text-[15px] tabular-nums">
                @foreach ($report['rows'] as $row)
                    <div @class(['flex items-baseline justify-between gap-4 py-1', 'mt-1.5 border-t border-line pt-2.5' => $row['rule']])>
                        <dt @class(['min-w-0', 'font-extrabold' => $row['strong'], 'text-ink-muted' => $row['tone'] === 'muted'])>{{ $row['label'] }}</dt>
                        <dd @class(['m-0 text-right whitespace-nowrap', 'font-extrabold' => $row['strong'], 'text-danger' => $row['tone'] === 'danger'])>{{ $row['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($report['gapLine'] !== '')
                <p class="text-[14px] leading-snug">{{ $report['gapLine'] }}</p>
            @endif
            <p class="text-[14px] text-ink-muted">{{ $report['nextLine'] }}</p>
            <div class="mt-6 grid grid-cols-2 gap-6 text-[13px] text-ink-muted">
                <p class="border-t border-ink pt-1.5">{{ __('sales::sales.drawer.report.sign_cashier') }}</p>
                <p class="border-t border-ink pt-1.5">{{ __('sales::sales.drawer.report.sign_manager') }}</p>
            </div>
        </article>
        <div class="no-print flex justify-center">
            <button type="button" data-print class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-ink px-5 font-bold text-ink-inverse"><x-ui.icon name="printer" :size="18" />{{ __('sales::sales.drawer.print_report') }}</button>
        </div>
    </main>
</body>
</html>
