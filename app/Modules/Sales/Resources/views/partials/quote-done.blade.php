{{-- Le pro-forma qui vient d'être fait à la caisse : rien n'est encaissé. L'envoyer, l'imprimer en A4,
     ou « Transformer en vente » (le panier est encore là, il ne reste qu'à encaisser). $q : quotedDoc. --}}
<div class="flex justify-center py-4 sm:py-8">
    <section aria-labelledby="quoted-title" class="grid w-full max-w-[39rem] justify-items-start gap-4 rounded-lg border border-line bg-surface p-5 sm:p-7"
             x-data="{ print(url) { let f = document.getElementById('ng-print-frame'); if (! f) { f = document.createElement('iframe'); f.id = 'ng-print-frame'; f.title = 'print'; f.setAttribute('aria-hidden', 'true'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0'; document.body.appendChild(f); } f.src = url; } }">
        <span class="flex size-14 items-center justify-center rounded-full bg-surface-sunken"><x-ui.icon name="file-text" :size="28" /></span>
        <h2 id="quoted-title" class="text-[28px] font-extrabold leading-tight ng-condensed">{!! __('sales::sales.quote.done_title', ['reference' => '<span class="whitespace-nowrap">'.e($q['reference']).'</span>']) !!}</h2>
        <p class="text-[16px] leading-snug">{{ __('sales::sales.quote.done_text', ['total' => $q['total'], 'client' => $q['client'], 'date' => $q['until']]) }}</p>
        <p class="text-[14px] leading-snug text-ink-muted">{{ __('sales::sales.quote.done_hint') }}</p>
        @if ($quoteSentTo !== '')
            <p role="status" class="flex items-start gap-2 text-[14px] font-semibold text-success"><x-ui.icon name="mail" :size="18" class="mt-px shrink-0" /><span>{{ __('sales::sales.quote.sent_to', ['email' => $quoteSentTo]) }}</span></p>
        @elseif ($q['email'] === null)
            <p class="flex items-start gap-2 text-[14px] text-ink-muted"><x-ui.icon name="mail" :size="18" class="mt-px shrink-0" /><span>{{ __('sales::sales.quote.done_no_email') }}</span></p>
        @endif
        <div class="flex flex-wrap gap-2.5">
            @if ($q['email'] !== null && $quoteSentTo === '')
                <button type="button" wire:click="emailQuote" wire:loading.attr="disabled" wire:target="emailQuote" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm bg-ink px-4.5 text-[15px] font-extrabold text-ink-inverse"><x-ui.icon name="mail" :size="18" />{{ __('sales::sales.quote.email') }}</button>
            @endif
            <button type="button" x-on:click="print('{{ $q['printUrl'] }}')" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm border border-line-control bg-surface px-4.5 text-[15px] font-bold hover:border-ink"><x-ui.icon name="printer" :size="18" />{{ __('sales::sales.quote.print') }}</button>
            <button type="button" wire:click="convertQuote" class="ng-press inline-flex h-12 items-center gap-2 rounded-sm bg-brand px-4.5 text-[15px] font-extrabold text-on-brand hover:bg-brand-strong">{{ __('sales::sales.quote.convert') }}</button>
        </div>
        <p class="flex flex-wrap gap-x-4 gap-y-1 text-[14px]">
            <a href="{{ $q['url'] }}" class="font-bold text-brand-ink hover:underline">{{ __('sales::sales.quote.open', ['reference' => $q['reference']]) }}</a>
            <button type="button" wire:click="newSale" class="font-bold text-ink-muted hover:text-ink hover:underline">{{ __('sales::sales.desk.new_sale') }}</button>
        </p>
    </section>
</div>
