{{-- Une facture, un avoir ou un pro-forma en page A4 : à imprimer (ou enregistrer en PDF depuis le navigateur) ; en ligne pour la comptabilité. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $p->locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($online)<meta name="robots" content="noindex, nofollow">@endif
    <title>{{ $p->kind->label($p->locale) }} {{ $p->reference }} · {{ $p->issuer['name'] }}</title>
    <style>{!! $brand->css() !!}</style>
    @vite(['resources/css/app.css', 'resources/js/receipt.js'])
    <style>@page { size: A4; margin: 15mm; } @media print { .no-print { display: none !important; } html, body { background: #fff !important; } }</style>
</head>
<body class="min-h-screen bg-ground font-sans text-ink print:min-h-0">
    <main data-receipt data-printed="0" data-auto="{{ $autoPrint ? '1' : '0' }}" class="mx-auto grid max-w-4xl justify-items-center gap-5 px-4 py-6 print:block print:max-w-none print:p-0">
        @if ($online)
            <p class="no-print text-center text-[15px] text-ink-muted">{{ __('sales::sales.invoice.online_intro_'.$p->kind->value, ['brand' => $p->issuer['name']]) }}</p>
        @endif
        <div class="w-full overflow-x-auto">
            <div class="mx-auto w-fit min-w-full shadow-[0_18px_30px_-22px_rgb(29_29_27/0.55)] ring-1 ring-line print:w-auto print:shadow-none print:ring-0">
                @include('sales::partials.invoice-paper', ['p' => $p])
            </div>
        </div>
        @php $quote ??= null; @endphp
        @php $emecef ??= null; @endphp
        {{-- Facture normalisée : en attente, refusée (avec la raison de la DGI et « Réessayer ») ou sans objet. --}}
        @if ($emecef && $emecef['state'] !== 'confirmed')
            <div role="status" @class(['no-print grid w-full max-w-[190mm] gap-2 rounded-sm px-4 py-3 text-[15px]', 'bg-danger-soft text-danger' => $emecef['state'] === 'failed', 'bg-surface-sunken text-ink' => $emecef['state'] !== 'failed'])>
                <p class="flex items-start gap-2 font-semibold"><x-ui.icon :name="$emecef['state'] === 'failed' ? 'circle-alert' : 'clock'" :size="18" class="mt-0.5 shrink-0" /><span>{{ __('sales::sales.emecef.state.'.$emecef['state']) }}@if ($emecef['error'] !== '') {{ $emecef['error'] }}@endif</span></p>
                @if ($emecef['retryUrl'])
                    <form method="POST" action="{{ $emecef['retryUrl'] }}">
                        @csrf
                        <button type="submit" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm bg-ink px-4 text-[14px] font-bold text-ink-inverse"><x-ui.icon name="refresh-cw" :size="16" />{{ __('sales::sales.emecef.retry') }}</button>
                    </form>
                @endif
            </div>
        @endif
        @if ($quote && $quote['sentTo'] !== '')
            <p role="status" class="no-print flex items-center gap-2 rounded-sm bg-success-soft px-4 py-2.5 text-[15px] font-semibold text-success"><x-ui.icon name="check" :size="18" />{{ __('sales::sales.quote.sent_to', ['email' => $quote['sentTo']]) }}</p>
        @endif
        <div class="no-print flex flex-wrap justify-center gap-2">
            @if ($quote && $quote['convertUrl'])
                <a href="{{ $quote['convertUrl'] }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-brand px-5 font-extrabold text-on-brand hover:bg-brand-strong">
                    <x-ui.icon name="shopping-cart" :size="18" />{{ __('sales::sales.quote.convert') }}
                </a>
            @elseif ($quote && $quote['saleUrl'])
                <a href="{{ $quote['saleUrl'] }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-5 font-bold hover:border-ink">
                    <x-ui.icon name="receipt" :size="18" />{{ __('sales::sales.quote.see_sale') }}
                </a>
            @endif
            <button type="button" data-print @class(['ng-press inline-flex h-11 items-center gap-2 rounded-sm px-5 font-bold', 'bg-ink text-ink-inverse' => ! ($quote && $quote['convertUrl']), 'border border-line-control bg-surface hover:border-ink' => $quote && $quote['convertUrl']])>
                <x-ui.icon name="printer" :size="18" />{{ $quote ? __('sales::sales.quote.print') : __('sales::sales.invoice.print') }}
            </button>
            @if ($quote && $quote['emailUrl'])
                <form method="POST" action="{{ $quote['emailUrl'] }}">
                    @csrf
                    <button type="submit" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-5 font-bold hover:border-ink">
                        <x-ui.icon name="mail" :size="18" />{{ __('sales::sales.quote.email') }}
                    </button>
                </form>
            @endif
        </div>
        @if ($quote)
            <a href="{{ $quote['listUrl'] }}" class="no-print text-[14px] font-bold text-brand-ink hover:underline">{{ __('sales::sales.quote.all') }}</a>
        @endif
        <p class="no-print max-w-md text-center text-[13px] text-ink-muted">{{ __('sales::sales.invoice.pdf_hint') }}</p>
    </main>
</body>
</html>
