<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('clients::clients.list.title') }}</h1>
            <p class="mt-1 text-ink-muted">{{ __('clients::clients.list.intro') }}</p>
        </div>
        @if ($canManage)
            <x-ui.button :href="route('clients.create')" wire:navigate>{{ __('clients::clients.list.new') }}</x-ui.button>
        @endif
    </div>

    <div class="flex flex-wrap items-end gap-4">
        <div class="grid min-w-60 flex-1 gap-1.5">
            <label for="f-search" class="text-[13px] font-semibold tracking-wide">{{ __('clients::clients.list.search') }}</label>
            <input id="f-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('clients::clients.list.search_hint') }}" autofocus class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
        </div>
        <label class="inline-flex h-11 items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="showArchived" class="size-4 accent-[var(--ng-brand)]">
            {{ __('clients::clients.list.show_archived') }}
        </label>
    </div>

    <x-ui.card flush>
        @if ($clients->isEmpty())
            <p class="p-6 text-ink-muted">{{ $search !== '' ? __('clients::clients.list.no_match') : __('clients::clients.list.empty') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($clients as $client)
                    <li wire:key="client-{{ $client->public_id }}">
                        <a href="{{ route('clients.show', $client->public_id) }}" wire:navigate class="grid gap-1 px-4 py-3 hover:bg-surface-sunken sm:grid-cols-[8rem_1fr_auto] sm:items-center sm:gap-4 sm:px-6">
                            <span class="font-mono text-sm font-semibold tracking-wider text-ink-muted">{{ $client->code }}</span>
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $client->fullName() }}</span>
                                    @if ($client->convention && ! $client->convention->isArchived())<x-ui.partner :label="$client->convention->badge" :title="$client->convention->name->in()" :color="$client->convention->color" size="sm" />@endif
                                </span>
                                <span class="block truncate text-sm text-ink-muted">{{ collect([$client->phone, $client->email])->filter()->implode(' · ') }}</span>
                            </span>
                            <span class="text-sm text-ink-muted">{{ $branchNames[$client->home_branch_id] ?? '' }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <div>{{ $clients->links() }}</div>
</div>
