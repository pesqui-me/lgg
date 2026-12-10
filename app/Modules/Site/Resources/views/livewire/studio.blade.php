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
