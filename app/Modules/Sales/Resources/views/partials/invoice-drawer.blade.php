{{-- Tiroir « Facture pour une entreprise » : à droite sur ordinateur, en bas sur téléphone. L'entreprise
     déjà facturée pour ce client (ou sa convention) est proposée, ses champs repris ; l'aperçu A4 suit
     la saisie. Une fois émise, la facture est figée : une correction passe par un avoir. --}}
@php
    $d = $invoiceDrawer;
    $picked = $d['suggestions'][$company] ?? null;
    $hintKey = match (true) {
        $picked === null => null,
        $picked['from'] === 'past' => 'company_past',
        $picked['customer']->taxId === null && $picked['customer']->address === null && $picked['customer']->email === null => 'company_convention_new',
        default => 'company_convention',
    };
@endphp
<div wire:key="invoice-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="invoice-title" x-on:keydown.escape.window="$wire.closeInvoice()">
    <div x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-[50rem] sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="invoice-title" class="text-xl font-extrabold">{{ __('sales::sales.invoice.title') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('sales::sales.invoice.subtitle', ['reference' => $saleRef]) }}</p>
            </div>
            <button type="button" wire:click="closeInvoice" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('sales::sales.show.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="@container overflow-y-auto">
            <div class="grid content-start gap-5 px-5 py-4 @min-[44rem]:grid-cols-[minmax(0,1fr)_minmax(0,22rem)] @min-[44rem]:items-start">
                <form wire:submit="issueInvoice" class="grid content-start gap-4">
                    @if ($d['suggestions'] !== [])
                    <fieldset>
                        <legend class="mb-1.5 text-[13px] font-semibold tracking-wide">{{ __('sales::sales.invoice.company') }}</legend>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($d['suggestions'] as $i => $s)
                                <button type="button" wire:key="co-{{ $i }}" wire:click="pickCompany({{ $i }})" aria-pressed="{{ $company === $i ? 'true' : 'false' }}"
                                        class="ng-press inline-flex min-h-10 max-w-full items-center gap-1.5 rounded-sm border px-3 py-1.5 text-start text-sm font-bold {{ $company === $i ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink' }}">
                                    <x-ui.icon name="building" :size="15" class="shrink-0" /><span class="min-w-0 [overflow-wrap:anywhere]">{{ $s['customer']->name }}</span>
                                </button>
                            @endforeach
                            <button type="button" wire:click="pickCompany(-1)" aria-pressed="{{ $company === -1 ? 'true' : 'false' }}"
                                    class="ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold {{ $company === -1 ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink' }}">
                                <x-ui.icon name="plus" :size="15" />{{ __('sales::sales.invoice.other_company') }}
                            </button>
                        </div>
                        @if ($hintKey !== null && $d['first'] !== '')
                            <p class="mt-1.5 text-[13px] leading-snug text-ink-muted">{{ __('sales::sales.invoice.'.$hintKey, ['name' => $d['first']]) }}</p>
                        @endif
                    </fieldset>
                    @endif

                    @if ($company === -1)
                        <x-ui.input name="invoiceName" wire:model.live.debounce.400ms="invoiceName" :label="__('sales::sales.invoice.name')" autocomplete="organization" maxlength="120" />
                    @endif
                    <x-ui.input name="invoiceTaxId" wire:model.live.debounce.400ms="invoiceTaxId" :label="__('sales::sales.invoice.tax_id')" :hint="__('sales::sales.invoice.tax_id_hint')" maxlength="40" />
                    <x-ui.input name="invoiceAddress" wire:model.live.debounce.400ms="invoiceAddress" :label="__('sales::sales.invoice.address')" autocomplete="street-address" maxlength="200" />
                    <x-ui.input name="invoiceEmail" type="email" wire:model.live.debounce.400ms="invoiceEmail" :label="__('sales::sales.invoice.email')" :hint="__('sales::sales.invoice.email_hint')" autocomplete="email" maxlength="190" />

                    @if ($invoiceError !== '')
                        <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $invoiceError }}</p>
                    @endif

                    <button type="submit" wire:loading.attr="disabled" wire:target="issueInvoice" @disabled(mb_strlen(trim($invoiceName)) < 2)
                            class="ng-press inline-flex h-[3.25rem] w-full items-center justify-center gap-2 rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:bg-line disabled:text-ink-muted">
                        <x-ui.icon :name="trim($invoiceEmail) !== '' ? 'send' : 'file-text'" :size="18" />{{ trim($invoiceEmail) !== '' ? __('sales::sales.invoice.issue_send') : __('sales::sales.invoice.issue') }}
                    </button>
                    <p class="flex items-start gap-2 text-[13px] leading-snug text-ink-muted"><x-ui.icon name="lock" :size="15" class="mt-px shrink-0" /><span>{{ __('sales::sales.invoice.frozen') }}</span></p>
                </form>

                <figure class="m-0 grid min-w-0 gap-1.5 @min-[44rem]:sticky @min-[44rem]:top-0">
                    <figcaption class="text-[13px] font-semibold tracking-wide text-ink-muted">{{ __('sales::sales.invoice.preview') }}</figcaption>
                    <div class="overflow-hidden rounded-[2px] shadow-[0_18px_30px_-24px_rgb(29_29_27/0.6)] ring-1 ring-line">
                        @include('sales::partials.invoice-paper', ['p' => $d['paper'], 'small' => true])
                    </div>
                </figure>
            </div>
        </div>
    </div>
</div>
