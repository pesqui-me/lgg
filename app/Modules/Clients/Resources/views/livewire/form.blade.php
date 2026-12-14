<div class="grid max-w-3xl gap-6">
    <div class="flex flex-wrap items-start gap-5" @if ($person) x-data="ngPhoto({ model: 'photo', after: 'savePhoto', initial: @js($photoUrl), who: () => [$wire.firstName, $wire.lastName] })" x-on:ng-photo-changed.window="preview = $event.detail.url" @endif>
        @if ($person)
            <div class="relative shrink-0">
                <img x-show="preview" :src="preview" alt="{{ __('clients::clients.photo.alt', ['name' => $person->fullName()]) }}" class="size-[104px] rounded-md object-cover" @if (! $photoUrl) x-cloak @endif>
                <span x-show="!preview" class="flex size-[104px] flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-brand bg-warning-soft text-warning" @if ($photoUrl) x-cloak @endif>
                    <span class="text-[34px] font-black leading-none ng-condensed" aria-hidden="true">{{ \App\Support\Ui\Initials::of($person->fullName()) }}</span>
                    <span class="text-xs font-bold">{{ __('clients::clients.photo.none') }}</span>
                </span>
                @if ($canManage && ! $person->trashed())
                    <button type="button" x-on:click="open('webcam')" class="ng-press absolute -bottom-2 -right-2 flex size-10 items-center justify-center rounded-full border border-line bg-surface shadow-float hover:bg-surface-sunken">
                        <span class="sr-only" x-text="preview ? @js(__('clients::clients.photo.change')) : @js(__('clients::clients.photo.add'))"></span><x-ui.icon name="camera" :size="18" />
                    </button>
                @endif
            </div>
            @if ($canManage && ! $person->trashed())
                @include('clients::partials.photo-dialog', ['title' => __('clients::clients.photo.title', ['name' => $person->fullName()])])
            @endif
        @endif
        <div class="min-w-0 flex-1">
        <a href="{{ route('clients.index') }}" wire:navigate class="text-sm font-semibold text-ink-muted hover:text-brand-ink">← {{ __('clients::clients.list.title') }}</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ $person ? $person->fullName() : __('clients::clients.form.new') }}</h1>
            @if ($person)
                <x-ui.badge tone="brand"><span class="font-mono tracking-wider">{{ $person->code }}</span></x-ui.badge>
                @if ($person->convention && ! $person->convention->isArchived())
                    <x-ui.partner :label="$person->convention->name->in()" :color="$person->convention->color" />
                @endif
                @if ($person->trashed())
                    <x-ui.badge tone="warning">{{ __('clients::clients.form.archived_badge') }}</x-ui.badge>
                @endif
            @endif
        </div>
        @if ($person)
            <p class="mt-1 text-sm text-ink-muted">{{ __('clients::clients.form.since', ['date' => $person->created_at->format('d/m/Y')]) }}</p>
            @if ($photoUrl && $canManage && ! $person->trashed())
                <button type="button" wire:click="removePhoto" wire:confirm="{{ __('clients::clients.photo.remove_confirm') }}" class="mt-2 text-sm font-medium text-ink-muted hover:text-danger hover:underline">{{ __('clients::clients.photo.remove') }}</button>
            @endif
            @error('photo')<p class="mt-2 text-sm font-semibold text-danger">{{ $message }}</p>@enderror
        @endif
        </div>
    </div>

    @if (session('clients.saved'))
        <x-ui.alert tone="success" role="status">{{ session('clients.saved') }}</x-ui.alert>
    @endif

    @if ($duplicates !== [])
        <x-ui.alert tone="warning">
            <p class="font-semibold">{{ __('clients::clients.duplicates.title') }}</p>
            <ul class="mt-2 grid gap-1">
                @foreach ($duplicates as $d)
                    <li><a href="{{ route('clients.show', $d['publicId']) }}" wire:navigate class="font-semibold underline">{{ $d['code'] }} · {{ $d['name'] }}</a> <span class="text-sm">{{ collect([$d['phone'], $d['email']])->filter()->implode(' · ') }}</span></li>
                @endforeach
            </ul>
            <div class="mt-3"><x-ui.button variant="secondary" wire:click="createAnyway">{{ __('clients::clients.duplicates.create_anyway') }}</x-ui.button></div>
        </x-ui.alert>
    @endif

    <x-ui.card :title="__('clients::clients.form.identity')">
        <form wire:submit="save" class="grid gap-4">
            <fieldset @disabled(! $canManage) class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="firstName" wire:model="firstName" :label="__('clients::clients.fields.first_name')" required autocomplete="off" />
                <x-ui.input name="lastName" wire:model="lastName" :label="__('clients::clients.fields.last_name')" required autocomplete="off" />
                <x-ui.input name="phone" type="tel" wire:model="phone" :label="__('clients::clients.fields.phone')" autocomplete="off" />
                <x-ui.input name="email" type="email" wire:model="email" :label="__('clients::clients.fields.email')" autocomplete="off" />
                <x-ui.input name="birthDate" type="date" wire:model="birthDate" :label="__('clients::clients.fields.birth_date')" />
                <div class="grid gap-1.5">
                    <label for="f-gender" class="text-[13px] font-semibold tracking-wide">{{ __('clients::clients.fields.gender') }}</label>
                    <select id="f-gender" wire:model="gender" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                        <option value="">{{ __('clients::clients.fields.not_said') }}</option>
                        @foreach ($genders as $g)
                            <option value="{{ $g->value }}">{{ __('clients::clients.genders.'.$g->value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label for="f-home" class="text-[13px] font-semibold tracking-wide">{{ __('clients::clients.fields.home_branch') }}</label>
                    <select id="f-home" wire:model="homeBranchId" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                        <option value="">—</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <label for="f-notes" class="text-[13px] font-semibold tracking-wide">{{ __('clients::clients.fields.notes') }}</label>
                    <textarea id="f-notes" wire:model="notes" rows="3" maxlength="2000" class="rounded-sm border border-line-control bg-surface px-3 py-2 text-base"></textarea>
                </div>
            </fieldset>
            <p class="text-sm text-ink-muted">{{ __('clients::clients.form.contact_hint') }}</p>
            @if ($canManage && ! $person?->trashed())
                <div><x-ui.button type="submit" wire:loading.attr="disabled">{{ $person ? __('clients::clients.form.save') : __('clients::clients.form.create') }}</x-ui.button></div>
            @endif
        </form>
    </x-ui.card>

    @if ($person && ! $person->trashed())
        @foreach ($panels as $panel)
            @livewire($panel, ['personId' => $person->id], key('panel-'.$panel.'-'.$person->id))
        @endforeach
    @endif

    @if ($person && $canMerge && ! $person->trashed())
        <x-ui.card :title="__('clients::clients.merge.title')">
            <p class="-mt-2 mb-4 text-sm text-ink-muted">{{ __('clients::clients.merge.intro', ['code' => $person->code]) }}</p>
            <form wire:submit="merge" class="flex flex-wrap items-end gap-3">
                <div class="min-w-48 flex-1"><x-ui.input name="mergeCode" wire:model="mergeCode" :label="__('clients::clients.merge.code')" autocomplete="off" /></div>
                <x-ui.button type="submit" variant="secondary" wire:confirm="{{ __('clients::clients.merge.confirm') }}">{{ __('clients::clients.merge.action') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif

    @if ($person && $canManage)
        <div>
            @if ($person->trashed())
                <button type="button" wire:click="restore" class="text-sm font-medium text-brand-ink hover:underline">{{ __('clients::clients.form.restore') }}</button>
            @else
                <button type="button" wire:click="archive" wire:confirm="{{ __('clients::clients.form.archive_confirm') }}" class="text-sm font-medium text-danger hover:underline">{{ __('clients::clients.form.archive') }}</button>
            @endif
        </div>
    @endif
</div>
