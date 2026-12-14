<div class="grid min-w-0 grid-cols-1 gap-6">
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
        {{-- Grand champ de recherche du comptoir : ouvre la barre de commande (Ctrl+K), avec ce qui est tapé. --}}
        <button type="button" x-data
                x-on:click="$dispatch('ng-command')"
                x-on:keydown="if ($event.key.length === 1 && ! $event.ctrlKey && ! $event.metaKey && ! $event.altKey) { $event.preventDefault(); $dispatch('ng-command', { term: $event.key }) }"
                @if ($kind === \App\Support\Home\HomeKind::Desk) x-init="$el.focus({ preventScroll: true })" @endif
                class="ng-press flex h-14 w-full min-w-0 items-center gap-3 rounded-md border border-line-control bg-surface pl-4 pr-2 text-left text-[17px] text-ink-muted shadow-[0_1px_2px_rgba(0,0,0,.04)] hover:border-ink focus:border-ink focus:outline-none focus:ring-2 focus:ring-focus/30">
            <x-ui.icon name="search" :size="22" />
            <span class="min-w-0 flex-1 truncate">{{ __('shell::shell.home.search_placeholder') }}</span>
            @include('shell::partials.keys', ['keys' => ['mod', 'k'], 'class' => 'hidden sm:inline-flex'])
        </button>
    @endif

    <div @class(['grid items-start gap-4', 'lg:grid-cols-[minmax(0,1fr)_minmax(300px,360px)]' => $side !== []])>
        <div class="grid min-w-0 gap-4">
            @if ($canSearch && $kind === \App\Support\Home\HomeKind::Desk)
                {{-- Au comptoir, la fiche du dernier scan est posée en haut de la page. --}}
                <livewire:shell.scan inline key="home-scan" />
            @endif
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
