@php use App\Modules\Catalog\Presenters\OfferTerms; @endphp
<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('catalog::catalog.list.title') }}</h1>
            <p class="mt-1 text-ink-muted">{{ __('catalog::catalog.list.intro') }}</p>
        </div>
        @if ($canManage)
            <a href="{{ route('catalog.offers.create') }}" wire:navigate class="inline-flex h-11 items-center rounded-sm bg-brand px-5 text-[15px] font-semibold text-on-brand hover:bg-brand-strong">{{ __('catalog::catalog.list.new') }}</a>
        @endif
    </div>

    <label class="inline-flex w-fit items-center gap-2 text-sm">
        <input type="checkbox" wire:model.live="showArchived" class="size-4 accent-[var(--ng-brand)]">
        {{ __('catalog::catalog.list.show_archived') }}
    </label>

    <x-ui.card flush>
        @if ($offers->isEmpty())
            <p class="p-6 text-ink-muted">{{ $showArchived ? __('catalog::catalog.list.empty_archived') : __('catalog::catalog.list.empty') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($offers as $offer)
                    @php
                        $price = $branchId !== null ? $offer->prices->firstWhere('branch_id', $branchId) : null;
                        $selling = $offer->prices->where('is_available', true)->count();
                    @endphp
                    <li wire:key="offer-{{ $offer->public_id }}" class="grid gap-3 px-4 py-4 sm:grid-cols-[1fr_auto] sm:items-center sm:px-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('catalog.offers.edit', $offer->public_id) }}" wire:navigate class="font-semibold hover:underline">{{ $offer->name->in() }}</a>
                                <x-ui.badge>{{ $offer->code }}</x-ui.badge>
                                <x-ui.badge tone="info">{{ OfferTerms::kind($offer->kind) }}</x-ui.badge>
                                @if (! $offer->is_public)
                                    <x-ui.badge tone="warning">{{ __('catalog::catalog.list.hidden') }}</x-ui.badge>
                                @endif
                                @if ($offer->all_branches_access)
                                    <x-ui.badge tone="brand">{{ __('catalog::catalog.list.all_branches') }}</x-ui.badge>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-ink-muted">{{ OfferTerms::describe($offer->kind, $offer->duration_value, $offer->duration_unit, $offer->sessions) }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                            @if ($branchId !== null)
                                @if ($price && $price->is_available)
                                    <span class="text-lg font-bold tabular-nums">{{ $price->price->format($locale) }}</span>
                                @elseif ($price)
                                    <x-ui.badge tone="warning">{{ __('catalog::catalog.list.paused') }}</x-ui.badge>
                                @else
                                    <x-ui.badge>{{ __('catalog::catalog.list.not_sold') }}</x-ui.badge>
                                @endif
                            @else
                                <span class="text-sm text-ink-muted">{{ trans_choice('catalog::catalog.list.sold_in', $selling, ['count' => $selling, 'total' => $branchCount]) }}</span>
                            @endif
                            @if ($canManage)
                                @if ($showArchived)
                                    <button type="button" wire:click="restore('{{ $offer->public_id }}')" class="text-sm font-medium text-brand-ink hover:underline">{{ __('catalog::catalog.list.restore') }}</button>
                                @else
                                    <button type="button" wire:click="archive('{{ $offer->public_id }}')" wire:confirm="{{ __('catalog::catalog.list.archive_confirm') }}" class="text-sm font-medium text-danger hover:underline">{{ __('catalog::catalog.list.archive') }}</button>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
