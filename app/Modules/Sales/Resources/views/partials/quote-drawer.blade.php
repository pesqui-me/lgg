{{-- Tiroir « Pro-forma » à la caisse : à droite sur ordinateur, en bas sur téléphone. L'entreprise déjà
     facturée pour ce client (ou sa convention, ou le client lui-même) est proposée ; l'aperçu A4 suit
     la saisie. Rien n'est encaissé : le pro-forma vaut le nombre de jours réglé (30 par défaut), puis se transforme en vente. $d : quoteDrawer. --}}
@php
    $picked = $d['suggestions'][$quoteCompany] ?? null;
    $hint = match (true) {
        $picked === null => null,
        $picked['from'] === 'past' => 'company_past',
        $picked['from'] === 'client' => 'company_client',
        $picked['customer']->taxId === null && $picked['customer']->address === null && $picked['customer']->email === null => 'company_convention_new',
        default => 'company_convention',
    };
    $who = $client?->name ?? '';
@endphp
<div wire:key="quote-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="quote-title" x-on:keydown.escape.window="$wire.closeQuote()">
    <div x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-[50rem] sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="quote-title" class="text-xl font-extrabold">{{ __('sales::sales.quote.title') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('sales::sales.quote.subtitle', ['days' => $d['days']]) }}</p>
            </div>
            <button type="button" wire:click="closeQuote" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('sales::sales.show.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="@container overflow-y-auto">
            <div class="grid content-start gap-5 px-5 py-4 @min-[44rem]:grid-cols-[minmax(0,1fr)_minmax(0,22rem)] @min-[44rem]:items-start">
                <form wire:submit="issueQuote" class="grid content-start gap-4">
                    @if ($d['suggestions'] !== [])
                        <fieldset>
                            <legend class="mb-1.5 text-[13px] font-semibold tracking-wide">{{ __('sales::sales.quote.for') }}</legend>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($d['suggestions'] as $i => $s)
                                    <button type="button" wire:key="qco-{{ $i }}" wire:click="pickQuoteCompany({{ $i }})" aria-pressed="{{ $quoteCompany === $i ? 'true' : 'false' }}"
                                            class="ng-press inline-flex min-h-10 max-w-full items-center gap-1.5 rounded-sm border px-3 py-1.5 text-start text-sm font-bold {{ $quoteCompany === $i ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink' }}">
                                        <x-ui.icon :name="$s['from'] === 'client' ? 'user' : 'building'" :size="15" class="shrink-0" /><span class="min-w-0 [overflow-wrap:anywhere]">{{ $s['customer']->name }}</span>
                                    </button>
                                @endforeach
                                <button type="button" wire:click="pickQuoteCompany(-1)" aria-pressed="{{ $quoteCompany === -1 ? 'true' : 'false' }}"
                                        class="ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold {{ $quoteCompany === -1 ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink' }}">
                                    <x-ui.icon name="plus" :size="15" />{{ __('sales::sales.invoice.other_company') }}
                                </button>
                            </div>
                            @if ($hint !== null && $who !== '')
                                <p class="mt-1.5 text-[13px] leading-snug text-ink-muted">{{ __('sales::sales.'.($hint === 'company_client' ? 'quote' : 'invoice').'.'.$hint, ['name' => $who]) }}</p>
                            @endif
                        </fieldset>
                    @endif

                    @if ($quoteCompany === -1)
                        <x-ui.input name="quoteName" wire:model.live.debounce.400ms="quoteName" :label="__('sales::sales.quote.name')" autocomplete="organization" maxlength="120" />
                    @endif
                    <x-ui.input name="quoteTaxId" wire:model.live.debounce.400ms="quoteTaxId" :label="__('sales::sales.invoice.tax_id')" :hint="__('sales::sales.invoice.tax_id_hint')" maxlength="40" />
                    <x-ui.input name="quoteAddress" wire:model.live.debounce.400ms="quoteAddress" :label="__('sales::sales.invoice.address')" autocomplete="street-address" maxlength="200" />
                    <x-ui.input name="quoteEmail" type="email" wire:model.live.debounce.400ms="quoteEmail" :label="__('sales::sales.quote.email_label')" :hint="__('sales::sales.quote.email_hint')" autocomplete="email" maxlength="190" />

                    @if ($d['refusal'] !== '' || $quoteError !== '')
                        <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $quoteError !== '' ? $quoteError : $d['refusal'] }}</p>
                    @endif

                    <button type="submit" wire:loading.attr="disabled" wire:target="issueQuote" @disabled(mb_strlen(trim($quoteName)) < 2 || $d['paper'] === null)
                            class="ng-press inline-flex h-[3.25rem] w-full items-center justify-center gap-2 rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:bg-line disabled:text-ink-muted">
                        <x-ui.icon :name="trim($quoteEmail) !== '' ? 'send' : 'file-text'" :size="18" />{{ trim($quoteEmail) !== '' ? __('sales::sales.quote.issue_send') : __('sales::sales.quote.issue') }}
                    </button>
                    <p class="flex items-start gap-2 text-[13px] leading-snug text-ink-muted"><x-ui.icon name="info" :size="15" class="mt-px shrink-0" /><span>{{ __('sales::sales.quote.'.($d['held'] ? 'nothing_paid_held' : 'nothing_paid'), ['days' => $d['days']]) }}</span></p>
                </form>

                <figure class="m-0 grid min-w-0 gap-1.5 @min-[44rem]:sticky @min-[44rem]:top-0">
                    <figcaption class="text-[13px] font-semibold tracking-wide text-ink-muted">{{ __('sales::sales.invoice.preview') }}</figcaption>
                    @if ($d['paper'])
                        <div class="overflow-hidden rounded-[2px] shadow-[0_18px_30px_-24px_rgb(29_29_27/0.6)] ring-1 ring-line">
                            @include('sales::partials.invoice-paper', ['p' => $d['paper'], 'small' => true])
                        </div>
                    @endif
                </figure>
            </div>
        </div>
    </div>
</div>
