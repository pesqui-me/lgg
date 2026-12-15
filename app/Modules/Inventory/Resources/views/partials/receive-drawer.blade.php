{{-- Tiroir « Réception » : le produit, la quantité, le coût à l'unité (repris de la dernière
     livraison) et le fournisseur. Ce qui change (stock, coût moyen, marge) se lit avant de valider. --}}
@php
    $p = $receive['preview'];
@endphp
<div wire:key="receive-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="receive-title" x-on:keydown.escape.window="$wire.close()">
    <form wire:submit="receive" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="receive-title" class="text-xl font-extrabold">{{ $t('receive.title') }}</h2>
                <p class="mt-0.5 truncate text-[13px] text-ink-muted">{{ $branchName }}</p>
            </div>
            <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $t('receive.product') }}</legend>
                @if ($receiveProduct === '')
                    <label class="flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-ink-muted focus-within:border-ink">
                        <x-ui.icon name="search" :size="18" />
                        <span class="sr-only">{{ $t('receive.search') }}</span>
                        <input type="search" wire:model.live.debounce.200ms="receiveSearch" placeholder="{{ $t('receive.search') }}" autocomplete="off" class="h-full min-w-0 flex-1 bg-transparent text-[15px] font-medium text-ink outline-none">
                    </label>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($receive['choices'] as $choice)
                            <button type="button" wire:key="pick-{{ $choice['publicId'] }}" wire:click="pickReceiveProduct('{{ $choice['publicId'] }}')" class="{{ $chip }} {{ $off }}">{{ $choice['name'] }}</button>
                        @empty
                            <p class="text-[13px] text-ink-muted">{{ $t('filters.none') }}</p>
                        @endforelse
                    </div>
                @elseif ($p !== null)
                    <div class="flex items-center justify-between gap-3 rounded-sm border border-ink px-3 py-2.5">
                        <span class="min-w-0">
                            <span class="block truncate font-bold">{{ $p['name'] }}</span>
                            <span class="block text-[13px] text-ink-muted">{{ $t('receive.now', ['stock' => $p['stock'], 'price' => $p['price']]) }}</span>
                        </span>
                        <button type="button" wire:click="$set('receiveProduct', '')" class="shrink-0 text-sm font-bold text-brand-ink hover:underline">{{ $t('receive.change') }}</button>
                    </div>
                @endif
                @error('receiveProduct') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="receive-qty" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('receive.qty') }}</label>
                    <input id="receive-qty" type="text" inputmode="numeric" autocomplete="off" maxlength="6" wire:model.live.debounce.250ms="receiveQty"
                           @class(['h-12 w-full rounded-sm border bg-surface px-3 text-right text-lg font-bold tabular-nums outline-none focus:border-ink', 'border-danger' => $errors->has('receiveQty'), 'border-line-control' => ! $errors->has('receiveQty')])>
                    @error('receiveQty') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="receive-cost" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('receive.cost') }}</label>
                    <input id="receive-cost" type="text" inputmode="numeric" autocomplete="off" maxlength="12" wire:model.live.debounce.250ms="receiveCost"
                           @class(['h-12 w-full rounded-sm border bg-surface px-3 text-right text-lg font-bold tabular-nums outline-none focus:border-ink', 'border-danger' => $errors->has('receiveCost'), 'border-line-control' => ! $errors->has('receiveCost')])>
                    @error('receiveCost') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="receive-supplier" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('receive.supplier') }} <span class="font-normal text-ink-muted">{{ $t('optional') }}</span></label>
                <input id="receive-supplier" type="text" autocomplete="off" maxlength="120" wire:model.blur="receiveSupplier" class="h-12 w-full rounded-sm border border-line-control bg-surface px-3 text-[15px] outline-none focus:border-ink">
            </div>

            @if ($p !== null)
                <dl class="grid gap-2 rounded-md bg-surface-sunken p-4 text-[14px]">
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted">{{ $t('receive.stock') }}</dt><dd class="font-bold tabular-nums">{{ $p['stock'] }} → {{ $p['after'] }}</dd></div>
                    @if ($p['avgAfter'] !== null)
                        <div class="flex justify-between gap-3"><dt class="text-ink-muted">{{ $t('receive.average') }}</dt><dd class="whitespace-nowrap font-bold tabular-nums">{{ $p['avgBefore'] !== null && $p['avgBefore'] !== $p['avgAfter'] ? $p['avgBefore'].' → ' : '' }}{{ $p['avgAfter'] }}</dd></div>
                    @endif
                    @if ($p['margin'] !== null)
                        <div class="flex justify-between gap-3"><dt class="text-ink-muted">{{ $t('receive.margin') }}</dt><dd @class(['font-bold tabular-nums', 'text-danger' => $p['margin'] < 0])>{{ $p['margin'] }} %</dd></div>
                    @endif
                    @if ($p['total'] !== null)
                        <div class="flex justify-between gap-3 border-t border-line pt-2"><dt class="text-ink-muted">{{ $t('receive.total') }}</dt><dd class="whitespace-nowrap font-bold tabular-nums">{{ $p['total'] }}</dd></div>
                    @endif
                </dl>
            @endif
        </div>

        <div class="mt-auto flex gap-2.5 border-t border-line px-5 py-4">
            <x-ui.button variant="ghost" wire:click="close" class="h-12">{{ $t('cancel') }}</x-ui.button>
            <x-ui.button type="submit" class="h-12 flex-1" wire:loading.attr="disabled" wire:target="receive" :disabled="$p === null || $p['qty'] < 1">
                <x-ui.icon name="truck" :size="18" />{{ $p !== null && $p['qty'] > 0 ? $t('receive.submit_qty', ['qty' => $p['qty']]) : $t('receive.submit') }}
            </x-ui.button>
        </div>
    </form>
</div>
