<div class="grid max-w-[880px] gap-6">
    <header class="grid gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ __('identity::station.admin.title') }}</h1>
        <p class="text-ink-muted">{{ __('identity::station.admin.intro') }}</p>
    </header>

    @if ($notice !== '')
        <p role="status" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="check" :size="18" :stroke="2" class="text-success" />{{ $notice }}
        </p>
    @endif

    @if ($canDeclare)
        <section class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:p-6" aria-labelledby="device-title">
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-sm bg-surface-sunken" aria-hidden="true"><x-ui.icon name="monitor-smartphone" /></span>
                <div class="grid gap-1">
                    <h2 id="device-title" class="text-xl font-bold leading-tight">{{ __('identity::station.admin.this_device') }}</h2>
                    <p class="text-[15px] leading-[1.45] text-ink-muted">
                        {{ $here ? __('identity::station.admin.already', ['name' => $here->name]) : __('identity::station.admin.declare_intro') }}
                    </p>
                </div>
            </div>

            @unless ($here)
                <form wire:submit="declare" class="grid gap-3.5 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate>
                    <div class="grid gap-1.5">
                        <label for="station-branch" class="text-sm font-semibold">{{ __('identity::station.admin.branch') }}</label>
                        <select id="station-branch" wire:model="branchId" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                            @foreach ($declarable as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('branchId') <p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-1.5">
                        <label for="station-name" class="text-sm font-semibold">{{ __('identity::station.admin.name') }}</label>
                        <input id="station-name" type="text" wire:model="name" maxlength="80"
                               class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base hover:border-ink-muted">
                        @error('name') <p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" wire:loading.attr="disabled" wire:target="declare"
                            class="ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome hover:bg-[#3a3a37] disabled:cursor-progress">
                        <x-ui.icon name="lock" :size="18" wire:loading.remove wire:target="declare" />
                        <x-ui.icon name="loader-circle" :size="18" :stroke="2" class="animate-spin" wire:loading wire:target="declare" />
                        {{ __('identity::station.admin.declare') }}
                    </button>
                </form>
            @endunless
        </section>

        <section class="overflow-hidden rounded-md border border-line bg-surface" aria-labelledby="list-title">
            <h2 id="list-title" class="border-b border-line px-4 py-4 text-xl font-bold leading-tight sm:px-6">{{ __('identity::station.admin.list_title') }}</h2>
            <ul class="divide-y divide-line" role="list">
                @forelse ($stations as $station)
                    <li wire:key="s-{{ $station->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3.5 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold">{{ $station->name }}@if ($here?->id === $station->id) <span class="ml-1 rounded-xs bg-brand-soft px-1.5 py-0.5 text-xs font-bold text-brand-ink">{{ __('identity::station.admin.this_device') }}</span>@endif</p>
                            <p class="text-sm text-ink-muted">
                                {{ $branchNames[$station->branch_id] ?? '' }} ·
                                @if ($station->last_used_at)
                                    {{ __('identity::station.admin.last_used', ['date' => $station->last_used_at->settings(['locale' => app()->getLocale()])->isoFormat('D MMM, H:mm')]) }}@if ($station->lastStaff) ({{ $station->lastStaff->name }})@endif
                                @else
                                    {{ __('identity::station.admin.never') }}
                                @endif
                            </p>
                        </div>
                        <button type="button" wire:click="revoke({{ $station->id }})"
                                wire:confirm="{{ __('identity::station.admin.revoke_confirm', ['name' => $station->name]) }}"
                                class="ng-press h-11 rounded-sm border border-line-control px-4 text-sm font-semibold hover:bg-surface-sunken">
                            {{ __('identity::station.admin.revoke') }}
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-4 text-ink-muted sm:px-6">{{ __('identity::station.admin.none') }}</li>
                @endforelse
            </ul>
        </section>
    @endif

    <section class="overflow-hidden rounded-md border border-line bg-surface" aria-labelledby="team-title">
        <div class="border-b border-line px-4 py-4 sm:px-6">
            <h2 id="team-title" class="text-xl font-bold leading-tight">{{ __('identity::station.admin.team_title') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('identity::station.admin.team_intro') }}</p>
        </div>
        <ul class="divide-y divide-line" role="list">
            @forelse ($team as $row)
                <li wire:key="t-{{ $row['staff']->public_id }}" class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-sm font-extrabold" aria-hidden="true">{{ \App\Modules\Identity\Queries\StationTeam::initials($row['staff']->name) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ $row['staff']->name }}</p>
                        <p class="truncate text-sm text-ink-muted">{{ __('identity::identity.roles.'.$row['role']->value) }} · {{ $branchNames[$row['branch_id']] ?? '' }}</p>
                    </div>
                    @if ($row['locked'])
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-danger-soft px-2.5 py-1 text-xs font-bold text-danger"><x-ui.icon name="lock" :size="14" :stroke="2" />{{ __('identity::station.admin.status_locked') }}</span>
                        <button type="button" wire:click="unlock('{{ $row['staff']->public_id }}')" class="ng-press h-11 rounded-sm bg-chrome px-4 text-sm font-semibold text-on-chrome hover:bg-[#3a3a37]">{{ __('identity::station.admin.unlock') }}</button>
                    @elseif ($row['has_pin'])
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-2.5 py-1 text-xs font-bold text-success"><x-ui.icon name="check" :size="14" :stroke="2.5" />{{ __('identity::station.admin.status_set') }}</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-surface-sunken px-2.5 py-1 text-xs font-bold text-ink-muted">{{ __('identity::station.admin.status_none') }}</span>
                    @endif
                    @if ($row['has_pin'])
                        <button type="button" wire:click="resetPin('{{ $row['staff']->public_id }}')" class="ng-press h-11 rounded-sm border border-line-control px-4 text-sm font-semibold hover:bg-surface-sunken">{{ __('identity::station.admin.reset') }}</button>
                    @endif
                </li>
            @empty
                <li class="px-4 py-4 text-ink-muted sm:px-6">{{ __('identity::station.admin.team_none') }}</li>
            @endforelse
        </ul>
    </section>
</div>
