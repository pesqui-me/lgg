<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('site::site.orders.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('site::site.orders.intro') }}</p>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-60 flex-1 gap-1.5">
            <label for="f-search" class="text-[13px] font-semibold tracking-wide">{{ __('site::site.orders.search') }}</label>
            <input id="f-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('site::site.orders.search_hint') }}" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
        </div>
        <div class="flex flex-wrap gap-1 rounded-sm border border-line bg-surface p-1" role="group" aria-label="{{ __('site::site.orders.filter') }}">
            @foreach (['paid', 'handled', 'pending', 'all'] as $f)
                <button type="button" wire:click="$set('filter', '{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}"
                    @class(['h-9 rounded-xs px-3 text-sm font-semibold', 'bg-brand-soft text-brand-ink' => $filter === $f, 'hover:bg-surface-sunken' => $filter !== $f])>{{ __('site::site.orders.filters.'.$f) }}</button>
            @endforeach
        </div>
    </div>

    @if ($error !== '')
        <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
    @endif

    <x-ui.card flush>
        @if ($orders->isEmpty())
            <p class="p-6 text-ink-muted">{{ __('site::site.orders.none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($orders as $order)
                    <li wire:key="order-{{ $order->public_id }}" class="grid gap-3 px-4 py-4 sm:grid-cols-[auto_1fr_auto] sm:items-center sm:px-6">
                        <span class="font-mono text-lg font-bold tracking-widest">{{ $order->code }}</span>
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $order->customer_name }} · <span class="font-normal">{{ $order->offer_name }}</span></p>
                            <p class="text-sm text-ink-muted">
                                {{ $order->customer_phone }} · {{ $order->customer_email }} · {{ $branchNames[$order->branch_id] ?? '' }} · {{ $order->created_at->setTimezone($timezones[$order->branch_id] ?? config('app.timezone'))->format('d/m/Y H:i') }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                            <span class="font-semibold tabular-nums">{{ $order->amount->format($locale) }}</span>
                            @if ($order->handled_at)
                                <x-ui.badge tone="success">{{ __('site::site.orders.status.handled') }}</x-ui.badge>
                            @elseif ($order->paid_at)
                                <x-ui.badge tone="brand">{{ __('site::site.orders.status.paid') }}</x-ui.badge>
                                <x-ui.button variant="secondary" wire:click="markHandled('{{ $order->public_id }}')" wire:loading.attr="disabled">{{ __('site::site.orders.mark_handled') }}</x-ui.button>
                            @else
                                <x-ui.badge>{{ __('site::site.orders.status.pending') }}</x-ui.badge>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
