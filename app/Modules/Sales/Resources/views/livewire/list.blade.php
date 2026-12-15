<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('sales::sales.list.title') }}</h1>
            <p class="mt-1 text-ink-muted">{{ __('sales::sales.list.intro') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sales.quotes') }}" wire:navigate class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:border-ink">
                <x-ui.icon name="file-text" :size="17" />{{ __('sales::sales.quote.list_link') }}@if ($openQuotes > 0)<span class="rounded-full bg-brand-soft px-2 text-[13px] text-brand-ink tabular-nums">{{ $openQuotes }}</span>@endif
            </a>
            @if ($canSell)
                <x-ui.button :href="route('sales.create')" wire:navigate>{{ __('sales::sales.list.new') }}</x-ui.button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="button" wire:click="shift(-1)" class="h-11 rounded-sm border border-line-control bg-surface px-3 hover:bg-surface-sunken" aria-label="{{ __('sales::sales.list.previous_day') }}">←</button>
        <input type="date" wire:model.live="day" aria-label="{{ __('sales::sales.list.day') }}" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
        <button type="button" wire:click="shift(1)" class="h-11 rounded-sm border border-line-control bg-surface px-3 hover:bg-surface-sunken" aria-label="{{ __('sales::sales.list.next_day') }}">→</button>
        <span class="ml-2 font-semibold first-letter:uppercase">{{ $isToday ? __('sales::sales.list.today') : $dayDate->locale($locale)->isoFormat('dddd LL') }}</span>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.card>
            <p class="text-[13px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('sales::sales.list.collected') }}</p>
            <p class="mt-1 text-2xl font-bold tabular-nums">{{ $total?->format($locale) ?? '—' }}</p>
            <p class="text-sm text-ink-muted">{{ trans_choice('sales::sales.list.count', $sales->count(), ['count' => $sales->count()]) }}</p>
        </x-ui.card>
        @foreach ($methods as $m)
            <x-ui.card>
                <p class="text-[13px] font-semibold uppercase tracking-wider text-ink-muted">{{ $m['label'] }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums">{{ $m['amount']->format($locale) }}</p>
            </x-ui.card>
        @endforeach
    </div>

    <x-ui.card flush>
        @if ($sales->isEmpty())
            <p class="p-6 text-ink-muted">{{ __('sales::sales.list.empty') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($sales as $sale)
                    @php($status = $sale->status())
                    <li wire:key="sale-{{ $sale->public_id }}">
                        <a href="{{ route('sales.show', $sale->public_id) }}" wire:navigate class="grid gap-1 px-4 py-3 hover:bg-surface-sunken sm:grid-cols-[9rem_4rem_minmax(0,1fr)_auto_7rem] sm:items-center sm:gap-4 sm:px-6">
                            <span class="font-mono text-sm font-semibold tracking-wider text-ink-muted">{{ $sale->reference($codes->code($sale->branch_id)) }}</span>
                            <span class="text-sm tabular-nums text-ink-muted">{{ $sale->created_at->setTimezone($tz($sale->branch_id))->format('H:i') }}</span>
                            <span class="min-w-0 truncate font-semibold">{{ $sale->person_id !== null ? ($names[$sale->person_id] ?? '') : __('sales::sales.walk_in.name') }}@if ($branchNames !== [])<span class="ml-2 text-sm font-normal text-ink-muted">{{ $branchNames[$sale->branch_id] ?? '' }}</span>@endif</span>
                            <span class="font-semibold tabular-nums sm:text-right">{{ $sale->total()->format($locale) }}</span>
                            <span class="sm:text-right"><x-ui.badge :tone="$status->tone()">{{ $status->label() }}</x-ui.badge></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
