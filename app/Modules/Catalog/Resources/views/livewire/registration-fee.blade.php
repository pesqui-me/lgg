{{-- Réglages › Frais d'inscription (direction) : par succursale, oui ou non, et le montant. --}}
@php
    $f = fn (string $key, array $replace = []): string => __('catalog::catalog.fee.'.$key, $replace);
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink disabled:cursor-progress focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="grid max-w-[62ch] gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $f('title') }}</h1>
        <p class="text-ink-muted">{{ $f('intro') }}</p>
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex max-w-[880px] items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0 text-success" />{{ $notice }}
        </p>
    @endif

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="grid grid-cols-1 gap-4">
            @forelse ($rows as $row)
                @php
                    $id = $row['branch']->id;
                @endphp
                <section wire:key="fee-branch-{{ $id }}" aria-labelledby="fee-branch-{{ $id }}" class="grid grid-cols-1 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
                    <div class="flex items-start gap-3.5">
                        <button type="button" role="switch" id="fee-on-{{ $id }}" aria-checked="{{ $row['open'] ? 'true' : 'false' }}" aria-labelledby="fee-branch-{{ $id }}" aria-describedby="fee-state-{{ $id }}"
                                wire:click="toggle({{ $id }})" wire:loading.attr="disabled" wire:target="toggle({{ $id }})" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                        <div class="min-w-0 flex-1">
                            <h2 id="fee-branch-{{ $id }}" class="text-[19px] font-extrabold leading-tight">{{ $row['branch']->name }}</h2>
                            <p id="fee-state-{{ $id }}" class="mt-0.5 text-[14px] text-ink-muted">
                                @if ($row['on'])
                                    {{ $f('state_on', ['amount' => $row['fee']->format($locale)]) }}
                                @elseif ($row['open'])
                                    {{ $f('state_opening') }}
                                @else
                                    {{ $f('state_off') }}
                                @endif
                            </p>
                        </div>
                        @if ($row['on'])
                            <span class="hidden shrink-0 rounded-full bg-success-soft px-2.5 py-1 text-[13px] font-bold text-success sm:inline-flex">{{ $f('badge_on') }}</span>
                        @endif
                    </div>

                    @if ($row['open'])
                        <div class="grid grid-cols-1 gap-4 border-t border-line pt-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,17rem)] sm:items-start">
                            <div class="grid content-start gap-1.5">
                                <label for="fee-amount-{{ $id }}" class="text-[13px] font-bold tracking-wide">{{ $f('amount') }}</label>
                                <div class="flex flex-wrap gap-2.5">
                                    <span @class(['flex h-12 w-40 items-center rounded-sm border bg-surface focus-within:border-ink', 'border-danger' => $errorBranch === $id, 'border-line-control' => $errorBranch !== $id])>
                                        <input id="fee-amount-{{ $id }}" type="text" inputmode="decimal" autocomplete="off" wire:model="amounts.{{ $id }}" wire:keydown.enter.prevent="save({{ $id }})" placeholder="5 000"
                                               @if ($errorBranch === $id) aria-invalid="true" aria-describedby="fee-error-{{ $id }}" @endif
                                               @if ($row['open'] && ! $row['on']) x-init="$nextTick(() => $el.focus())" @endif
                                               class="h-full w-full min-w-0 bg-transparent px-3 text-right text-[17px] font-bold tabular-nums outline-none">
                                        <span class="whitespace-nowrap pr-3 text-[13px] font-semibold text-ink-muted">{{ $symbol }}</span>
                                    </span>
                                    <button type="button" wire:click="save({{ $id }})" wire:loading.attr="disabled" wire:target="save({{ $id }})"
                                            class="ng-press inline-flex h-12 items-center gap-2 rounded-sm bg-ink px-4 text-[15px] font-bold text-ink-inverse disabled:opacity-60">
                                        <x-ui.icon name="check" :size="18" :stroke="2.25" />{{ $row['on'] ? $f('save') : $f('turn_on') }}
                                    </button>
                                </div>
                                @if ($errorBranch === $id && $error !== '')
                                    <p id="fee-error-{{ $id }}" role="alert" class="flex items-center gap-1.5 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
                                @else
                                    <p class="text-[13px] text-ink-muted">{{ $f('amount_hint') }}</p>
                                @endif
                            </div>

                            {{-- Ce que le nouveau client voit sur son reçu --}}
                            @if ($row['example'] !== null)
                                @php
                                    $offerPrice = $row['example']->price;
                                    $feeAmount = $row['fee'] ?? null;
                                @endphp
                                <figure class="rounded-sm border border-dashed border-line-control bg-surface-sunken/50 p-3.5 text-[14px]">
                                    <figcaption class="mb-2 text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $f('receipt_title') }}</figcaption>
                                    <dl class="grid gap-1 tabular-nums">
                                        <div class="flex items-baseline justify-between gap-3"><dt class="min-w-0 break-words">{{ $row['example']->name }}</dt><dd class="shrink-0 text-right">{{ $offerPrice->format($locale) }}</dd></div>
                                        <div class="flex items-baseline justify-between gap-3 font-semibold"><dt>{{ $f('label') }}</dt><dd class="shrink-0 text-right">{{ $feeAmount !== null ? $feeAmount->format($locale) : '…' }}</dd></div>
                                        <div class="flex items-baseline justify-between gap-3 border-t border-line pt-1 font-bold"><dt>{{ $f('receipt_total') }}</dt><dd class="shrink-0 text-right">{{ $feeAmount !== null ? $offerPrice->plus($feeAmount)->format($locale) : '…' }}</dd></div>
                                    </dl>
                                </figure>
                            @endif
                        </div>
                    @endif
                </section>
            @empty
                <p class="rounded-md border border-line bg-surface p-6 text-ink-muted">{{ $f('no_branch') }}</p>
            @endforelse
        </div>

        <aside class="grid grid-cols-1 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5" aria-labelledby="fee-how">
            <h2 id="fee-how" class="text-[17px] font-extrabold">{{ $f('how_title') }}</h2>
            <ul class="grid gap-3.5 text-[14px]">
                <li class="flex items-start gap-2.5"><x-ui.icon name="user-plus" :size="18" class="mt-0.5 shrink-0 text-ink-muted" /><span>{{ $f('how_who') }}</span></li>
                <li class="flex items-start gap-2.5"><x-ui.icon name="receipt" :size="18" class="mt-0.5 shrink-0 text-ink-muted" /><span>{{ $f('how_where') }}</span></li>
                <li class="flex items-start gap-2.5"><x-ui.icon name="percent" :size="18" class="mt-0.5 shrink-0 text-ink-muted" /><span>{{ $f('how_promo') }}</span></li>
            </ul>
            <a href="{{ route('catalog.promotions.create') }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ $f('how_promo_link') }}</a>
        </aside>
    </div>
</div>
