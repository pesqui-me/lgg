<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            @if ($backToAll)
                <form method="POST" action="{{ route('branch.switch') }}" class="mb-2">
                    @csrf
                    <input type="hidden" name="branch" value="">
                    <button type="submit" class="ng-press -ml-2 inline-flex h-9 items-center gap-1 rounded-sm px-2 text-sm font-semibold text-ink-muted hover:bg-surface-sunken hover:text-ink">
                        <x-ui.icon name="chevron-left" :size="16" />{{ __('shell::shell.home.all_branches') }}
                    </button>
                </form>
            @endif
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed sm:text-[40px]">{{ $greeting }}</h1>
        </div>
        @if ($actions !== [])
            <div class="flex flex-wrap gap-2">
                @foreach ($actions as $action)
                    <x-ui.button :variant="$action['variant']" :href="$action['href']" wire:navigate>
                        <x-ui.icon :name="$action['icon']" :size="18" />{{ $action['label'] }}
                    </x-ui.button>
                @endforeach
            </div>
        @endif
    </div>

    @if ($canSearch)
        {{-- Recherche d'un client (nom, téléphone, code) ; la barre de commande Ctrl+K arrive ensuite. --}}
        <form method="GET" action="{{ route('clients.index') }}" role="search" class="relative">
            <label for="home-search" class="sr-only">{{ __('shell::shell.home.search_label') }}</label>
            <x-ui.icon name="search" :size="22" class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-ink-muted" />
            <input id="home-search" name="q" type="search" autocomplete="off" @if ($kind === \App\Support\Home\HomeKind::Desk) autofocus @endif
                   placeholder="{{ __('shell::shell.home.search_placeholder') }}"
                   class="h-14 w-full rounded-md border border-line-control bg-surface pl-12 pr-28 text-[17px] shadow-[0_1px_2px_rgba(0,0,0,.04)] placeholder:text-ink-muted focus:border-ink focus:outline-none focus:ring-2 focus:ring-focus/30">
            <button type="submit" class="ng-press absolute right-2 top-1/2 h-10 -translate-y-1/2 rounded-sm bg-chrome px-4 text-sm font-semibold text-on-chrome hover:bg-[#3a3a37]">
                {{ __('shell::shell.home.search_submit') }}
            </button>
        </form>
    @endif

    <div @class(['grid items-start gap-4', 'lg:grid-cols-[minmax(0,1fr)_minmax(300px,360px)]' => $side !== []])>
        <div class="grid min-w-0 gap-4">
            @foreach ($main as $panel)
                @livewire($panel->component, [], key('home-'.$panel->key))
            @endforeach
        </div>
        @if ($side !== [])
            <div class="grid min-w-0 gap-4">
                @foreach ($side as $panel)
                    @livewire($panel->component, [], key('home-'.$panel->key))
                @endforeach
            </div>
        @endif
    </div>
</div>
