{{-- Les onglets de la Trésorerie : les comptes, les dépenses, ce qui est à payer. --}}
<nav aria-label="{{ __('finance::finance.title') }}" class="flex gap-1 overflow-x-auto border-b border-line">
    @foreach ([['finance.overview', 'finance::finance.tabs.overview', 'chart-column'], ['finance.index', 'finance::finance.tabs.accounts', 'vault'], ['finance.expenses', 'finance::finance.tabs.expenses', 'receipt'], ['finance.bills', 'finance::finance.tabs.bills', 'calendar-clock'], ['finance.budgets', 'finance::finance.tabs.budgets', 'gauge']] as [$route, $label, $icon])
        @php $on = request()->routeIs($route) || ($current ?? '') === $route; @endphp
        <a href="{{ route($route) }}" wire:navigate @if ($on) aria-current="page" @endif
           @class(['ng-press -mb-px inline-flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 text-[15px]', 'border-ink font-extrabold text-ink' => $on, 'border-transparent font-semibold text-ink-muted hover:text-ink' => ! $on])>
            <x-ui.icon :name="$icon" :size="17" />{{ __($label) }}
        </a>
    @endforeach
</nav>
