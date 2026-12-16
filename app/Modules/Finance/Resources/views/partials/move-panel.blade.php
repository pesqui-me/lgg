{{-- Déposer l'« en main » ou faire un virement depuis le compte affiché : où va l'argent, combien,
     les frais à part, « pas encore arrivé ». Un solde qui passerait sous zéro est signalé, pas refusé. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $isHand = $acc->kind === \App\Modules\Finance\Enums\AccountKind::Hand;
@endphp
<form wire:submit="move" class="grid gap-4 rounded-sm border border-line-control bg-surface-sunken/40 p-4" aria-labelledby="move-title">
    <div class="flex items-center justify-between gap-3">
        <h3 id="move-title" class="text-[17px] font-extrabold">{{ $isHand ? $t('move.deposit_title') : $t('move.title') }}</h3>
        <button type="button" wire:click="closePanel" class="ng-press flex size-9 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('cancel') }}"><x-ui.icon name="x" :size="18" /></button>
    </div>
    @error('move')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $message }}</p>
    @enderror

    <fieldset class="grid gap-2">
        <legend class="mb-2 text-[13px] font-semibold">{{ $t('move.to') }}</legend>
        @if ($destinations->isEmpty())
            <p class="text-[14px] text-ink-muted">{{ $t('move.no_destination') }}</p>
        @endif
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($destinations as $d)
                <label wire:key="dest-{{ $d->public_id }}" @class(['ng-press flex min-h-14 min-w-0 cursor-pointer items-center gap-3 rounded-sm border bg-surface px-3 py-2', 'border-ink ring-1 ring-ink' => $moveTo === $d->public_id, 'border-line-control' => $moveTo !== $d->public_id])>
                    <input type="radio" wire:model.live="moveTo" value="{{ $d->public_id }}" class="sr-only">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon :name="$d->kind->icon()" :size="16" /></span>
                    <span class="min-w-0 flex-1 leading-tight">
                        <span class="block break-words font-bold">{{ $d->title() }}</span>
                        <span class="text-[13px] text-ink-muted">{{ $d->kind->label() }} · {{ $d->branch_id === null ? $t('common') : ($branchNames[$d->branch_id] ?? '') }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('moveTo')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@enderror
    </fieldset>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid content-start gap-1.5">
            <label for="move-amount" class="text-[13px] font-semibold">{{ $t('move.amount') }}</label>
            <div class="flex items-center gap-2">
                <input id="move-amount" type="text" wire:model.live.debounce.400ms="moveAmount" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field }} text-right tabular-nums" @error('moveAmount') aria-invalid="true" @enderror>
                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">{{ $current['balance']->currency->code === 'XOF' ? 'F' : $current['balance']->currency->code }}</span>
            </div>
            @if ($isHand && $current['balance']->isPositive())
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="quickAmount({{ $current['balance']->amountMinor }}, '{{ $acc->currency }}')" class="ng-press inline-flex min-h-9 items-center rounded-full border border-line-control bg-surface px-3 text-[13px] font-bold">{{ $t('move.all', ['amount' => $current['balance']->format($locale)]) }}</button>
                    @if (count($batches) > 1)
                        <button type="button" wire:click="quickAmount({{ $batches[0]['left'] }}, '{{ $acc->currency }}')" class="ng-press inline-flex min-h-9 items-center rounded-full border border-line-control bg-surface px-3 text-[13px] font-bold">{{ $t('move.oldest', ['amount' => \App\Support\Money\Money::of($batches[0]['left'], $acc->currency)->format($locale)]) }}</button>
                    @endif
                </div>
            @endif
            @error('moveAmount')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="grid content-start gap-1.5">
            <label for="move-fee" class="text-[13px] font-semibold">{{ $t('move.fee') }}</label>
            <div class="flex items-center gap-2">
                <input id="move-fee" type="text" wire:model.live.debounce.400ms="moveFee" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field }} text-right tabular-nums" @error('moveFee') aria-invalid="true" @enderror>
                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">{{ $current['balance']->currency->code === 'XOF' ? 'F' : $current['balance']->currency->code }}</span>
            </div>
            @error('moveFee')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@else<p class="text-[13px] text-ink-muted">{{ $t('move.fee_hint') }}</p>@enderror
        </div>
    </div>

    @if ($moveWarning !== null)
        <p role="status" class="flex items-start gap-2 rounded-sm border border-warning/40 bg-warning-soft px-4 py-3 text-[14px] font-semibold text-warning">
            <x-ui.icon name="triangle-alert" :size="18" class="mt-0.5 shrink-0" />{{ $t($isHand ? 'move.overdraw_hand' : 'move.overdraw', ['after' => $moveWarning->format($locale)]) }}
        </p>
    @endif

    <label class="flex cursor-pointer items-start gap-3">
        <input type="checkbox" wire:model="moveTransit" class="mt-1 size-5 shrink-0 accent-ink">
        <span><span class="block font-bold">{{ $t('move.transit') }}</span><span class="text-[13px] text-ink-muted">{{ $t('move.transit_hint') }}</span></span>
    </label>

    <div class="grid gap-1.5">
        <label for="move-note" class="text-[13px] font-semibold">{{ $t('move.note') }}</label>
        <input id="move-note" type="text" wire:model="moveNote" maxlength="255" autocomplete="off" placeholder="{{ $t('move.note_placeholder') }}" class="{{ $field }}">
    </div>

    <div class="flex flex-wrap gap-2">
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="move"><x-ui.icon name="arrow-right" :size="18" />{{ $isHand ? $t('move.deposit') : $t('move.submit') }}</x-ui.button>
        <x-ui.button variant="ghost" wire:click="closePanel">{{ $t('cancel') }}</x-ui.button>
    </div>
</form>
