{{-- Une ligne de Réglages › Trésorerie › Catégories : son nom (renommer en place), proposée par un
     gérant (Garder), archiver ou remettre. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.settings.categories.'.$key, $replace);
@endphp
@if ($catEditing === $c->public_id)
    <form wire:submit="saveCategory" class="flex items-center gap-2 py-1">
        <label for="cat-{{ $c->public_id }}" class="sr-only">{{ $t('name') }}</label>
        <input id="cat-{{ $c->public_id }}" type="text" wire:model="catName" maxlength="40" class="h-10 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none" autofocus>
        <x-ui.button type="submit" class="h-10 px-3">{{ __('finance::finance.settings.form.save') }}</x-ui.button>
        <x-ui.button variant="ghost" wire:click="closeCategory" class="h-10 px-3">{{ __('finance::finance.cancel') }}</x-ui.button>
    </form>
@else
    <div class="flex min-h-10 flex-wrap items-center gap-x-3 gap-y-1">
        <span @class(['min-w-[9rem] flex-1 break-words', 'font-extrabold' => $isGroup, 'font-semibold' => ! $isGroup, 'text-ink-muted line-through' => $c->isArchived()])>{{ $c->title() }}</span>
        @if ($c->isPending())
            <span class="rounded-full bg-warning-soft px-2 py-0.5 text-[12px] font-bold text-warning">{{ $t('proposed_by', ['name' => $proposers[$c->proposed_by] ?? '']) }}</span>
            <button type="button" wire:click="reviewCategory('{{ $c->public_id }}', 'keep')" class="text-[14px] font-bold text-brand-ink hover:underline">{{ $t('keep') }}</button>
        @endif
        @unless ($c->isArchived())
            <label class="flex items-center gap-1.5 text-[13px] text-ink-muted">
                <span class="sr-only">{{ $t('ledger_for', ['category' => $c->title()]) }}</span>
                <input type="text" inputmode="numeric" maxlength="12" value="{{ $c->ledger_account }}" placeholder="{{ $t('ledger') }}"
                       wire:change="setLedgerAccount('{{ $c->public_id }}', $event.target.value)"
                       class="h-9 w-[5.5rem] rounded-sm border border-line-control bg-surface px-2 text-right text-[14px] tabular-nums focus:border-ink focus:outline-none">
            </label>
        @endunless
        @if ($c->isArchived())
            <button type="button" wire:click="reviewCategory('{{ $c->public_id }}', 'restore')" class="text-[14px] font-bold text-brand-ink hover:underline">{{ $t('restore') }}</button>
        @else
            <button type="button" wire:click="editCategory('{{ $c->public_id }}')" class="text-[14px] font-semibold text-ink-muted hover:text-ink hover:underline">{{ $t('rename') }}</button>
            <button type="button" wire:click="reviewCategory('{{ $c->public_id }}', 'archive')" class="text-[14px] font-semibold text-ink-muted hover:text-ink hover:underline">{{ $t('archive') }}</button>
        @endif
    </div>
@endif
