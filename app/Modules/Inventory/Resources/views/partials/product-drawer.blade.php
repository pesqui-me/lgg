{{-- Tiroir « Fiche produit » (direction) : nom, famille, prix, photo, seuil d'alerte et code-barres
     facultatif. Le code PRD-… est généré à la création et ne change plus. --}}
@php
    $field = fn (string $name): string => 'h-12 w-full rounded-sm border bg-surface px-3 text-[15px] outline-none focus:border-ink '.($errors->has($name) ? 'border-danger' : 'border-line-control');
@endphp
<div wire:key="product-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="product-title" x-on:keydown.escape.window="$wire.close()">
    <form wire:submit="saveProduct" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="product-title" class="text-xl font-extrabold">{{ $product['exists'] ? $t('product.edit') : $t('product.new') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">
                    @if ($product['code'] !== null)
                        <span class="font-mono">{{ $product['code'] }}</span>@if ($product['archived']) · {{ $t('archived') }}@endif
                    @else
                        {{ $t('product.code_later') }}
                    @endif
                </p>
            </div>
            <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            <div class="flex items-center gap-4">
                <div class="relative size-24 shrink-0 overflow-hidden rounded-md border border-line bg-white">
                    @if ($product['photo'] !== null)
                        <img src="{{ $product['photo'] }}" alt="" class="size-full object-contain">
                    @else
                        <span class="flex size-full items-center justify-center bg-surface-sunken text-ink-muted"><x-ui.icon :name="$product['icon']" :size="36" /></span>
                    @endif
                    <span wire:loading.flex wire:target="pPhoto" class="absolute inset-0 items-center justify-center bg-surface/80"><x-ui.icon name="loader-circle" :size="24" class="animate-spin" /></span>
                </div>
                <div class="grid gap-2">
                    <label class="ng-press inline-flex h-10 cursor-pointer items-center gap-2 rounded-sm border border-line-control px-3 text-sm font-bold hover:border-ink">
                        <x-ui.icon name="camera" :size="16" />{{ $product['photo'] !== null ? $t('product.photo_replace') : $t('product.photo_add') }}
                        <input type="file" wire:model="pPhoto" accept="image/png,image/jpeg,image/webp" capture="environment" class="sr-only">
                    </label>
                    @if ($product['photo'] !== null)
                        <button type="button" wire:click="removePhoto" class="justify-self-start text-sm font-bold text-ink-muted hover:text-danger">{{ $t('product.photo_remove') }}</button>
                    @endif
                </div>
            </div>
            @error('pPhoto') <p class="-mt-3 text-sm text-danger">{{ $message }}</p> @enderror

            <div>
                <label for="p-name" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('product.name') }}</label>
                <input id="p-name" type="text" autocomplete="off" maxlength="80" wire:model.blur="pName" placeholder="{{ $t('product.name_hint') }}" class="{{ $field('pName') }}">
                @error('pName') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </div>

            <fieldset>
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $t('product.category') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($categories as $category)
                        <button type="button" wire:click="$set('pCategory', '{{ $category->value }}')" aria-pressed="{{ $pCategory === $category->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $pCategory === $category->value ? $on : $off }}"><x-ui.icon :name="$category->icon()" :size="16" />{{ $category->label() }}</button>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="p-price" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('product.price') }}</label>
                    <input id="p-price" type="text" inputmode="numeric" autocomplete="off" maxlength="12" wire:model.blur="pPrice" class="{{ $field('pPrice') }} text-right text-lg font-bold tabular-nums">
                    @error('pPrice') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="p-threshold" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('product.threshold') }}</label>
                    <input id="p-threshold" type="text" inputmode="numeric" autocomplete="off" maxlength="4" wire:model.blur="pThreshold" placeholder="–" class="{{ $field('pThreshold') }} text-right text-lg font-bold tabular-nums">
                    @error('pThreshold') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="-mt-3 text-[13px] text-ink-muted">{{ $t('product.threshold_help') }}</p>

            <div>
                <label for="p-barcode" class="mb-1.5 block text-[13px] font-bold tracking-wide">{{ $t('product.barcode') }} <span class="font-normal text-ink-muted">{{ $t('optional') }}</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-muted"><x-ui.icon name="barcode" :size="18" /></span>
                    <input id="p-barcode" type="text" autocomplete="off" maxlength="64" wire:model.blur="pBarcode" x-on:keydown.enter.prevent="$event.target.blur()" class="{{ $field('pBarcode') }} pl-10 font-mono">
                </div>
                <p class="mt-1 text-[13px] text-ink-muted">{{ $t('product.barcode_help') }}</p>
                @error('pBarcode') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </div>

            @if ($product['exists'] && ! $product['archived'])
                <div class="border-t border-line pt-4">
                    <button type="button" wire:click="archiveProduct('{{ $productId }}')" class="ng-press inline-flex items-center gap-2 text-sm font-bold text-ink-muted hover:text-danger"><x-ui.icon name="archive" :size="16" />{{ $t('product.archive') }}</button>
                    <p class="mt-1 text-[13px] text-ink-muted">{{ $t('product.archive_help') }}</p>
                </div>
            @endif
        </div>

        <div class="mt-auto flex gap-2.5 border-t border-line px-5 py-4">
            <x-ui.button variant="ghost" wire:click="close" class="h-12">{{ $t('cancel') }}</x-ui.button>
            <x-ui.button type="submit" class="h-12 flex-1" wire:loading.attr="disabled" wire:target="saveProduct,pPhoto">
                <x-ui.icon name="check" :size="18" />{{ $product['exists'] ? $t('product.save') : $t('product.create') }}
            </x-ui.button>
        </div>
    </form>
</div>
