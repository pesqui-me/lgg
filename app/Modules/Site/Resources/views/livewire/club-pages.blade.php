{{-- Studio : la page publique de chaque club (repère, position, affluence). --}}
<x-ui.card :title="__('site::site.studio.clubs.title')">
    <p class="-mt-2 mb-5 text-sm text-ink-muted">{{ __('site::site.studio.clubs.intro') }}</p>
    @forelse ($directory as $club)
        <form wire:submit="save({{ $club->id }})" wire:key="club-page-{{ $club->id }}" class="grid gap-4 border-t border-line py-5 first-of-type:border-t-0 first-of-type:pt-0">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="text-[17px] font-bold">{{ $club->name }}</h3>
                <a href="{{ route('site.club', strtolower($club->code)) }}" target="_blank" rel="noopener" class="text-sm font-semibold text-brand-ink hover:underline">{{ __('site::site.studio.clubs.view') }}</a>
            </div>
            <div class="grid gap-1.5">
                <label for="lm-{{ $club->id }}-{{ $main }}" class="text-[13px] font-semibold tracking-wide">{{ __('site::site.studio.clubs.landmark') }}</label>
                <input id="lm-{{ $club->id }}-{{ $main }}" type="text" wire:model="clubs.{{ $club->id }}.landmark.{{ $main }}" maxlength="160" placeholder="{{ __('site::site.studio.clubs.landmark_placeholder') }}" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                <details class="text-sm">
                    <summary class="cursor-pointer font-semibold text-ink-muted">{{ __('site::site.studio.clubs.other_languages') }}</summary>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach ($locales as $loc)
                            @continue($loc === $main)
                            <div class="grid gap-1">
                                <label for="lm-{{ $club->id }}-{{ $loc }}" class="text-xs font-semibold uppercase text-ink-muted">{{ __('organization::organization.locales.'.$loc) }}</label>
                                <input id="lm-{{ $club->id }}-{{ $loc }}" type="text" wire:model="clubs.{{ $club->id }}.landmark.{{ $loc }}" maxlength="160" class="h-10 rounded-sm border border-line-control bg-surface px-3 text-base">
                            </div>
                        @endforeach
                    </div>
                </details>
            </div>
            <div class="grid gap-1.5">
                <label for="pos-{{ $club->id }}" class="text-[13px] font-semibold tracking-wide">{{ __('site::site.studio.clubs.position') }}</label>
                <input id="pos-{{ $club->id }}" type="text" inputmode="decimal" autocomplete="off" wire:model="clubs.{{ $club->id }}.position" placeholder="6.4174, 2.3424" class="h-11 max-w-md rounded-sm border border-line-control bg-surface px-3 text-base">
                <p class="text-sm text-ink-muted">{{ __('site::site.studio.clubs.position_hint') }}</p>
                @error('clubs.'.$club->id.'.position') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <label class="flex cursor-pointer items-start gap-3">
                <input type="checkbox" wire:model="clubs.{{ $club->id }}.crowd" class="mt-1 size-4 accent-[var(--ng-brand)]">
                <span class="grid gap-0.5">
                    <span class="font-semibold">{{ __('site::site.studio.clubs.crowd') }}</span>
                    <span class="text-sm text-ink-muted">{{ __('site::site.studio.clubs.crowd_hint') }}</span>
                </span>
            </label>
            <div class="grid gap-1.5">
                <label for="hours-{{ $club->id }}" class="text-[13px] font-semibold tracking-wide">{{ __('site::site.studio.clubs.hours') }}</label>
                <div class="flex items-center gap-2">
                    <input id="hours-{{ $club->id }}" type="number" inputmode="numeric" min="2" max="168" wire:model="clubs.{{ $club->id }}.hours" class="h-11 w-24 rounded-sm border border-line-control bg-surface px-3 text-base tabular-nums">
                    <span class="text-sm text-ink-muted">{{ __('site::site.studio.clubs.hours_unit') }}</span>
                </div>
                <p class="text-sm text-ink-muted">{{ __('site::site.studio.clubs.hours_hint') }}</p>
                @error('clubs.'.$club->id.'.hours') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="save({{ $club->id }})">{{ __('site::site.studio.save') }}</x-ui.button>
                @if ($savedClub === $club->id)
                    <p role="status" class="text-sm font-semibold text-success">{{ __('site::site.studio.saved') }}</p>
                @endif
            </div>
        </form>
    @empty
        <p class="text-sm text-ink-muted">{{ __('site::site.home.no_club') }}</p>
    @endforelse
</x-ui.card>
