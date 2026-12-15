{{-- Tiroir « Offrir des jours » : à droite sur ordinateur, en bas sur téléphone. Le gérant voit sa
     limite du mois et ce qu'il a déjà offert ; au-delà, le bouton devient « Demander à la direction ».
     Ce qui change (ou pourquoi c'est impossible) se lit avant de confirmer. --}}
@php
    $gt = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.gift.'.$key, $replace)) ?? '';
    $pt = fn (string $key, array $replace = []): string => __('entitlements::entitlements.pause.'.$key, $replace);
    $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $nb = fn (string $text): string => str_replace(' ', "\u{00A0}", $text);
    $room = $g['room'];
    $month = $room['month']->settings(['locale' => $locale])->isoFormat('MMMM');
    $blocked = $g['refusal'] !== null || $g['days'] < 1 || ($g['over'] && $g['pending']);
@endphp
<div wire:key="gift-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="gift-title" x-on:keydown.escape.window="$wire.close()">
    <form wire:submit="{{ $g['over'] ? 'askDirection' : 'gift' }}" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="gift-title" class="text-xl font-extrabold">{{ $gt('title') }}</h2>
                <p class="mt-0.5 truncate text-[13px] text-ink-muted">{{ $g['right']->offer_name }} · {{ $g['branch'] }}</p>
            </div>
            <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('entitlements::entitlements.actions.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $gt('days') }}</legend>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ([1, 2, 3, 5, 7] as $n)
                        <button type="button" wire:click="$set('giftDays', '{{ $n }}')" aria-pressed="{{ $g['days'] === $n ? 'true' : 'false' }}" class="{{ $chip }} {{ $g['days'] === $n ? $on : $off }}">{{ trans_choice('entitlements::entitlements.pause.days_chip', $n, ['count' => $n]) }}</button>
                    @endforeach
                    <label class="flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-sm focus-within:border-ink">
                        <span class="text-ink-muted">{{ $pt('days_other') }}</span>
                        <input type="number" inputmode="numeric" min="1" max="{{ \App\Modules\Entitlements\Actions\GiftDays::MAX_DAYS }}" wire:model.live.debounce.400ms="giftDays" class="w-14 [appearance:textfield] bg-transparent text-right font-bold tabular-nums outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                    </label>
                </div>
                <p class="text-[13px] text-ink-muted">
                    @if ($g['unlimited'])
                        {{ $gt('rule_direction') }}
                    @elseif ($room['max'] === 0)
                        {{ $gt('rule_none') }}
                    @else
                        {{ trans_choice('entitlements::entitlements.gift.rule', $room['max'], ['count' => $room['max'], 'branch' => $g['branch']]) }}
                        @if ($room['given'] > 0)
                            {{ trans_choice('entitlements::entitlements.gift.given', $room['given'], ['count' => $room['given'], 'month' => $month]) }}
                        @endif
                    @endif
                </p>
                @error('giftDays') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $gt('why') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($giftReasons as $why)
                        <button type="button" wire:click="$set('giftWhy', '{{ $why->value }}')" aria-pressed="{{ $giftWhy === $why->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $giftWhy === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                    @endforeach
                </div>
            </fieldset>

            <x-ui.input name="giftDetail" wire:model="giftDetail" :label="$g['needsDetail'] ? $gt('detail_required') : $gt('detail')" maxlength="255" />

            @if ($g['refusal'] !== null)
                <div role="alert" class="grid gap-1 rounded-sm border border-danger/40 bg-danger-soft p-4 text-[14px] text-danger">
                    <p class="font-extrabold">{{ $pt('blocked') }}</p>
                    <p>{{ $g['refusal'] }}</p>
                </div>
            @elseif ($g['over'])
                <div class="grid gap-1 rounded-sm border border-warning/50 bg-warning-soft p-4 text-[14px]" aria-live="polite">
                    <p class="font-extrabold text-warning">{{ $gt('over_title') }}</p>
                    @if ($g['pending'])
                        <p>{{ $gt('over_pending') }}</p>
                    @else
                        <p>{{ $room['given'] > 0 ? trans_choice('entitlements::entitlements.gift.over_given', $room['given'], ['count' => $room['given'], 'month' => $month, 'max' => $room['max']]) : $gt('over', ['max' => $room['max']]) }}</p>
                    @endif
                </div>
            @elseif ($g['preview'] !== null)
                @php $v = $g['preview']; @endphp
                <div class="grid gap-1.5 rounded-sm border border-line bg-surface-sunken/50 p-4 text-[14px]" aria-live="polite">
                    <p class="font-extrabold">{{ $pt('changes') }}</p>
                    <ul class="grid list-disc gap-1 pl-5 text-ink-muted marker:text-line-control">
                        @if ($v['newEnd'] !== null)
                            <li>{{ $pt('ends', ['offer' => $g['right']->offer_name, 'date' => $nb($v['newEnd']->settings(['locale' => $locale])->isoFormat('ddd D MMM')), 'old' => $nb($v['oldEnd']->settings(['locale' => $locale])->isoFormat('D MMM'))]) }}</li>
                        @endif
                        @foreach ($v['shifted'] as $f)
                            <li>{{ $pt('shifted', ['offer' => $f['name'], 'from' => $nb($f['from']->settings(['locale' => $locale])->isoFormat('D MMM')), 'to' => $f['to'] ? $nb($f['to']->settings(['locale' => $locale])->isoFormat('D MMM')) : '…']) }}</li>
                        @endforeach
                        <li>{{ $gt('no_money') }}</li>
                    </ul>
                </div>
            @endif
            @error('giftDetail') <p class="text-sm text-danger">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line px-5 py-4">
            <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
            <x-ui.button type="submit" :disabled="$blocked">
                @if ($g['over'])
                    <x-ui.icon name="send" :size="16" />{{ $gt('ask') }}
                @else
                    <x-ui.icon name="gift" :size="16" />{{ trans_choice('entitlements::entitlements.gift.confirm', max(1, $g['days']), ['count' => max(1, $g['days'])]) }}
                @endif
            </x-ui.button>
        </div>
    </form>
</div>
