{{-- Trésorerie › Budgets : les budgets du mois, catégorie par catégorie et salle par salle, avec ce qui
     est dépensé en face. Facultatifs : un dépassement prévient, il ne bloque jamais. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.budgets.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $cols = match (count($ids)) {
        1 => 'sm:grid-cols-[minmax(11rem,1.1fr)_minmax(0,1fr)]',
        2 => 'sm:grid-cols-[minmax(11rem,1.1fr)_repeat(2,minmax(0,1fr))]',
        3 => 'sm:grid-cols-[minmax(11rem,1.1fr)_repeat(3,minmax(0,1fr))]',
        default => 'sm:grid-cols-[minmax(11rem,1.1fr)_repeat(4,minmax(0,1fr))]',
    };
    $several = count($ids) > 1;
    $gauge = function (int $used, int $planned, int $warn): array {
        $pct = \App\Modules\Finance\Queries\Budgets::percent($used, $planned);
        $state = $used > $planned ? 'over' : ($warn > 0 && $pct >= $warn ? 'warn' : 'ok');

        return [$pct, $state];
    };
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="grid gap-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ __('finance::finance.title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @include('finance::partials.tabs', ['current' => 'finance.budgets'])
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif

    <section aria-labelledby="budgets-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="budgets-title" class="text-[19px] font-extrabold first-letter:uppercase">{{ $t('month_title', ['month' => $monthStart->locale($locale)->isoFormat('MMMM YYYY')]) }}</h2>
            <div class="flex items-center gap-1">
                <button type="button" wire:click="$set('month', '{{ $prevMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('finance::finance.expenses.prev_month') }}"><x-ui.icon name="chevron-left" :size="18" /></button>
                <button type="button" wire:click="$set('month', '{{ $nextMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('finance::finance.expenses.next_month') }}"><x-ui.icon name="chevron-right" :size="18" /></button>
            </div>
        </div>
        <div class="-mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[14px] text-ink-muted">
            <span>{{ $t('hint') }}</span>
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-warning" aria-hidden="true"></span>{{ $t('legend_warn', ['pct' => $totals[$ids[0] ?? 0]['warn'] ?? 80]) }}</span>
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-danger" aria-hidden="true"></span>{{ $t('legend_over') }}</span>
        </div>
        @if ($errorField === 'cell' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif

        @if ($rows->isEmpty())
            <p class="rounded-sm bg-surface-sunken px-4 py-8 text-center text-ink-muted">{{ $direction ? $t('empty_direction') : $t('empty') }}</p>
        @else
            <div role="table" aria-labelledby="budgets-title" class="grid min-w-0">
                <div role="row" @class(['hidden gap-4 border-b border-line pb-2 text-[13px] font-bold uppercase tracking-wide text-ink-muted', 'sm:grid' => true, $cols])>
                    <span role="columnheader">{{ $t('category') }}</span>
                    @foreach ($ids as $id)
                        <span role="columnheader">{{ $branches[$id] ?? '' }}</span>
                    @endforeach
                </div>
                @foreach ($rows as $category)
                    <div role="row" wire:key="row-{{ $category->id }}" @class(['grid grid-cols-1 gap-3 border-b border-line py-3 sm:gap-4', $cols])>
                        <div role="rowheader" class="min-w-0">
                            <p class="break-words font-bold">{{ $category->title($locale) }}</p>
                            @if ($category->parent)<p class="text-[13px] text-ink-muted">{{ $category->parent->title($locale) }}</p>@else<p class="text-[13px] text-ink-muted">{{ $t('with_children') }}</p>@endif
                        </div>
                        @foreach ($ids as $id)
                            @php
                                $budget = $cells[$category->id][$id] ?? null;
                                $used = $spent[$id][$category->id] ?? 0;
                                $key = $id.':'.$category->public_id;
                            @endphp
                            <div role="cell" wire:key="cell-{{ $key }}" class="min-w-0">
                                @if ($several)<p class="text-[12px] font-bold uppercase tracking-wide text-ink-muted sm:hidden">{{ $branches[$id] ?? '' }}</p>@endif
                                @if ($cell === $key)
                                    <form wire:submit="save" class="grid gap-2">
                                        <label for="cell-amount" class="sr-only">{{ $t('amount_for', ['category' => $category->title($locale), 'branch' => $branches[$id] ?? '']) }}</label>
                                        <div class="flex items-center gap-2">
                                            <input id="cell-amount" type="text" wire:model="cellAmount" inputmode="numeric" autocomplete="off" autofocus class="{{ $field }} text-right font-bold tabular-nums" @if ($errorField === 'cell' && $error !== '') aria-invalid="true" @endif>
                                            <span class="shrink-0 text-[14px] font-semibold text-ink-muted">F</span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <x-ui.button type="submit" class="h-10"><x-ui.icon name="check" :size="16" />{{ $t('save') }}</x-ui.button>
                                            @if ($budget)<button type="button" wire:click="remove" class="h-10 text-[14px] font-bold text-danger hover:underline">{{ $t('remove') }}</button>@endif
                                            <button type="button" wire:click="$set('cell', '')" class="h-10 text-[14px] font-bold text-ink-muted hover:underline">{{ __('finance::finance.cancel') }}</button>
                                        </div>
                                    </form>
                                @elseif ($budget)
                                    @php [$pct, $state] = $gauge($used, $budget->amount_minor, $totals[$id]['warn']); @endphp
                                    <div @class(['grid gap-1.5 rounded-sm', 'ng-press -m-1.5 cursor-pointer p-1.5 hover:bg-surface-sunken' => $direction])
                                         @if ($direction) role="button" tabindex="0" wire:click="edit('{{ $key }}')" wire:keydown.enter="edit('{{ $key }}')" aria-label="{{ $t('edit_for', ['category' => $category->title($locale), 'branch' => $branches[$id] ?? '']) }}" @endif>
                                        <div class="flex items-baseline justify-between gap-2">
                                            <p class="min-w-0 text-[14px] tabular-nums"><span class="font-bold">{{ $money($used)->format($locale) }}</span> <span class="text-ink-muted">/ {{ $budget->amount()->format($locale) }}</span></p>
                                            <p @class(['shrink-0 text-[14px] font-extrabold tabular-nums', 'text-danger' => $state === 'over', 'text-warning' => $state === 'warn'])>{{ $pct }} %</p>
                                        </div>
                                        <div class="h-1.5 overflow-hidden rounded-full bg-surface-sunken" aria-hidden="true">
                                            <div @class(['h-full rounded-full', 'bg-danger' => $state === 'over', 'bg-warning' => $state === 'warn', 'bg-ink' => $state === 'ok']) style="width: {{ min($pct, 100) }}%"></div>
                                        </div>
                                        @if ($state === 'over')
                                            <p class="text-[13px] font-semibold text-danger">{{ $t('over_by', ['amount' => $money($used - $budget->amount_minor)->format($locale)]) }}</p>
                                        @endif
                                    </div>
                                @else
                                    <p class="text-[14px] text-ink-muted"><span class="tabular-nums">{{ $t('spent_no_budget', ['amount' => $money($used)->format($locale)]) }}</span></p>
                                    @if ($direction)
                                        <button type="button" wire:click="edit('{{ $key }}')" class="mt-1 flex items-center gap-1 text-[14px] font-bold text-brand-ink hover:underline"><x-ui.icon name="plus" :size="14" />{{ $t('set') }}</button>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
                <div role="row" @class(['grid grid-cols-1 gap-3 pt-3 sm:gap-4', $cols])>
                    <p role="rowheader" class="font-extrabold">{{ $t('total') }}</p>
                    @foreach ($ids as $id)
                        @php $tot = $totals[$id]; @endphp
                        <div role="cell" class="min-w-0 text-[14px]">
                            @if ($several)<p class="text-[12px] font-bold uppercase tracking-wide text-ink-muted sm:hidden">{{ $branches[$id] ?? '' }}</p>@endif
                            @if ($tot['empty'])
                                <p class="text-ink-muted">{{ $t('branch_none') }}</p>
                            @else
                                @php [$pct, $state] = $gauge($tot['spent'], $tot['budget'], $tot['warn']); @endphp
                                <p class="tabular-nums"><span class="font-extrabold">{{ $money($tot['spent'])->format($locale) }}</span> <span class="text-ink-muted">/ {{ $money($tot['budget'])->format($locale) }}</span> <span @class(['font-extrabold', 'text-danger' => $state === 'over', 'text-warning' => $state === 'warn'])>· {{ $pct }} %</span></p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($direction)
            <div class="flex flex-wrap items-end gap-3 border-t border-line pt-4">
                @if ($canCopy)
                    <x-ui.button variant="secondary" wire:click="copy('{{ $prevMonth }}')" class="h-11"><x-ui.icon name="copy" :size="16" />{{ $t('copy', ['month' => $monthStart->subMonth()->locale($locale)->isoFormat('MMMM')]) }}</x-ui.button>
                @endif
                @if ($choices->isNotEmpty())
                    <div class="grid min-w-0 gap-1.5">
                        <label for="budget-add" class="text-[13px] font-semibold">{{ $t('add') }}</label>
                        <select id="budget-add" wire:model.live="adding" class="{{ $field }} sm:w-80">
                            <option value="">{{ $t('add_pick') }}</option>
                            @foreach ($choices as $c)
                                <option value="{{ $c->public_id }}">{{ $c->parent ? '— '.$c->title($locale) : $c->title($locale) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
        @endif
        <p class="text-[13px] text-ink-muted">{{ $t('footer') }}</p>
    </section>
</div>
