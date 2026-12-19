<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('site::site.studio.title') }}</h1>
            <p class="mt-1 text-ink-muted">{{ __('site::site.studio.intro') }}</p>
        </div>
        <x-ui.button variant="secondary" :href="route('home')" target="_blank" rel="noopener">{{ __('site::site.studio.view') }}</x-ui.button>
    </div>

    @if (session('site.saved'))
        <x-ui.alert tone="success">{{ __('site::site.studio.saved') }}</x-ui.alert>
    @endif

    {{-- Ce que le visiteur fait en premier : le bouton principal et WhatsApp. --}}
    <x-ui.card :title="__('site::site.studio.buttons.title')">
        <form wire:submit="saveButtons" class="grid gap-6">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[13px] font-semibold tracking-wide">{{ __('site::site.studio.buttons.main') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Modules\Site\Queries\SiteButtons::ACTIONS as $action)
                        <label class="flex cursor-pointer items-start gap-3 rounded-sm border px-4 py-3 has-[:checked]:border-brand has-[:checked]:bg-brand-soft {{ $mainAction === $action ? 'border-brand' : 'border-line-control' }}">
                            <input type="radio" wire:model.live="mainAction" value="{{ $action }}" class="mt-1 accent-[var(--ng-brand)]">
                            <span class="grid gap-0.5">
                                <span class="font-semibold">{{ __('site::site.studio.buttons.'.$action) }}</span>
                                <span class="text-sm text-ink-muted">{{ __('site::site.studio.buttons.'.$action.'_hint') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="grid gap-3">
                <legend class="mb-1 text-[13px] font-semibold tracking-wide">{{ __('site::site.studio.buttons.whatsapp') }}</legend>
                <p class="-mt-1 text-sm text-ink-muted">{{ __('site::site.studio.buttons.whatsapp_hint') }}</p>
                @forelse ($clubs as $club)
                    <div class="grid gap-1.5 sm:grid-cols-[12rem_minmax(0,20rem)] sm:items-center">
                        <label for="wa-{{ $club->id }}" class="font-semibold">{{ $club->name }}</label>
                        <input id="wa-{{ $club->id }}" type="tel" inputmode="tel" autocomplete="off" wire:model="whatsapp.{{ $club->id }}" placeholder="+229 01 96 12 34 56" maxlength="40" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                    </div>
                @empty
                    <p class="text-sm text-ink-muted">{{ __('site::site.home.no_club') }}</p>
                @endforelse
                @error('whatsapp') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveButtons">{{ __('site::site.studio.save') }}</x-ui.button>
                @if (session('site.buttons_saved'))
                    <p role="status" class="text-sm font-semibold text-success">{{ __('site::site.studio.saved') }}</p>
                @endif
            </div>
        </form>
    </x-ui.card>

    {{-- Les deux logos se changent dans Entreprise ; le site prend la version pour fond sombre. --}}
    <x-ui.card :title="__('site::site.studio.logos.title')">
        <div class="flex flex-wrap items-center gap-4">
            <div class="flex h-16 w-40 items-center justify-center rounded-sm border border-line bg-surface-sunken p-2">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="max-h-full max-w-full object-contain">
                @else
                    <span class="font-black italic ng-condensed">{{ $brand->name }}</span>
                @endif
            </div>
            <div class="flex h-16 w-40 items-center justify-center rounded-sm border border-ink bg-[#0e0e0d] p-2 text-[#f4f2ec]">
                @if ($brand->logoOnDark())
                    <img src="{{ $brand->logoOnDark() }}" alt="{{ $brand->name }}" class="max-h-full max-w-full object-contain">
                @else
                    <span class="font-black italic ng-condensed">{{ $brand->name }}</span>
                @endif
            </div>
            <div class="grid gap-1">
                <p class="text-sm text-ink-muted">{{ $brand->logoDarkUrl ? __('site::site.studio.logos.both') : __('site::site.studio.logos.missing_dark') }}</p>
                @can('organization.manage_settings')
                    <a href="{{ route('organization.profile') }}" class="text-sm font-semibold text-brand-ink hover:underline">{{ __('site::site.studio.logos.change') }}</a>
                @endcan
            </div>
        </div>
    </x-ui.card>

    <livewire:site.clubs />

    <livewire:site.images />

    <form wire:submit="save" class="grid gap-6">
        @foreach ($keys as $key)
            <x-ui.card :title="__('site::site.studio.fields.'.$key)">
                <p class="-mt-2 mb-4 text-sm text-ink-muted">{{ __('site::site.studio.default_hint', ['text' => $defaults->get($key, config('app.locale'))]) }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($locales as $loc)
                        <div class="grid gap-1.5">
                            <label for="f-{{ $key }}-{{ $loc }}" class="text-xs font-semibold uppercase text-ink-muted">{{ __('organization::organization.locales.'.$loc) }}</label>
                            @if ($key === 'about')
                                <textarea id="f-{{ $key }}-{{ $loc }}" wire:model="texts.{{ $key }}.{{ $loc }}" rows="4" maxlength="1200" class="rounded-sm border border-line-control bg-surface px-3 py-2 text-base"></textarea>
                            @else
                                <input id="f-{{ $key }}-{{ $loc }}" type="text" wire:model="texts.{{ $key }}.{{ $loc }}" maxlength="{{ $key === 'hero_title' ? 90 : 200 }}" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                            @endif
                            @error('texts.'.$key.'.'.$loc) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endforeach
        <div>
            <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('site::site.studio.save') }}</x-ui.button>
        </div>
    </form>
</div>
