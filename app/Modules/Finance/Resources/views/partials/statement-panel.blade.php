{{-- Relevé : le solde lu sur le téléphone ou sur le relevé, l'écart avec NOGYM calculé à mesure, et ce
     qu'on en fait : le laisser (on le retrouvera), le noter en frais, ou l'inscrire tel quel. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $gapText = $statementGap !== null && ! $statementGap->isZero() ? ($statementGap->isNegative() ? $statementGap->negate() : $statementGap)->format($locale) : '';
@endphp
<form wire:submit="saveStatement('')" class="grid gap-4 rounded-sm border border-line-control bg-surface-sunken/40 p-4" aria-labelledby="statement-title">
    <div class="flex items-center justify-between gap-3">
        <h3 id="statement-title" class="text-[17px] font-extrabold">{{ $t('statement.title') }}</h3>
        <button type="button" wire:click="closePanel" class="ng-press flex size-9 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('cancel') }}"><x-ui.icon name="x" :size="18" /></button>
    </div>
    <p class="text-[14px] text-ink-muted">{{ $t($acc->kind === \App\Modules\Finance\Enums\AccountKind::MobileMoney ? 'statement.hint_phone' : 'statement.hint_bank', ['expected' => $current['balance']->format($locale)]) }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid min-w-0 content-start gap-1.5">
            <label for="statement-amount" class="text-[13px] font-semibold">{{ $t('statement.read') }}</label>
            <div class="flex items-center gap-2">
                <input id="statement-amount" type="text" wire:model.live.debounce.400ms="statementAmount" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field }} min-w-0 text-right tabular-nums" @error('statementAmount') aria-invalid="true" @enderror>
                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">{{ $current['balance']->currency->code === 'XOF' ? 'F' : $current['balance']->currency->code }}</span>
            </div>
            @error('statementAmount')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@enderror
        </div>
        <div @class(['grid content-start gap-1 rounded-sm px-4 py-3', 'bg-success-soft' => $statementGap !== null && $statementGap->isZero(), 'bg-warning-soft' => $statementGap !== null && ! $statementGap->isZero(), 'bg-surface' => $statementGap === null]) aria-live="polite">
            @if ($statementGap === null)
                <span class="text-[13px] font-semibold text-ink-muted">{{ $t('count.gap') }}</span>
                <span class="text-[20px] font-extrabold text-ink-muted">—</span>
            @elseif ($statementGap->isZero())
                <span class="flex items-center gap-1.5 text-[17px] font-extrabold text-success"><x-ui.icon name="check" :size="18" />{{ $t('statement.agree') }}</span>
                <span class="text-[13px] text-success">{{ $t('statement.agree_text') }}</span>
            @else
                <span class="text-[17px] font-extrabold text-warning">{{ $t('statement.gap', ['amount' => ($statementGap->isNegative() ? "\u{2212}" : '+').$gapText]) }}</span>
                <span class="text-[13px] text-warning">{{ $statementGap->isNegative() ? $t('statement.less') : $t('statement.more') }}</span>
            @endif
        </div>
    </div>
    <div class="grid gap-1.5">
        <label for="statement-note" class="text-[13px] font-semibold">{{ $t('count.note') }}</label>
        <input id="statement-note" type="text" wire:model="statementNote" maxlength="255" autocomplete="off" placeholder="{{ $t('statement.note_placeholder') }}" class="{{ $field }}">
    </div>
    <div class="flex flex-wrap gap-2">
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveStatement"><x-ui.icon name="check" :size="18" />{{ $statementGap !== null && ! $statementGap->isZero() ? $t('statement.save_keep') : $t('statement.save') }}</x-ui.button>
        @if ($statementGap !== null && $statementGap->isNegative())
            <x-ui.button variant="secondary" wire:click="saveStatement('fee')" wire:loading.attr="disabled"><x-ui.icon name="receipt" :size="18" />{{ $t('statement.save_fee', ['amount' => $gapText]) }}</x-ui.button>
        @endif
        @if ($statementGap !== null && ! $statementGap->isZero() && $direction)
            <x-ui.button variant="ghost" wire:click="saveStatement('adjust')" wire:loading.attr="disabled">{{ $t('statement.save_adjust') }}</x-ui.button>
        @endif
        <x-ui.button variant="ghost" wire:click="closePanel">{{ $t('cancel') }}</x-ui.button>
    </div>
</form>
