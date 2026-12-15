{{-- Réglages › Abonnements › Fermeture exceptionnelle (direction) : les jours fermés et le motif, ce que chaque abonnement gagne avant de
     confirmer, puis les fermetures notées (celles à venir s'annulent jusqu'à la veille). --}}
@php
    $c = fn (string $key, array $replace = []): string => __('entitlements::entitlements.closures.'.$key, $replace);
    $chip = 'ng-press inline-flex min-h-10 items-center rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $dateField = 'h-11 min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] font-medium text-ink focus:border-ink focus:outline-none';
    $go = $preview !== null && $preview['rights'] > 0
        ? trans_choice('entitlements::entitlements.closures.go', $preview['rights'], ['count' => $preview['rights'], 'days' => $days])
        : $c('go_none');
@endphp
<section aria-labelledby="closures-title" class="grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        <div class="min-w-0 grow basis-80">
            <h2 id="closures-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="calendar-x" :size="18" />{{ $c('title') }}</h2>
            <p class="mt-1 text-[14px] text-ink-muted">{{ $c('intro') }}</p>
        </div>
        @if (! $open)
            <x-ui.button variant="dark" wire:click="toggle" class="h-11 px-4 text-[14px] font-extrabold">{{ $c('open') }}</x-ui.button>
        @endif
    </div>

    @if ($open)
        <form wire:submit="close" class="grid gap-4 rounded-md border border-line bg-surface-sunken/50 p-4">
            {{-- Chaque date reste avec son mot (« Fermé du », « au ») quand la ligne se coupe, au téléphone. --}}
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-2">
                <span class="inline-flex items-center gap-2.5">
                    <label for="closure-from" class="w-[4.75rem] shrink-0 text-[15px] font-bold sm:w-auto">{{ $c('from') }}</label>
                    <input id="closure-from" type="date" wire:model.live="from" min="{{ $min }}" max="{{ $max }}" class="{{ $dateField }}">
                </span>
                <span class="inline-flex items-center gap-2.5">
                    <label for="closure-to" class="w-[4.75rem] shrink-0 text-right text-[15px] font-bold sm:w-auto sm:text-left">{{ $c('to') }}</label>
                    <input id="closure-to" type="date" wire:model.live="to" min="{{ $from !== '' ? $from : $min }}" max="{{ $max }}" class="{{ $dateField }}">
                </span>
                {{-- Les dates en toutes lettres : le champ date suit la langue du navigateur, pas celle de la salle. --}}
                @if ($span !== null)
                    <span class="basis-full text-[14px] font-semibold text-ink-muted first-letter:uppercase sm:basis-auto sm:ps-1">{{ $span }}</span>
                @endif
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $c('reason') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($reasons as $why)
                        <button type="button" wire:click="$set('reason', '{{ $why->value }}')" aria-pressed="{{ $reason === $why->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $reason === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                    @endforeach
                </div>
            </fieldset>

            <div class="max-w-md">
                <x-ui.input name="detail" wire:model="detail" :label="$needsDetail ? $c('detail_required') : $c('detail')" :placeholder="$c('detail_placeholder')" maxlength="120" />
            </div>

            <div aria-live="polite">
                @if ($refusal !== null)
                    <p role="alert" class="flex items-start gap-2 rounded-sm border border-danger/40 bg-danger-soft px-3.5 py-3 text-[14px] font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" class="mt-px shrink-0" />{{ $refusal }}
                    </p>
                @elseif ($preview !== null)
                    <p class="text-[15px] leading-snug">
                        @if ($preview['rights'] > 0)
                            <b>{{ trans_choice('entitlements::entitlements.closures.preview_count', $preview['rights'], ['count' => $preview['rights']]) }}</b>
                            {{ trans_choice('entitlements::entitlements.closures.preview_rest', $preview['rights'], ['branch' => $branch, 'days' => $days]) }}
                        @else
                            {{ $c('preview_none', ['branch' => $branch]) }}
                        @endif
                        {{ $c('preview_note') }}
                    </p>
                @endif
            </div>

            @if ($error !== '')
                <p role="alert" class="flex items-start gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="mt-px shrink-0" />{{ $error }}</p>
            @endif

            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="secondary" wire:click="toggle" class="h-11 px-4 text-[14px]">{{ $c('cancel') }}</x-ui.button>
                <x-ui.button type="submit" :disabled="$refusal !== null || $preview === null" wire:loading.attr="disabled" wire:target="close" class="h-11 px-4 text-[14px] font-extrabold">{{ $go }}</x-ui.button>
            </div>
        </form>
    @endif

    @if ($done !== '')
        <p role="status" class="flex items-start gap-2.5 rounded-md bg-success-soft px-3.5 py-3 text-[15px] font-bold text-success">
            <x-ui.icon name="check" :size="18" :stroke="2" class="mt-px shrink-0" />{{ $done }}
        </p>
    @endif
    @if ($error !== '' && ! $open)
        <p role="alert" class="flex items-start gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="mt-px shrink-0" />{{ $error }}</p>
    @endif

    @if ($closures !== [])
        <div class="grid gap-1">
            <h3 class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $c('list_title') }}</h3>
            <ul class="grid">
                @foreach ($closures as $row)
                    <li wire:key="closure-{{ $row['id'] }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line py-3 last:border-b-0">
                        <div @class(['min-w-0 grow basis-64', 'opacity-60' => $row['cancelled']])>
                            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[15px] font-bold">
                                <span @class(['first-letter:uppercase', 'line-through' => $row['cancelled']])>{{ $row['dates'] }}</span>
                                @if ($row['cancelled'])
                                    <span class="rounded-full bg-surface-sunken px-2 py-0.5 text-[12px] font-bold text-ink-muted">{{ $c('cancelled_pill') }}</span>
                                @elseif ($row['upcoming'])
                                    <span class="rounded-full bg-brand-soft px-2 py-0.5 text-[12px] font-bold text-brand-ink">{{ $c('upcoming_pill') }}</span>
                                @endif
                            </p>
                            <p class="text-[14px] font-semibold">{{ $row['reason'] }}{{ $row['detail'] !== null ? ' ('.$row['detail'].')' : '' }}</p>
                            <p class="text-[13px] text-ink-muted">
                                {{ trans_choice('entitlements::entitlements.closures.row_effect', $row['rights'], ['count' => $row['rights'], 'days' => $row['days']]) }}
                                @if ($row['by'] !== null) · {{ $c('row_by', ['who' => $row['by'], 'date' => $row['on']]) }} @endif
                            </p>
                        </div>
                        @if ($row['cancellable'])
                            @if ($asking === $row['id'])
                                <div class="flex basis-full flex-wrap items-center gap-2 rounded-sm border border-warning/50 bg-warning-soft px-3 py-2.5" role="group" aria-label="{{ $c('cancel_closure') }}">
                                    <p class="min-w-0 grow basis-56 text-[14px]">{{ trans_choice('entitlements::entitlements.closures.cancel_ask', $row['rights'], ['count' => $row['rights']]) }}</p>
                                    <x-ui.button variant="secondary" wire:click="keep" class="h-9 px-3 text-[14px]">{{ $c('cancel_keep') }}</x-ui.button>
                                    <x-ui.button variant="danger" wire:click="cancel('{{ $row['id'] }}')" wire:loading.attr="disabled" wire:target="cancel" class="h-9 px-3 text-[14px] font-bold">{{ $c('cancel_yes') }}</x-ui.button>
                                </div>
                            @else
                                <button type="button" wire:click="ask('{{ $row['id'] }}')" class="ng-press inline-flex h-9 items-center rounded-sm px-3 text-[14px] font-bold text-danger hover:bg-danger-soft">{{ $c('cancel_closure') }}</button>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-[13px] text-ink-muted">{{ $c('list_hint') }}</p>
        </div>
    @endif
</section>
