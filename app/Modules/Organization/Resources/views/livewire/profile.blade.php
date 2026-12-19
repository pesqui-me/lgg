<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('organization::organization.profile.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('organization::organization.profile.intro') }}</p>
    </div>

    @if (session('organization.saved'))
        <x-ui.alert tone="success" role="status">{{ __('organization::organization.profile.saved') }}</x-ui.alert>
    @endif

    {{-- Deux logos : celui des fonds clairs (application, reçus) et sa version claire pour les fonds sombres (site public). --}}
    <x-ui.card :title="__('organization::organization.profile.logo')">
        <div class="grid gap-6 md:grid-cols-2">
            @foreach ([['logo', $brand->logoUrl, 'removeLogo', false], ['logoDark', $brand->logoDarkUrl, 'removeLogoDark', true]] as [$field, $url, $remove, $dark])
                <div class="grid content-start gap-3">
                    <p class="text-[13px] font-semibold tracking-wide">{{ __('organization::organization.profile.'.($dark ? 'logo_dark' : 'logo_light')) }}</p>
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="flex h-20 w-40 items-center justify-center rounded-sm border p-2 {{ $dark ? 'border-ink bg-[#0e0e0d] text-[#f4f2ec]' : 'border-line bg-surface-sunken' }}">
                            @if ($url ?? ($dark ? $brand->logoUrl : null))
                                <img src="{{ $url ?? $brand->logoUrl }}" alt="{{ $brand->name }}" class="max-h-full max-w-full object-contain">
                            @else
                                <span class="text-lg font-black italic ng-condensed">{{ $brand->name }}</span>
                            @endif
                        </div>
                        <div class="grid gap-2">
                            <label class="inline-flex h-10 w-fit cursor-pointer items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-sm font-semibold hover:bg-surface-sunken">
                                <input type="file" wire:model="{{ $field }}" accept="image/png,image/jpeg,image/webp" class="sr-only">
                                {{ $url ? __('organization::organization.profile.logo_replace') : __('organization::organization.profile.logo_add') }}
                            </label>
                            <p class="text-sm text-ink-muted" wire:loading.remove wire:target="{{ $field }}">{{ __('organization::organization.profile.'.($dark ? 'logo_dark_hint' : 'logo_hint')) }}</p>
                            <p class="text-sm text-ink-muted" wire:loading wire:target="{{ $field }}">{{ __('organization::organization.profile.uploading') }}</p>
                            @error($field) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                            @if ($url)
                                <button type="button" wire:click="{{ $remove }}" class="w-fit text-sm font-medium text-danger hover:underline">{{ __('organization::organization.profile.logo_remove') }}</button>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card :title="__('organization::organization.profile.identity')">
        <form wire:submit="save" class="grid gap-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" wire:model="name" :label="__('organization::organization.profile.name')" required />
                <div class="grid gap-1.5">
                    <label for="f-brandColor" class="text-[13px] font-semibold tracking-wide">{{ __('organization::organization.profile.color') }}</label>
                    <div class="flex items-center gap-2">
                        <input type="color" wire:model.live="brandColor" aria-label="{{ __('organization::organization.profile.color') }}" class="h-11 w-14 cursor-pointer rounded-sm border border-line-control bg-surface p-1">
                        <input id="f-brandColor" type="text" wire:model.live.debounce.400ms="brandColor" class="h-11 w-32 rounded-sm border border-line-control bg-surface px-3 font-mono text-base uppercase">
                        <span class="inline-flex h-11 items-center rounded-sm px-4 text-sm font-semibold" style="background: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor) ? $brandColor : $brand->color }}; color: {{ \App\Modules\Organization\Queries\BrandFromSettings::palette(preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor) ? strtolower($brandColor) : $brand->color)['--ng-on-brand'] }}">{{ __('organization::organization.profile.preview') }}</span>
                    </div>
                    @error('brandColor') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <x-ui.input name="contactEmail" type="email" wire:model="contactEmail" :label="__('organization::organization.profile.contact_email')" />
                <x-ui.input name="contactPhone" type="tel" wire:model="contactPhone" :label="__('organization::organization.profile.contact_phone')" />
                <x-ui.input name="currency" wire:model="currency" :label="__('organization::organization.profile.currency')" :hint="__('organization::organization.profile.currency_hint')" maxlength="3" class="uppercase" required />
                <div class="grid gap-1.5">
                    <label for="f-timezone" class="text-[13px] font-semibold tracking-wide">{{ __('organization::organization.profile.timezone') }}</label>
                    <select id="f-timezone" wire:model="timezone" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                        @foreach ($timezones as $tz)
                            <option value="{{ $tz }}">{{ $tz }}</option>
                        @endforeach
                    </select>
                    @error('timezone') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-1.5">
                    <label for="f-locale" class="text-[13px] font-semibold tracking-wide">{{ __('organization::organization.profile.locale') }}</label>
                    <select id="f-locale" wire:model="locale" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                        @foreach ($locales as $code)
                            <option value="{{ $code }}">{{ __('organization::organization.locales.'.$code) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('organization::organization.profile.save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
