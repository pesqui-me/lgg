{{-- Tiroir « Sortie de caisse » : à droite sur ordinateur, en bas sur téléphone. Montant, pour quoi, motif,
     photo du justificatif ; au-delà du seuil, le gérant tape son code. Le bouton dit combien sort. --}}
@php
    $amountValue = null;
    $clean = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($outAmount));
    if (preg_match('/^\d+([.,]\d{1,2})?$/', $clean) === 1) {
        try {
            $amountValue = \App\Support\Money\Money::fromDecimal(str_replace(',', '.', $clean), $currency);
        } catch (\Throwable) {
            $amountValue = null;
        }
    }
    $ready = $amountValue !== null && $amountValue->isPositive() && mb_strlen(trim($outReason)) >= 3;
@endphp
<div wire:key="cash-out-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="out-title" x-on:keydown.escape.window="$wire.closeOut()">
    <form wire:submit="saveOut" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-[31rem] sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="out-title" class="text-xl font-extrabold">{{ $t('out_title') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ $t('out_intro') }}</p>
            </div>
            <button type="button" wire:click="closeOut" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('sales::sales.show.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            <fieldset>
                <legend class="{{ $label }}">{{ $t('out_amount') }}</legend>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($outAmounts as $a)
                        @php $picked = $amountValue !== null && $amountValue->amountMinor === $a['value']; @endphp
                        <button type="button" wire:key="oa-{{ $a['value'] }}" wire:click="pickOutAmount({{ $a['value'] }})" aria-pressed="{{ $picked ? 'true' : 'false' }}" class="{{ $chip }} {{ $picked ? $on : $off }}">{{ $a['label'] }}</button>
                    @endforeach
                </div>
                <label class="mt-2 block max-w-[12rem]">
                    <span class="sr-only">{{ $t('out_amount') }}</span>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="outAmount" autocomplete="off" placeholder="{{ $t('out_amount_other') }}" class="{{ $field }} text-[17px] font-bold tabular-nums">
                </label>
            </fieldset>

            <fieldset>
                <legend class="{{ $label }}">{{ $t('out_for') }}</legend>
                <div class="grid grid-cols-2 gap-1.5">
                    @foreach ($categories as $category)
                        <button type="button" wire:key="oc-{{ $category->key }}" wire:click="pickCategory('{{ $category->key }}')" aria-pressed="{{ $outCategory === $category->key ? 'true' : 'false' }}"
                                class="{{ $chip }} justify-start {{ $outCategory === $category->key ? $on : $off }}"><x-ui.icon :name="$category->icon()" :size="16" class="shrink-0" /><span class="min-w-0 text-start leading-tight [overflow-wrap:anywhere]">{{ $category->label() }}</span></button>
                    @endforeach
                </div>
            </fieldset>

            <label class="grid gap-1.5">
                <span class="text-[13px] font-bold tracking-wide">{{ $t('out_reason') }}</span>
                <input type="text" wire:model.live.debounce.400ms="outReason" maxlength="200" autocomplete="off" placeholder="{{ $t('out_reason_placeholder') }}" class="{{ $field }}">
            </label>

            <div class="grid gap-2">
                <p class="text-[13px] font-bold tracking-wide">{{ $t('out_photo') }}</p>
                @if ($outPhotoUrl !== null)
                    <div class="flex items-center gap-3 rounded-sm border border-line p-2.5">
                        <img src="{{ $outPhotoUrl }}" alt="{{ $t('out_photo') }}" class="size-16 shrink-0 rounded-[6px] object-cover">
                        <p class="min-w-0 flex-1 text-[14px] font-bold text-success"><x-ui.icon name="check" :size="15" class="inline align-[-2px]" /> {{ $t('out_photo_taken') }}</p>
                        <button type="button" wire:click="dropPhoto" class="ng-press h-9 rounded-sm px-2.5 text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $t('out_photo_again') }}</button>
                    </div>
                @else
                    <label class="ng-press flex h-12 cursor-pointer items-center justify-center gap-2 rounded-sm border-2 border-dashed border-line-control text-[15px] font-bold hover:border-ink">
                        <x-ui.icon name="camera" :size="19" />{{ $t('out_photo_take') }}
                        <input type="file" accept="image/*" capture="environment" wire:model="outPhoto" class="sr-only">
                    </label>
                    <p wire:loading wire:target="outPhoto" class="text-[13px] text-ink-muted">{{ $t('out_photo_sending') }}</p>
                @endif
                @error('outPhoto')<p role="alert" class="text-[13px] font-bold text-danger">{{ $message }}</p>@enderror
                <p class="text-[13px] text-ink-muted">{{ $t('out_photo_hint') }}</p>
            </div>

            @if ($amountValue !== null && $amountValue->greaterThan($outCode))
                <div class="grid gap-2 rounded-sm border border-line p-3">
                    @if (! $outNeedsCode)
                        <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="shield" :size="16" class="mt-0.5 shrink-0 text-ink-muted" /><span class="min-w-0">{{ $t('out_code_self', ['amount' => $outCode->format($locale)]) }}</span></p>
                    @elseif ($approvers === [])
                        <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="key-round" :size="16" class="mt-0.5 shrink-0 text-ink-muted" /><span class="min-w-0">{{ $t('out_no_manager') }}</span></p>
                    @else
                        <p class="flex items-center gap-2 text-[14px] font-extrabold"><x-ui.icon name="key-round" :size="16" />{{ $t('out_code_title', ['amount' => $outCode->format($locale)]) }}</p>
                        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9rem]">
                            <label class="sr-only" for="f-out-approver">{{ __('sales::sales.desk.change.manager_pick') }}</label>
                            <select id="f-out-approver" wire:model="approverId" class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                                <option value="">{{ __('sales::sales.desk.change.manager_pick') }}</option>
                                @foreach ($approvers as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <label class="sr-only" for="f-out-pin">{{ __('sales::sales.desk.change.pin') }}</label>
                            <input id="f-out-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" wire:model="approverPin" placeholder="{{ __('sales::sales.desk.change.pin') }}"
                                   class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-center text-[17px] tracking-[0.3em] placeholder:text-[14px] placeholder:tracking-normal focus:border-ink focus:outline-none">
                        </div>
                        <p class="text-[13px] text-ink-muted">{{ __('sales::sales.desk.disc.pin_hint') }}</p>
                    @endif
                    @if ($approvalError !== '')
                        <p role="alert" class="text-[13px] font-bold text-danger">{{ $approvalError }}</p>
                    @endif
                </div>
            @endif

            @if ($error !== '')
                <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2.5 text-[14px] font-semibold text-danger">{{ $error }}</p>
            @endif
        </div>

        <div class="border-t border-line px-5 py-4">
            <button type="submit" wire:loading.attr="disabled" wire:target="saveOut,outPhoto" @disabled(! $ready || ($outNeedsCode && $approvers === []))
                    class="ng-press h-[3.25rem] w-full rounded-sm bg-brand px-4 text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:bg-line disabled:text-ink-muted">
                {{ $amountValue !== null && $amountValue->isPositive() ? $t('out_submit', ['amount' => $amountValue->format($locale)]) : $t('out_submit_empty') }}
            </button>
        </div>
    </form>
</div>
