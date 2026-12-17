{{-- Corriger une dépense : ce qui est faux, la bonne valeur, le motif ; et ce que NOGYM va ajouter
     (l'inverse de l'ancienne, puis la bonne). Rien n'est effacé. --}}
@php
    $c = fn (string $key, array $replace = []): string => __('finance::finance.correct.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $what = ['account' => $c('what_account'), 'category' => $c('what_category'), 'amount' => $c('what_amount'), 'date' => $c('what_date')];
@endphp
<form wire:submit="correct" class="mt-2 grid gap-3 rounded-sm border border-line-control p-3 sm:p-4" aria-labelledby="correct-title-{{ $e->public_id }}">
    <h3 id="correct-title-{{ $e->public_id }}" class="text-[16px] font-extrabold">{{ $c('title') }}</h3>
    <fieldset class="grid gap-1.5">
        <legend class="mb-1.5 text-[13px] font-semibold">{{ $c('what') }}</legend>
        <div class="flex flex-wrap gap-2">
            @foreach ($what as $k => $label)
                <label @class(['ng-press inline-flex h-10 cursor-pointer items-center rounded-sm border px-3 text-[14px] font-bold', 'border-ink bg-ink text-ink-inverse' => $cWhat === $k, 'border-line-control bg-surface' => $cWhat !== $k])>
                    <input type="radio" wire:model.live="cWhat" value="{{ $k }}" class="sr-only">{{ $label }}
                </label>
            @endforeach
        </div>
    </fieldset>
    <div class="grid gap-1.5 sm:max-w-md">
        @if ($cWhat === 'account')
            <label for="c-account" class="text-[13px] font-semibold">{{ $c('good_account') }}</label>
            <select id="c-account" wire:model.live="cAccount" class="{{ $field }}">
                @foreach ($correctAccounts as $a)
                    <option value="{{ $a->public_id }}">{{ $a->title() }}</option>
                @endforeach
            </select>
        @elseif ($cWhat === 'category')
            <label for="c-category" class="text-[13px] font-semibold">{{ $c('good_category') }}</label>
            <select id="c-category" wire:model.live="cCategory" class="{{ $field }}">
                @foreach ($correctCategories as $cat)
                    <option value="{{ $cat->public_id }}">{{ $cat->path($locale) }}</option>
                @endforeach
            </select>
        @elseif ($cWhat === 'amount')
            <label for="c-amount" class="text-[13px] font-semibold">{{ $c('good_amount') }}</label>
            <div class="flex items-center gap-2">
                <input id="c-amount" type="text" wire:model.live.debounce.400ms="cAmount" inputmode="numeric" autocomplete="off" class="{{ $field }} text-right font-bold tabular-nums" @if ($errorField === 'c_amount') aria-invalid="true" @endif>
                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">F</span>
            </div>
        @else
            <label for="c-date" class="text-[13px] font-semibold">{{ $c('good_date') }}</label>
            <input id="c-date" type="date" wire:model.live="cDate" max="{{ $today->format('Y-m-d') }}" class="{{ $field }}" @if ($errorField === 'c_date') aria-invalid="true" @endif>
        @endif
    </div>
    <div class="grid gap-1.5">
        <label for="c-reason" class="text-[13px] font-semibold">{{ $c('reason') }}</label>
        <input id="c-reason" type="text" wire:model="cReason" maxlength="255" autocomplete="off" placeholder="{{ $c('reason_placeholder') }}" class="{{ $field }}" @if ($errorField === 'c_reason') aria-invalid="true" @endif>
    </div>
    <p class="flex items-start gap-2 rounded-sm bg-surface-sunken px-3 py-2 text-[14px] text-ink-muted"><x-ui.icon name="history" :size="16" class="mt-0.5 shrink-0" />{{ $c('explain') }}</p>
    @if (in_array($errorField, ['correct', 'c_amount', 'c_date', 'c_reason', 'c_account', 'c_category', 'c_label', 'c_shares'], true) && $error !== '')
        <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
    @endif
    <div class="flex flex-wrap gap-2">
        <x-ui.button type="submit" class="h-11" wire:loading.attr="disabled" wire:target="correct"><x-ui.icon name="check" :size="16" />{{ $c('go') }}</x-ui.button>
        <x-ui.button variant="ghost" wire:click="$set('correcting', '')" class="h-11">{{ __('finance::finance.cancel') }}</x-ui.button>
    </div>
</form>
