{{-- Trésorerie › Vue d'ensemble : le total disponible, ce qui est entré et sorti ce mois-ci, où est
     l'argent, ce qui attend (à accorder, à payer, budgets), les sorties par catégorie et l'export pour
     le comptable. Au téléphone, les blocs se rangent l'un sous l'autre et les salles se replient. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.overview.'.$key, $replace);
    $money = fn (int $minor): string => \App\Support\Money\Money::of($minor, $currency)->format($locale);
    $change = fn (int $now, int $before): ?int => \App\Modules\Finance\Queries\Overview::change($now, $before);
    $card = 'grid min-w-0 content-start gap-3 rounded-md border border-line bg-surface p-4 sm:p-5';
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none';
    $handTotal = array_sum(array_map(fn (array $h): int => $h['balance']->currency->code === $currency ? $h['balance']->amountMinor : 0, $hands));
    $maxCat = max(1, ...array_map(fn (array $r): int => max($r['amount'], $r['previous']), $categories ?: [['amount' => 1, 'previous' => 1]]));
    $prevMonth = $monthStart->subMonthNoOverflow();
    $period = $t('period', ['from' => 1, 'to' => $prevMonth->setDay(min($now->day, $prevMonth->daysInMonth))->locale($locale)->isoFormat('D MMMM')]);
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="grid gap-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ __('finance::finance.title') }}</h1>
            <p class="text-ink-muted">{{ $branchName !== null ? __('finance::finance.intro_branch', ['branch' => $branchName]) : __('finance::finance.intro') }}</p>
        </div>
        @include('finance::partials.tabs', ['current' => 'finance.overview'])
    </header>

    {{-- Le total et le mois en cours. --}}
    <section aria-labelledby="ov-total" class="grid grid-cols-2 gap-3 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)]">
        <div class="{{ $card }} col-span-2 lg:col-span-1">
            <h2 id="ov-total" class="text-[14px] font-semibold text-ink-muted">{{ $branchName !== null ? $t('total_branch', ['branch' => $branchName]) : $t('total') }}</h2>
            <p class="text-[34px] font-extrabold leading-none tabular-nums sm:text-[40px]">{{ $total->format($locale) }}</p>
            @if ($transitTotal->isPositive() || $handTotal > 0)
                <p class="text-[14px] text-ink-muted">
                    @if ($transitTotal->isPositive()){{ $t('in_transit', ['amount' => $transitTotal->format($locale)]) }}@endif
                    @if ($transitTotal->isPositive() && $handTotal > 0) · @endif
                    @if ($handTotal > 0){{ trans_choice('finance::finance.overview.in_hand', count($hands), ['amount' => $money($handTotal), 'count' => count($hands)]) }}@endif
                </p>
            @endif
        </div>
        @foreach (['in' => 'trending-up', 'out' => 'trending-down'] as $way => $icon)
            @php $pct = $change($flows[$way], $before[$way]); @endphp
            <div class="{{ $card }}">
                <h2 class="flex items-center gap-2 text-[14px] font-semibold text-ink-muted first-letter:uppercase"><x-ui.icon :name="$icon" :size="16" />{{ $t($way.'_title', ['month' => $monthStart->locale($locale)->isoFormat('MMMM')]) }}</h2>
                <p @class(['text-[20px] font-extrabold leading-none tabular-nums sm:text-[28px]', 'text-success' => $way === 'in'])>{{ $money($flows[$way]) }}</p>
                <p class="text-[13px] text-ink-muted">{{ $pct === null ? $t('no_compare') : $t('compare', ['pct' => ($pct > 0 ? '+' : ($pct < 0 ? "\u{2212}" : '')).abs($pct), 'period' => $period]) }}</p>
            </div>
        @endforeach
    </section>

    <livewire:finance.approvals />

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        {{-- Où est l'argent. --}}
        <section aria-labelledby="ov-where" class="{{ $card }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="ov-where" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="vault" :size="19" />{{ $t('where') }}</h2>
                <a href="{{ route('finance.index') }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ $t('all_accounts') }}</a>
            </div>
            @forelse ($groups as $group)
                <details wire:key="ov-g-{{ $group['key'] }}" class="group grid min-w-0 border-t border-line pt-2 first-of-type:border-t-0 first-of-type:pt-0"
                         x-data x-init="$el.open = window.matchMedia('(min-width: 1024px)').matches">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-sm px-1 hover:bg-surface-sunken">
                        <span class="flex items-center gap-2 text-[15px] font-extrabold">
                            <x-ui.icon name="chevron-right" :size="16" class="shrink-0 transition-transform group-open:rotate-90" />{{ $group['title'] }}
                        </span>
                        <span class="text-[15px] font-extrabold tabular-nums">{{ $group['total']?->format($locale) }}</span>
                    </summary>
                    <ul class="grid gap-0.5 pb-1">
                        @foreach ($group['accounts'] as $row)
                            @php $a = $row['account']; $note = $notes[$a->id] ?? null; @endphp
                            <li wire:key="ov-a-{{ $a->public_id }}">
                                <a href="{{ route('finance.index', ['compte' => $a->public_id]) }}" wire:navigate class="ng-press flex min-h-12 min-w-0 items-center gap-3 rounded-sm px-2 py-1 hover:bg-surface-sunken">
                                    <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full', 'bg-warning-soft text-warning' => $a->unsorted, 'bg-surface-sunken text-ink-muted' => ! $a->unsorted])>
                                        <x-ui.icon :name="$a->unsorted ? 'triangle-alert' : $a->kind->icon()" :size="16" />
                                    </span>
                                    <span class="grid min-w-0 flex-1">
                                        <span class="break-words text-[15px] font-semibold leading-tight">{{ $a->title() }}</span>
                                        @if ($note !== null)<span @class(['text-[13px]', 'font-semibold text-warning' => $note['warn'], 'text-ink-muted' => ! $note['warn']])>{{ $note['text'] }}</span>@endif
                                    </span>
                                    <span @class(['shrink-0 text-[15px] tabular-nums', 'text-danger' => $row['balance']->isNegative()])>{{ $row['balance']->format($locale) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @empty
                <p class="text-[14px] text-ink-muted">{{ $t('no_accounts') }}</p>
            @endforelse
            @if ($hands !== [])
                <div class="grid gap-1 rounded-sm bg-surface-sunken/60 p-3 lg:hidden">
                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('hands') }}</p>
                    @foreach ($hands as $h)
                        <a href="{{ route('finance.index', ['compte' => $h['account']->public_id]) }}" wire:navigate class="flex min-h-11 items-center justify-between gap-3">
                            <span class="grid min-w-0">
                                <span class="break-words text-[15px] font-semibold">{{ $h['account']->name?->in() }}@if ($h['account']->branch_id !== null)<span class="font-normal text-ink-muted"> · {{ $branchNames[$h['account']->branch_id] ?? '' }}</span>@endif</span>
                                @if ($h['days'] !== null)<span @class(['text-[13px]', 'font-semibold text-warning' => $h['days'] >= 2, 'text-ink-muted' => $h['days'] < 2])>{{ trans_choice('finance::finance.overview.note.held', $h['days'], ['count' => $h['days']]) }}</span>@endif
                            </span>
                            <span class="shrink-0 text-[15px] font-extrabold tabular-nums">{{ $h['balance']->format($locale) }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="grid min-w-0 gap-6">
            {{-- À payer bientôt. --}}
            <section aria-labelledby="ov-bills" class="{{ $card }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="ov-bills" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="calendar-clock" :size="19" />{{ $t('bills') }}</h2>
                    <a href="{{ route('finance.bills') }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ $t('see_all') }}</a>
                </div>
                @forelse ($bills as $b)
                    <a wire:key="ov-b-{{ $b->key() }}" href="{{ route('finance.bills', ['mois' => $b->month->format('Y-m')]) }}" wire:navigate class="flex min-h-11 items-center gap-3 border-t border-line pt-2 first-of-type:border-t-0 first-of-type:pt-0">
                        <span @class(['w-16 shrink-0 text-[14px] font-bold first-letter:uppercase', 'text-danger' => $b->state === \App\Modules\Finance\Data\Bill::LATE])>{{ $b->due->locale($locale)->isoFormat('ddd D') }}</span>
                        <span class="min-w-0 flex-1 break-words text-[15px] font-semibold">{{ $b->recurring->label }}<span class="font-normal text-ink-muted"> · {{ $branchNames[$b->recurring->branch_id] ?? '' }}</span></span>
                        <span class="shrink-0 text-[15px] tabular-nums">{{ $b->recurring->amount()->format($locale) }}</span>
                    </a>
                @empty
                    <p class="text-[14px] text-ink-muted">{{ $t('bills_none') }}</p>
                @endforelse
            </section>

            {{-- Budgets à surveiller. --}}
            <section aria-labelledby="ov-budgets" class="{{ $card }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="ov-budgets" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="gauge" :size="19" />{{ $t('budgets') }}</h2>
                    <a href="{{ route('finance.budgets') }}" wire:navigate class="text-[14px] font-bold text-brand-ink hover:underline">{{ $t('see_all') }}</a>
                </div>
                @forelse ($watch as $w)
                    @php $over = $w['spent'] > $w['budget']->amount_minor; @endphp
                    <div wire:key="ov-w-{{ $w['budget']->id }}" class="grid gap-1.5 border-t border-line pt-2 first-of-type:border-t-0 first-of-type:pt-0">
                        <p class="flex items-baseline justify-between gap-3">
                            <span class="min-w-0 break-words text-[15px] font-semibold">{{ $w['budget']->category?->title() }}<span class="font-normal text-ink-muted"> · {{ $branchNames[$w['budget']->branch_id] ?? '' }}</span></span>
                            <span @class(['shrink-0 text-[15px] font-extrabold tabular-nums', 'text-danger' => $over, 'text-warning' => ! $over])>{{ $w['pct'] }} %</span>
                        </p>
                        <span class="h-2 overflow-hidden rounded-full bg-surface-sunken" aria-hidden="true"><span @class(['block h-full rounded-full', 'bg-danger' => $over, 'bg-warning' => ! $over]) style="width: {{ min(100, $w['pct']) }}%"></span></span>
                        <p class="text-[13px] text-ink-muted">{{ $t('budget_line', ['spent' => $money($w['spent']), 'budget' => $money($w['budget']->amount_minor)]) }}</p>
                    </div>
                @empty
                    <p class="text-[14px] text-ink-muted">{{ $t('budgets_none') }}</p>
                @endforelse
            </section>

            {{-- L'export pour le comptable. --}}
            <section aria-labelledby="ov-export" class="{{ $card }}">
                <h2 id="ov-export" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="file-spreadsheet" :size="19" />{{ $t('export') }}</h2>
                <p class="text-[14px] text-ink-muted">{{ $branchName !== null ? $t('export_hint_branch', ['branch' => $branchName]) : $t('export_hint') }}</p>
                <form method="GET" action="{{ route('finance.export') }}" class="grid gap-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid min-w-0 gap-1.5">
                            <label for="export-from" class="text-[13px] font-semibold">{{ $t('export_from') }}</label>
                            <input id="export-from" name="du" type="date" value="{{ $monthStart->format('Y-m-d') }}" max="{{ $now->format('Y-m-d') }}" class="{{ $field }}">
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <label for="export-to" class="text-[13px] font-semibold">{{ $t('export_to') }}</label>
                            <input id="export-to" name="au" type="date" value="{{ $now->format('Y-m-d') }}" max="{{ $now->format('Y-m-d') }}" class="{{ $field }}">
                        </div>
                    </div>
                    <x-ui.button type="submit" variant="secondary" class="h-11 justify-self-start"><x-ui.icon name="download" :size="17" />{{ $t('export_go') }}</x-ui.button>
                    @if ($direction)
                        <p class="text-[13px] text-ink-muted">{{ $t('export_ledger') }} <a href="{{ route('settings.finance') }}" wire:navigate class="font-bold text-brand-ink hover:underline">{{ $t('export_ledger_link') }}</a></p>
                    @endif
                </form>
            </section>
        </div>
    </div>

    {{-- Les sorties par catégorie. --}}
    <section aria-labelledby="ov-cats" class="{{ $card }}">
        <div class="grid gap-1">
            <h2 id="ov-cats" class="flex items-center gap-2 text-[19px] font-extrabold first-letter:uppercase"><x-ui.icon name="chart-column" :size="19" />{{ $t('categories', ['month' => $monthStart->locale($locale)->isoFormat('MMMM')]) }}</h2>
            <p class="text-[13px] text-ink-muted">{{ $t('categories_hint', ['period' => $period]) }}</p>
        </div>
        @forelse ($categories as $r)
            <div wire:key="ov-c-{{ $r['category']->id }}" class="grid gap-1 sm:grid-cols-[minmax(10rem,16rem)_minmax(0,1fr)_7rem] sm:items-center sm:gap-4">
                <span class="min-w-0 break-words text-[15px] font-semibold">{{ $r['category']->title() }}</span>
                <span class="relative h-3 rounded-full bg-surface-sunken" aria-hidden="true">
                    <span class="absolute inset-y-0 left-0 rounded-full bg-brand" style="width: {{ round($r['amount'] * 100 / $maxCat, 1) }}%"></span>
                    @if ($r['previous'] > 0)<span class="absolute -inset-y-1 w-0.5 rounded bg-ink-muted" style="left: {{ round($r['previous'] * 100 / $maxCat, 1) }}%"></span>@endif
                </span>
                <span class="text-[15px] tabular-nums sm:text-right">{{ $money($r['amount']) }}<span class="sr-only"> · {{ $t('previous', ['amount' => $money($r['previous'])]) }}</span></span>
            </div>
        @empty
            <p class="text-[14px] text-ink-muted">{{ $t('categories_none') }}</p>
        @endforelse
    </section>
</div>
