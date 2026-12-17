{{-- Compter le coffre : ce qu'on trouve, l'écart avec le solde de NOGYM calculé à mesure, et une
     explication. L'écart s'inscrit comme une ligne : le solde redevient le réel. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
@endphp
<form wire:submit="count" class="grid gap-4 rounded-sm border border-line-control bg-surface-sunken/40 p-4" aria-labelledby="count-title">
    <div class="flex items-center justify-between gap-3">
        <h3 id="count-title" class="text-[17px] font-extrabold">{{ $t('count.title') }}</h3>
        <button type="button" wire:click="closePanel" class="ng-press flex size-9 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('cancel') }}"><x-ui.icon name="x" :size="18" /></button>
    </div>
    <p class="text-[14px] text-ink-muted">{{ $t('count.hint', ['expected' => $current['balance']->format($locale)]) }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid content-start gap-1.5">
            <label for="count-amount" class="text-[13px] font-semibold">{{ $t('count.found') }}</label>
            <div class="flex items-center gap-2">
                <input id="count-amount" type="text" wire:model.live.debounce.400ms="countAmount" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field }} min-w-0 text-right tabular-nums" @error('countAmount') aria-invalid="true" @enderror>
                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">{{ $current['balance']->currency->code === 'XOF' ? 'F' : $current['balance']->currency->code }}</span>
            </div>
            @error('countAmount')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="grid content-start gap-1 rounded-sm bg-surface px-4 py-3" aria-live="polite">
            <span class="text-[13px] font-semibold text-ink-muted">{{ $t('count.gap') }}</span>
            @if ($countGap === null)
                <span class="text-[20px] font-extrabold text-ink-muted">—</span>
            @elseif ($countGap->isZero())
                <span class="flex items-center gap-1.5 text-[20px] font-extrabold text-success"><x-ui.icon name="check" :size="18" />{{ $t('count.no_gap') }}</span>
            @else
                <span @class(['text-[20px] font-extrabold tabular-nums', 'text-danger' => $countGap->isNegative(), 'text-success' => $countGap->isPositive()])>{{ $countGap->isPositive() ? '+' : "\u{2212}" }}{{ ($countGap->isNegative() ? $countGap->negate() : $countGap)->format($locale) }}</span>
                <span class="text-[13px] text-ink-muted">{{ $countGap->isNegative() ? $t('count.missing') : $t('count.extra') }}</span>
            @endif
        </div>
    </div>
    <div class="grid gap-1.5">
        <label for="count-note" class="text-[13px] font-semibold">{{ $t('count.note') }}</label>
        <input id="count-note" type="text" wire:model="countNote" maxlength="255" autocomplete="off" placeholder="{{ $t('count.note_placeholder') }}" class="{{ $field }}">
    </div>
    <div class="flex flex-wrap gap-2">
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="count"><x-ui.icon name="check" :size="18" />{{ $t('count.submit') }}</x-ui.button>
        <x-ui.button variant="ghost" wire:click="closePanel">{{ $t('cancel') }}</x-ui.button>
    </div>
</form>
