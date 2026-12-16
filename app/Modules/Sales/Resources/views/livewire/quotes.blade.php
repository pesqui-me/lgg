{{-- Les pro-formas de la salle : en cours, vendus, expirés. Un pro-forma s'ouvre en A4 (imprimer, renvoyer, « Transformer en vente »). --}}
@php
    $t = fn (string $key, array $replace = []): string => __('sales::sales.quote.'.$key, $replace);
    $tones = ['open' => 'brand', 'sold' => 'success', 'expired' => 'neutral'];
@endphp
<div class="grid gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('sales.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('sales::sales.list.title') }}</a>
            <h1 class="mt-1 text-[30px] font-extrabold leading-none tracking-tight ng-condensed">{{ $t('list_title') }}</h1>
            <p class="mt-1.5 max-w-xl text-[15px] text-ink-muted">{{ $t('list_intro') }}</p>
        </div>
        @if ($canSell && $branchId !== null)
            <x-ui.button :href="route('sales.create')" wire:navigate>{{ $t('list_new') }}</x-ui.button>
        @endif
    </div>

    @if ($branchId === null)
        <x-ui.alert tone="warning">{{ __('sales::sales.desk.pick_branch') }}</x-ui.alert>
    @else
        <div role="group" aria-label="{{ $t('list_filter') }}" class="flex flex-wrap gap-1.5">
            @foreach (['open', 'sold', 'expired', 'all'] as $f)
                <button type="button" wire:key="qf-{{ $f }}" wire:click="pick('{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}"
                        @class(['ng-press inline-flex h-10 items-center gap-2 rounded-full border px-4 text-[14px] font-bold', 'border-ink bg-ink text-ink-inverse' => $filter === $f, 'border-line-control bg-surface hover:border-ink' => $filter !== $f])>
                    {{ $t('filter.'.$f) }}
                    @if ($f !== 'all')<span @class(['tabular-nums', 'opacity-70' => $filter !== $f])>{{ $counts[$f] }}</span>@endif
                </button>
            @endforeach
        </div>

        <x-ui.card flush>
            @if ($rows === [])
                <div class="grid justify-items-start gap-2 p-6">
                    <p class="text-[16px] font-bold">{{ $t('empty.'.$filter) }}</p>
                    <p class="max-w-lg text-[14px] text-ink-muted">{{ $t('empty_hint') }}</p>
                </div>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <li wire:key="q-{{ $row['quote']->public_id }}">
                            <a href="{{ route('sales.quote', $row['quote']->public_id) }}" class="grid gap-1 px-4 py-3.5 hover:bg-surface-sunken sm:grid-cols-[11rem_minmax(0,1fr)_auto_auto] sm:items-center sm:gap-4 sm:px-6">
                                <span class="font-mono text-sm font-semibold tracking-wider text-ink-muted whitespace-nowrap">{{ $row['reference'] }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-bold">{{ $row['quote']->customer_name }}</span>
                                    <span class="block truncate text-[13px] text-ink-muted">{{ collect([$row['client'] !== '' && $row['client'] !== $row['quote']->customer_name ? $t('for_client', ['name' => $row['client']]) : null, $t('made_on', ['date' => $row['date']])])->filter()->implode(' · ') }}</span>
                                </span>
                                <span class="font-extrabold tabular-nums whitespace-nowrap sm:text-right">{{ $row['quote']->total()->format($locale) }}</span>
                                <span class="sm:text-right">
                                    <x-ui.badge :tone="$tones[$row['state']]" class="whitespace-nowrap">{{ match ($row['state']) {
                                        'sold' => $t('state_sold', ['reference' => $row['saleRef']]),
                                        'expired' => $t('state_expired', ['date' => $row['until']]),
                                        default => $t('state_open', ['date' => $row['until']]),
                                    } }}</x-ui.badge>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    @endif
</div>
