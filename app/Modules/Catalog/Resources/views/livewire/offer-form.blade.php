<div class="grid gap-6">
    <div>
        <a href="{{ route('catalog.offers') }}" wire:navigate class="text-sm font-medium text-ink-muted hover:underline">← {{ __('catalog::catalog.form.back') }}</a>
        <h1 class="mt-2 text-[28px] font-bold leading-tight tracking-tight">
            {{ $publicId === null ? __('catalog::catalog.form.title_new') : ($name[app()->getLocale()] ?? reset($name) ?: $code) }}
        </h1>
        @if ($archived)
            <x-ui.badge tone="warning" class="mt-2">{{ __('catalog::catalog.list.archived') }}</x-ui.badge>
        @endif
    </div>

    @if (session('catalog.saved'))
        <x-ui.alert tone="success" role="status">{{ session('catalog.saved') }}</x-ui.alert>
    @endif

    <x-ui.card :title="__('catalog::catalog.form.details')">
        <form wire:submit="save" class="grid gap-5">
            <fieldset @disabled(! $canEdit) class="grid gap-5">
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <x-ui.input name="code" wire:model="code" :label="__('catalog::catalog.form.code')" :hint="__('catalog::catalog.form.code_hint')" maxlength="40" class="uppercase" required />
                    <div class="grid gap-1.5">
                        <label for="f-kind" class="text-[13px] font-semibold tracking-wide">{{ __('catalog::catalog.form.kind') }}</label>
                        <select id="f-kind" wire:model.live="kind" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                            @foreach ($kinds as $k)
                                <option value="{{ $k->value }}">{{ __('catalog::catalog.kinds.'.$k->value) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($kind !== 'single')
                        <div class="grid gap-1.5">
                            <label for="f-durationValue" class="text-[13px] font-semibold tracking-wide">{{ $kind === 'pass' ? __('catalog::catalog.form.validity') : __('catalog::catalog.form.duration') }}</label>
                            <div class="flex gap-2">
                                <input id="f-durationValue" type="number" min="1" wire:model="durationValue" class="h-11 w-24 rounded-sm border border-line-control bg-surface px-3 text-base">
                                <select wire:model="durationUnit" aria-label="{{ __('catalog::catalog.form.duration_unit') }}" class="h-11 flex-1 rounded-sm border border-line-control bg-surface px-3 text-base">
                                    @foreach ($units as $u)
                                        <option value="{{ $u->value }}">{{ __('catalog::catalog.unit_names.'.$u->value) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('durationValue') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($kind === 'pass')
                        <x-ui.input name="sessions" type="number" min="1" wire:model="sessions" :label="__('catalog::catalog.form.sessions')" />
                    @endif
                </div>

                <div class="grid gap-3">
                    <p class="text-[13px] font-semibold tracking-wide">{{ __('catalog::catalog.form.name') }}</p>
                    <p class="-mt-2 text-sm text-ink-muted">{{ __('catalog::catalog.form.languages_hint') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($locales as $loc)
                            <div class="grid gap-1.5">
                                <label for="f-name-{{ $loc }}" class="text-xs font-semibold uppercase text-ink-muted">{{ __('organization::organization.locales.'.$loc) }}</label>
                                <input id="f-name-{{ $loc }}" type="text" wire:model="name.{{ $loc }}" maxlength="120" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                                <textarea wire:model="description.{{ $loc }}" rows="2" maxlength="2000" aria-label="{{ __('catalog::catalog.form.description') }} ({{ $loc }})" placeholder="{{ __('catalog::catalog.form.description') }}" class="rounded-sm border border-line-control bg-surface px-3 py-2 text-sm"></textarea>
                            </div>
                        @endforeach
                    </div>
                    @error('name') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-3">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" wire:model="isPublic" class="mt-1 size-4 accent-[var(--ng-brand)]">
                        <span><span class="font-medium">{{ __('catalog::catalog.form.public') }}</span><br><span class="text-sm text-ink-muted">{{ __('catalog::catalog.form.public_hint') }}</span></span>
                    </label>
                    <label class="flex items-start gap-3">
                        <input type="checkbox" wire:model="allBranchesAccess" class="mt-1 size-4 accent-[var(--ng-brand)]">
                        <span><span class="font-medium">{{ __('catalog::catalog.form.all_branches') }}</span><br><span class="text-sm text-ink-muted">{{ __('catalog::catalog.form.all_branches_hint') }}</span></span>
                    </label>
                    <div class="max-w-40">
                        <x-ui.input name="sortOrder" type="number" min="0" wire:model="sortOrder" :label="__('catalog::catalog.form.sort_order')" />
                    </div>
                </div>
            </fieldset>
            @if ($canEdit)
                <div>
                    <x-ui.button type="submit" wire:loading.attr="disabled">{{ $publicId === null ? __('catalog::catalog.form.create') : __('catalog::catalog.form.save') }}</x-ui.button>
                </div>
            @else
                <p class="text-sm text-ink-muted">{{ __('catalog::catalog.form.read_only') }}</p>
            @endif
        </form>
    </x-ui.card>

    @if ($publicId !== null)
        <x-ui.card :title="__('catalog::catalog.form.prices')">
            <p class="mb-4 text-sm text-ink-muted">{{ __('catalog::catalog.form.prices_intro', ['currency' => $currency]) }}</p>
            @if ($branchNames === [])
                <p class="text-ink-muted">{{ __('catalog::catalog.form.no_branch') }}</p>
            @else
                <ul class="grid gap-3">
                    @foreach ($branchNames as $id => $branchName)
                        <li wire:key="price-{{ $id }}" class="grid gap-3 rounded-sm border border-line p-3 sm:grid-cols-[minmax(0,1fr)_auto_auto_auto] sm:items-center">
                            <span class="font-medium">{{ $branchName }}</span>
                            <div class="flex items-center gap-2">
                                <input type="text" inputmode="decimal" wire:model="prices.{{ $id }}.amount" @disabled(! $canPrice || $archived)
                                    aria-label="{{ __('catalog::catalog.form.amount') }} — {{ $branchName }}" placeholder="{{ __('catalog::catalog.form.not_sold') }}"
                                    class="h-11 w-36 rounded-sm border border-line-control bg-surface px-3 text-right text-base tabular-nums">
                                <span class="text-sm font-semibold text-ink-muted">{{ $currency }}</span>
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" wire:model="prices.{{ $id }}.available" @disabled(! $canPrice || $archived) class="size-4 accent-[var(--ng-brand)]">
                                {{ __('catalog::catalog.form.available') }}
                            </label>
                            @if ($canPrice && ! $archived)
                                <x-ui.button type="button" variant="secondary" wire:click="savePrice({{ $id }})" wire:loading.attr="disabled">{{ __('catalog::catalog.form.save_price') }}</x-ui.button>
                            @endif
                            @error('prices.'.$id.'.amount') <p class="text-sm text-danger sm:col-span-4">{{ $message }}</p> @enderror
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    @endif
</div>
