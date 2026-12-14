{{-- Dossier complet d'un client, à imprimer ou enregistrer en PDF pour le lui remettre (page sans menu). --}}
@php
    $r = fn (string $key, array $replace = []): string => __('clients::clients.record.'.$key, $replace);
    $h2 = 'text-[13px] font-bold uppercase tracking-[0.08em] text-ink-muted break-after-avoid';
    // Les longues sections (notes, pièces, historique) passent d'une page à l'autre, ligne par ligne.
    $card = 'grid gap-3';
    $keep = 'grid gap-3 break-inside-avoid';
    $contact = trim($brand->contactEmail.' '.$brand->contactPhone);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $r('title', ['name' => $person->fullName()]) }} · {{ $brand->name }}</title>
    <style>{!! $brand->css() !!}</style>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        @media print {
            html, body { background: #fff !important; }
            .ng-sheet { box-shadow: none !important; border: 0 !important; padding: 0 !important; max-width: none !important; }
        }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-ground font-sans text-ink">
    <nav class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface px-4 py-3 sm:px-6 print:hidden" aria-label="{{ $r('toolbar') }}">
        <a href="{{ route('clients.show', $person->public_id) }}" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
            <x-ui.icon name="chevron-left" :size="18" />{{ $r('back') }}
        </a>
        <p class="hidden text-sm text-ink-muted sm:block">{{ $r('print_hint') }}</p>
        <button type="button" onclick="window.print()" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome">
            <x-ui.icon name="printer" :size="18" /><span class="max-sm:hidden">{{ $r('print') }}</span><span class="sm:hidden">{{ $r('print_short') }}</span>
        </button>
    </nav>

    <main class="px-3 py-6 sm:px-6 sm:py-10">
        <article class="ng-sheet mx-auto grid max-w-[820px] gap-8 rounded-md border border-line bg-surface p-5 shadow-sheet sm:p-10">
            <header class="grid gap-5 border-b border-line pb-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    @if ($brand->logoUrl)
                        <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-9 w-auto">
                    @else
                        <span class="text-lg font-extrabold">{{ $brand->name }}</span>
                    @endif
                    <p class="text-right text-[13px] text-ink-muted">{{ $r('generated', ['date' => $generated]) }}@if ($by)<br>{{ $r('generated_by', ['name' => $by]) }}@endif</p>
                </div>
                <div class="flex items-center gap-5">
                    @if ($photo)
                        <img src="{{ $photo }}" alt="" class="size-24 shrink-0 rounded-md object-cover">
                    @else
                        <span class="grid size-24 shrink-0 place-items-center rounded-md bg-surface-sunken text-2xl font-extrabold text-ink-muted">{{ mb_substr($person->first_name, 0, 1) }}{{ mb_substr($person->last_name, 0, 1) }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="{{ $h2 }}">{{ $r('kicker') }}</p>
                        <h1 class="font-display text-[34px] font-extrabold leading-none tracking-tight">{{ $person->fullName() }}</h1>
                        <p class="mt-1 font-mono text-[15px] text-ink-muted">{{ $person->code }}</p>
                    </div>
                </div>
                <p class="max-w-[70ch] text-[14px] leading-relaxed text-ink-muted">{{ $contact === '' ? $r('intro_desk', ['club' => $brand->name]) : $r('intro', ['club' => $brand->name, 'contact' => $contact]) }}</p>
            </header>

            <section class="{{ $keep }}" aria-labelledby="rec-identity">
                <h2 id="rec-identity" class="{{ $h2 }}">{{ $r('identity') }}</h2>
                <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-[14px] sm:grid-cols-[13rem_minmax(0,1fr)]">
                    @foreach ($identity as $row)
                        <dt class="text-ink-muted max-sm:mt-1">{{ $row['label'] }}</dt>
                        <dd class="min-w-0 break-words font-medium">{{ $row['value'] }}</dd>
                    @endforeach
                </dl>
            </section>

            <section class="{{ $keep }}" aria-labelledby="rec-consents">
                <h2 id="rec-consents" class="{{ $h2 }}">{{ $r('consents') }}</h2>
                <ul class="grid gap-1.5 text-[14px]">
                    @foreach ($consents as $consent)
                        <li class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-semibold">{{ $consent['label'] }} :</span>
                            <span class="{{ $consent['granted'] ? 'text-success' : '' }} font-semibold">{{ $consent['granted'] ? __('clients::clients.consents.on') : __('clients::clients.consents.off') }}</span>
                            <span class="text-ink-muted">· {{ $consent['detail'] }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($consentHistory !== [])
                    <table class="w-full text-left text-[13px]">
                        <caption class="mb-1 text-left text-[13px] font-semibold">{{ $r('consent_history') }}</caption>
                        <tbody class="divide-y divide-line">
                            @foreach ($consentHistory as $row)
                                <tr><td class="w-44 py-1.5 pr-3 align-top tabular-nums text-ink-muted">{{ $row['at'] }}</td><td class="py-1.5 pr-3">{{ $row['text'] }}</td><td class="py-1.5 text-right text-ink-muted">{{ $row['who'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="{{ $card }}" aria-labelledby="rec-notes">
                <h2 id="rec-notes" class="{{ $h2 }}">{{ $r('notes') }}</h2>
                @forelse ($notes as $note)
                    <div class="grid gap-0.5 border-l-2 border-line pl-3 text-[14px] break-inside-avoid">
                        <p class="whitespace-pre-line">{{ $note['body'] }}</p>
                        <p class="text-[12.5px] text-ink-muted">{{ implode(' · ', array_filter([$note['at'], $note['who'], $note['detail']])) }}</p>
                    </div>
                @empty
                    <p class="text-[14px] text-ink-muted">{{ $r('none') }}</p>
                @endforelse
            </section>

            <section class="{{ $card }}" aria-labelledby="rec-docs">
                <h2 id="rec-docs" class="{{ $h2 }}">{{ $r('documents') }}</h2>
                @if ($documents === [])
                    <p class="text-[14px] text-ink-muted">{{ $r('none') }}</p>
                @else
                    <table class="w-full text-left text-[13.5px]">
                        <thead class="text-[12px] text-ink-muted"><tr><th class="py-1 pr-3 font-semibold">{{ $r('document') }}</th><th class="py-1 pr-3 font-semibold">{{ $r('added') }}</th><th class="py-1 pr-3 font-semibold">{{ $r('expires') }}</th><th class="py-1 font-semibold">{{ $r('state') }}</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($documents as $doc)
                                <tr><td class="py-1.5 pr-3 font-medium">{{ $doc['name'] }}</td><td class="py-1.5 pr-3 tabular-nums">{{ $doc['added'] }}</td><td class="py-1.5 pr-3 tabular-nums">{{ $doc['expires'] }}</td><td class="py-1.5 text-ink-muted">{{ $doc['state'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-[12.5px] text-ink-muted">{{ $r('documents_files') }}</p>
                @endif
            </section>

            <section class="{{ $card }}" aria-labelledby="rec-history">
                <h2 id="rec-history" class="{{ $h2 }}">{{ $r('history') }}</h2>
                <table class="w-full text-left text-[13.5px]">
                    <tbody class="divide-y divide-line">
                        @foreach ($history as $row)
                            <tr class="break-inside-avoid">
                                <td class="w-44 py-1.5 pr-3 align-top tabular-nums text-ink-muted">{{ $row['at'] }}</td>
                                <td class="py-1.5 pr-3">{{ $row['text'] }}@if ($row['detail'])<span class="block text-[12.5px] text-ink-muted">{{ $row['detail'] }}</span>@endif</td>
                                <td class="py-1.5 text-right align-top text-ink-muted">{{ $row['who'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <footer class="border-t border-line pt-4 text-[12.5px] leading-relaxed text-ink-muted">{{ $r('footer') }}</footer>
        </article>
    </main>
</body>
</html>
