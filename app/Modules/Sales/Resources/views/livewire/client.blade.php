<x-ui.card :title="__('sales::sales.panel.title')" flush>
    @if ($sales->isEmpty())
        <p class="px-4 py-4 text-ink-muted sm:px-6">{{ __('sales::sales.panel.none') }}</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($sales as $sale)
                @php($status = $sale->status())
                <li wire:key="cs-{{ $sale->public_id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6">
                    <span>
                        @if ($current === null || $current === $sale->branch_id)
                            <a href="{{ route('sales.show', $sale->public_id) }}" wire:navigate class="font-mono text-sm font-semibold text-brand-ink hover:underline">{{ $sale->reference($codes->code($sale->branch_id)) }}</a>
                        @else
                            <span class="font-mono text-sm font-semibold text-ink-muted">{{ $sale->reference($codes->code($sale->branch_id)) }}</span>
                        @endif
                        <span class="ml-2 text-sm text-ink-muted">{{ $sale->created_at->locale($locale)->isoFormat('L') }}</span>
                    </span>
                    <span class="flex items-center gap-3">
                        <span class="font-semibold tabular-nums">{{ $sale->total()->format($locale) }}</span>
                        <x-ui.badge :tone="$status->tone()">{{ $status->label() }}</x-ui.badge>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($canSell && $client)
        <div class="border-t border-line px-4 py-4 sm:px-6">
            <x-ui.button :href="route('sales.create', ['client' => $client->code])" wire:navigate variant="secondary">{{ __('sales::sales.panel.sell') }}</x-ui.button>
        </div>
    @endif
</x-ui.card>
