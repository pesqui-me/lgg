@php
    $f = fn (string $key, array $replace = []): string => __('clients::clients.profile.'.$key, $replace);
    $tones = [
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
        'neutral' => 'bg-surface-sunken text-ink-muted',
    ];
    $live = $person && ! $person->trashed();
    $erased = $person && $person->isErased();
    $menuItem = 'ng-press flex h-11 w-full items-center gap-2.5 rounded-sm px-3 text-left text-[15px] font-semibold hover:bg-surface-sunken';
@endphp
<div class="grid gap-5"
     @if ($person) x-data="ngPhoto({ model: 'photo', after: 'savePhoto', initial: @js($photoUrl), who: () => [$wire.firstName, $wire.lastName] })" x-on:ng-photo-changed.window="preview = $event.detail.url" @endif>

@if (! $person)
    {{-- Création directe (ancien chemin, gardé pour la barre de commande et les tests). --}}
    <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ __('clients::clients.form.new') }}</h1>
    @include('clients::partials.client-fields', ['withActions' => true])
@else
    <div class="contents" x-data="{ edit: $wire.entangle('editing'), merge: $wire.entangle('merging'), menu: false }">
    <header class="grid gap-x-5 gap-y-4 rounded-md border border-line bg-surface p-4 sm:grid-cols-[auto_minmax(0,1fr)] sm:p-5 xl:grid-cols-[auto_minmax(0,1fr)_auto] xl:items-center">
        <div class="relative w-fit shrink-0 self-start">
            @if ($erased)
                <span class="flex size-28 items-center justify-center rounded-md bg-surface-sunken text-ink-muted sm:size-32"><x-ui.icon name="eraser" :size="40" /></span>
            @else
            <img x-show="preview" :src="preview" alt="{{ __('clients::clients.photo.alt', ['name' => $person->fullName()]) }}" class="size-28 rounded-md object-cover sm:size-32" @if (! $photoUrl) x-cloak @endif>
            <span x-show="!preview" class="flex size-28 flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-brand bg-warning-soft text-warning sm:size-32" @if ($photoUrl) x-cloak @endif>
                <span class="text-[38px] font-black leading-none ng-condensed" aria-hidden="true">{{ \App\Support\Ui\Initials::of($person->fullName()) }}</span>
                <span class="text-xs font-bold">{{ __('clients::clients.photo.none') }}</span>
            </span>
            @endif
            @if ($canManage && $live)
                <button type="button" x-on:click="open('webcam')" class="ng-press absolute -right-2 -bottom-2 flex size-10 items-center justify-center rounded-full border border-line bg-surface shadow-float hover:bg-surface-sunken">
                    <span class="sr-only" x-text="preview ? @js(__('clients::clients.photo.change')) : @js(__('clients::clients.photo.add'))"></span><x-ui.icon name="camera" :size="18" />
                </button>
            @endif
        </div>

        <div class="min-w-0">
            <a href="{{ route('clients.index') }}" wire:navigate class="inline-flex items-center gap-1 text-[13px] font-semibold text-brand-ink hover:underline"><x-ui.icon name="chevron-left" :size="14" />{{ __('clients::clients.list.title') }}</a>
            <h1 class="mt-0.5 text-[34px] font-extrabold leading-none tracking-tight ng-condensed sm:text-[40px]">{{ $person->fullName() }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1.5 text-[14px] text-ink-muted">
                <span class="font-mono font-semibold tracking-wide text-ink">{{ $person->code }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $f('since', ['date' => $profile['since']]) }}</span>
                @if ($profile['badge'])
                    <x-ui.partner :label="$profile['badge']->name" :color="$profile['badge']->color" />
                @endif
                @foreach ($person->tags as $tag)
                    <span class="inline-flex h-7 items-center gap-1 rounded-full bg-surface-sunken px-2.5 text-[13px] font-semibold text-ink"><x-ui.icon name="tag" :size="13" class="text-ink-muted" />{{ $tag->name->in() }}</span>
                @endforeach
                @if ($erased)
                    <span class="inline-flex h-7 items-center gap-1 rounded-full bg-surface-sunken px-2.5 text-[13px] font-bold text-ink-muted"><x-ui.icon name="eraser" :size="13" />{{ __('clients::clients.erase.badge') }}</span>
                @elseif ($person->trashed())
                    <span class="inline-flex h-7 items-center gap-1 rounded-full bg-warning-soft px-2.5 text-[13px] font-bold text-warning"><x-ui.icon name="archive" :size="13" />{{ __('clients::clients.form.archived_badge') }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-3 sm:col-span-2 xl:col-span-1 xl:justify-end">
            @if ($profile['status'])
                <div class="grid gap-0.5 xl:text-right">
                    <span class="inline-flex h-7 items-center gap-1.5 justify-self-start rounded-full px-3 text-[13px] font-bold xl:justify-self-end {{ $tones[$profile['status']->tone] }}"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $profile['status']->label }}</span>
                    <span class="text-[13px] text-ink-muted">{{ $profile['status']->detail }}@if ($profile['endsOn']) · {{ $f('until', ['date' => $profile['endsOn']]) }}@endif</span>
                </div>
            @endif
            <div class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto xl:ml-0">
                @if ($profile['renew'])
                    <a href="{{ $profile['renew'] }}" wire:navigate class="ng-press inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-sm bg-brand px-5 whitespace-nowrap sm:flex-none text-[15px] font-extrabold text-on-brand hover:bg-brand-strong"><x-ui.icon name="refresh-cw" :size="18" />{{ $f('renew') }}</a>
                    <a href="{{ $profile['sell'] }}" wire:navigate class="ng-press inline-flex h-12 items-center rounded-sm border border-line-control bg-surface px-3 text-[15px] font-semibold whitespace-nowrap hover:border-ink sm:px-4">{{ $f('other_sale') }}</a>
                @elseif ($profile['sell'])
                    <a href="{{ $profile['sell'] }}" wire:navigate class="ng-press inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-sm bg-brand px-5 whitespace-nowrap sm:flex-none text-[15px] font-extrabold text-on-brand hover:bg-brand-strong"><x-ui.icon name="shopping-bag" :size="18" />{{ $f('sell') }}</a>
                @endif
                @if ($canManage && ! $erased)
                    <div class="relative" x-on:keydown.escape="menu = false" x-on:click.outside="menu = false">
                        <button type="button" x-on:click="menu = ! menu" x-bind:aria-expanded="menu" aria-haspopup="menu" aria-label="{{ $f('more') }}" title="{{ $f('more') }}"
                                class="ng-press flex size-12 items-center justify-center rounded-sm border border-line-control bg-surface hover:border-ink"><x-ui.icon name="ellipsis" :size="22" /></button>
                        <div x-show="menu" x-cloak x-transition.origin.top.right role="menu" class="absolute top-full right-0 z-30 mt-2 w-72 rounded-md border border-line bg-surface p-1.5 shadow-xl">
                            @if ($live)
                                <button type="button" role="menuitem" x-on:click="menu = false; edit = true" class="{{ $menuItem }}"><x-ui.icon name="pencil" :size="18" />{{ $f('edit') }}</button>
                                <button type="button" role="menuitem" x-on:click="menu = false; open('webcam')" class="{{ $menuItem }}"><x-ui.icon name="camera" :size="18" /><span x-text="preview ? @js(__('clients::clients.photo.change')) : @js(__('clients::clients.photo.add'))"></span></button>
                                @if ($photoUrl)
                                    <button type="button" role="menuitem" wire:click="removePhoto" wire:confirm="{{ __('clients::clients.photo.remove_confirm') }}" x-on:click="menu = false" class="{{ $menuItem }}"><x-ui.icon name="x" :size="18" />{{ __('clients::clients.photo.remove') }}</button>
                                @endif
                                @if ($canMerge)
                                    <button type="button" role="menuitem" x-on:click="menu = false; merge = true" class="{{ $menuItem }}"><x-ui.icon name="merge" :size="18" />{{ $f('duplicate') }}</button>
                                @endif
                                @can('clients.export')
                                    <a href="{{ route('clients.record', $person->public_id) }}" role="menuitem" class="{{ $menuItem }}"><x-ui.icon name="file-text" :size="18" />{{ $f('record') }}</a>
                                @endcan
                                <div class="my-1 h-px bg-line" role="separator"></div>
                                <button type="button" role="menuitem" wire:click="archive" wire:confirm="{{ __('clients::clients.form.archive_confirm') }}" x-on:click="menu = false" class="{{ $menuItem }} text-danger"><x-ui.icon name="archive" :size="18" />{{ __('clients::clients.form.archive') }}</button>
                                @can('clients.erase')
                                    <button type="button" role="menuitem" x-on:click="menu = false; $dispatch('ng-erase-open')" class="{{ $menuItem }} text-danger"><x-ui.icon name="eraser" :size="18" />{{ $f('erase') }}</button>
                                @endcan
                            @else
                                @can('clients.export')
                                    <a href="{{ route('clients.record', $person->public_id) }}" role="menuitem" class="{{ $menuItem }}"><x-ui.icon name="file-text" :size="18" />{{ $f('record') }}</a>
                                @endcan
                                <button type="button" role="menuitem" wire:click="restore" x-on:click="menu = false" class="{{ $menuItem }}"><x-ui.icon name="refresh-cw" :size="18" />{{ __('clients::clients.form.restore') }}</button>
                                @can('clients.erase')
                                    <button type="button" role="menuitem" x-on:click="menu = false; $dispatch('ng-erase-open')" class="{{ $menuItem }} text-danger"><x-ui.icon name="eraser" :size="18" />{{ $f('erase') }}</button>
                                @endcan
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </header>

    @if (session('clients.saved'))
        <x-ui.alert tone="success">{{ session('clients.saved') }}</x-ui.alert>
    @endif
    @if ($profile['erased'])
        <div class="flex items-start gap-3 rounded-md border border-line bg-surface px-4 py-3">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted" aria-hidden="true"><x-ui.icon name="eraser" :size="16" /></span>
            <div class="min-w-0">
                <p class="text-[15px] font-extrabold">{{ $profile['erased'] }}</p>
                <p class="text-[13px] text-ink-muted">{{ __('clients::clients.erase.banner_hint') }}</p>
            </div>
        </div>
    @endif
    @error('photo')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
    @error('firstName')@if (! $editing)<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@endif @enderror

    {{-- Bandeaux des autres modules : reste à payer… --}}
    @foreach ($alerts as $alert)
        <div @class(['flex flex-wrap items-center gap-x-4 gap-y-2 rounded-md border px-4 py-3',
            'border-warning bg-warning-soft' => $alert->tone === 'warning',
            'border-danger bg-danger-soft' => $alert->tone === 'danger',
            'border-line bg-info-soft' => ! in_array($alert->tone, ['warning', 'danger'], true)])>
            <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full', 'bg-warning text-ink-inverse' => $alert->tone === 'warning', 'bg-danger text-ink-inverse' => $alert->tone === 'danger', 'bg-info text-ink-inverse' => ! in_array($alert->tone, ['warning', 'danger'], true)]) aria-hidden="true"><x-ui.icon :name="$alert->icon" :size="16" /></span>
            <div class="min-w-0 flex-1">
                <p class="text-[15px] font-extrabold">{{ $alert->title }}</p>
                @if ($alert->detail)<p class="text-[13px] text-ink-muted">{{ $alert->detail }}</p>@endif
            </div>
            @if ($alert->actionUrl)
                <a href="{{ $alert->actionUrl }}" @unless (str_starts_with($alert->actionUrl, '#')) wire:navigate @endunless class="ng-press inline-flex h-10 items-center rounded-sm bg-chrome px-4 text-sm font-bold text-on-chrome hover:bg-[#3a3a37]">{{ $alert->actionLabel }}</a>
            @endif
        </div>
    @endforeach

    {{-- À savoir : ce que toute l'équipe doit lire avant de parler au client. --}}
    @if ($profile['pinned'] !== [])
        <section aria-label="{{ $f('to_know') }}" class="grid gap-2 sm:grid-cols-[repeat(auto-fill,minmax(18rem,1fr))]">
            @foreach ($profile['pinned'] as $pin)
                <div wire:key="pin-{{ $pin['id'] }}" class="flex items-start gap-3 rounded-md border border-brand bg-brand-soft px-4 py-3">
                    <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-brand text-on-brand" aria-hidden="true"><x-ui.icon :name="$pin['reminder'] ? 'bell-ring' : 'pin'" :size="16" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[15px] font-bold whitespace-pre-line break-words">{{ $pin['body'] }}</p>
                        <p class="mt-0.5 text-[12px] text-brand-ink">{{ $pin['meta'] }}</p>
                    </div>
                    @if ($live && $pin['reminder'])
                        <button type="button" wire:click="done('{{ $pin['id'] }}')" class="ng-press inline-flex h-8 shrink-0 items-center gap-1 rounded-sm border border-brand bg-surface px-2.5 text-[13px] font-bold text-brand-ink hover:bg-brand hover:text-on-brand"><x-ui.icon name="check" :size="15" />{{ $f('done') }}</button>
                    @elseif ($canManage && $live)
                        <button type="button" wire:click="unpin('{{ $pin['id'] }}')" class="ng-press flex size-8 shrink-0 items-center justify-center rounded-sm text-brand-ink hover:bg-surface" aria-label="{{ __('clients::clients.journal.unpin') }}" title="{{ __('clients::clients.journal.unpin') }}"><x-ui.icon name="x" :size="16" /></button>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    {{-- Téléphone : formule, puis contact, puis le journal (long) en dernier. Grand écran : le
         contact reste à droite, à côté de la formule et du journal. --}}
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[auto_1fr]">
        @if ($live && $main !== [])
            <div class="grid min-w-0 grid-cols-1 gap-5 lg:col-start-1 lg:row-start-1">
                @foreach ($main as $panel)
                    @livewire($panel, ['personId' => $person->id], key('panel-'.$panel.'-'.$person->id))
                @endforeach
            </div>
        @endif

        <aside class="grid min-w-0 grid-cols-1 gap-5 lg:col-start-2 lg:row-span-2 lg:row-start-1">
            <section aria-labelledby="contact-title" class="rounded-md border border-line bg-surface p-4 sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="contact-title" class="text-lg font-extrabold">{{ $f('contact') }}</h2>
                    @if ($canManage && $live)
                        <button type="button" x-on:click="edit = true" class="ng-press inline-flex h-9 items-center gap-1.5 rounded-sm px-2.5 text-sm font-semibold text-brand-ink hover:bg-surface-sunken"><x-ui.icon name="pencil" :size="15" />{{ $f('edit_short') }}</button>
                    @endif
                </div>
                @if ($profile['phone'] !== '')
                    <div class="mt-3 flex items-center gap-2">
                        @if ($canManage)
                            <a href="{{ $profile['tel'] }}" class="min-w-0 flex-1 truncate text-[19px] font-bold tabular-nums hover:underline">{{ $profile['phone'] }}</a>
                        @else
                            {{-- Le coach appelle ou écrit d'un toucher, sans voir les coordonnées complètes. --}}
                            <span class="min-w-0 flex-1 text-sm text-ink-muted">{{ $f('reach') }}</span>
                        @endif
                        @if ($profile['whatsapp'])
                            <a href="{{ $profile['whatsapp'] }}" target="_blank" rel="noopener" class="ng-press flex size-10 items-center justify-center rounded-sm border border-line-control hover:border-ink" aria-label="{{ $f('whatsapp') }}" title="{{ $f('whatsapp') }}"><x-ui.icon name="message-circle" :size="18" /></a>
                        @endif
                        <a href="{{ $profile['tel'] }}" class="ng-press flex size-10 items-center justify-center rounded-sm border border-line-control hover:border-ink" aria-label="{{ $f('call') }}" title="{{ $f('call') }}"><x-ui.icon name="phone" :size="18" /></a>
                    </div>
                @endif
                <dl class="mt-3 grid grid-cols-[6.5rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-[14px]">
                    @if ($canManage)
                    <dt class="text-ink-muted">{{ __('clients::clients.fields.email') }}</dt>
                    <dd class="min-w-0 truncate">
                        @if ($person->email)<a href="mailto:{{ $person->email }}" title="{{ $person->email }}" class="hover:underline">{{ $person->email }}</a>
                        @elseif ($canManage && $live)<button type="button" x-on:click="edit = true" class="font-semibold text-brand-ink hover:underline">{{ $f('add') }}</button>
                        @else<span class="text-ink-muted">—</span>@endif
                    </dd>
                    @endif
                    <dt class="text-ink-muted">{{ $f('birth_label') }}</dt>
                    <dd>{{ $profile['birth'] ?? '—' }}</dd>
                    <dt class="text-ink-muted">{{ $f('emergency_label') }}</dt>
                    <dd class="min-w-0">
                        @if ($profile['emergency'])
                            @if ($profile['emergency']['name'])<span class="block">{{ $profile['emergency']['name'] }}</span>@endif
                            @if ($profile['emergency']['phone'])<a href="{{ $profile['emergency']['tel'] }}" class="block tabular-nums hover:underline">{{ $profile['emergency']['phone'] }}</a>@endif
                        @elseif ($canManage && $live)<button type="button" x-on:click="edit = true" class="font-semibold text-brand-ink hover:underline">{{ $f('add') }}</button>
                        @else<span class="text-ink-muted">—</span>@endif
                    </dd>
                    @if ($canManage && ($profile['referrer'] || $profile['referrals'] > 0))
                        <dt class="text-ink-muted">{{ $f('referrer') }}</dt>
                        <dd>
                            @if ($profile['referrer'])<a href="{{ $profile['referrer']['url'] }}" wire:navigate class="font-semibold hover:underline">{{ $profile['referrer']['name'] }}</a>@else<span class="text-ink-muted">—</span>@endif
                            @if ($profile['referrals'] > 0)<span class="block text-[13px] text-ink-muted">{{ trans_choice('clients::clients.profile.referrals', $profile['referrals'], ['count' => $profile['referrals']]) }}</span>@endif
                        </dd>
                    @endif
                    @if ($canManage && $profile['source'])
                        <dt class="text-ink-muted">{{ $f('source') }}</dt>
                        <dd>{{ $profile['source'] }}</dd>
                    @endif
                    @if ($profile['home'] && count($branches) > 1)
                        <dt class="text-ink-muted">{{ $f('home') }}</dt>
                        <dd>{{ $profile['home'] }}</dd>
                    @endif
                    @if ($profile['gender'])
                        <dt class="text-ink-muted">{{ __('clients::clients.fields.gender') }}</dt>
                        <dd>{{ $profile['gender'] }}</dd>
                    @endif
                </dl>
            </section>

            @if ($live)
                @foreach ($aside as $panel)
                    @livewire($panel, ['personId' => $person->id], key('panel-'.$panel.'-'.$person->id))
                @endforeach
            @endif

        </aside>

        <div class="min-w-0 lg:col-start-1 {{ $live && $main !== [] ? 'lg:row-start-2' : 'lg:row-start-1' }}">
            @livewire('clients.journal', ['personId' => $person->id], key('journal-'.$person->id))
        </div>
    </div>

    {{-- Modifier la fiche --}}
    @if ($canManage && $live)
        <div x-show="edit" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-40 flex items-end justify-center bg-scrim sm:items-center sm:p-6" x-on:keydown.escape.window="edit = false">
            <section role="dialog" aria-modal="true" aria-labelledby="edit-title" x-trap.noscroll="edit" class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-lg bg-surface shadow-sheet sm:rounded-lg">
                <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4">
                    <h2 id="edit-title" class="text-xl font-extrabold">{{ $f('edit') }}</h2>
                    <button type="button" x-on:click="edit = false" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $f('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>
                <div class="overflow-y-auto px-5 py-4">
                    @include('clients::partials.client-fields', ['withActions' => false])
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-line bg-surface-sunken/50 px-5 py-3">
                    <x-ui.button variant="ghost" x-on:click="edit = false">{{ $f('cancel') }}</x-ui.button>
                    <x-ui.button type="submit" form="client-fields" wire:loading.attr="disabled" wire:target="save">{{ __('clients::clients.form.save') }}</x-ui.button>
                </div>
            </section>
        </div>
        @include('clients::partials.photo-dialog', ['title' => __('clients::clients.photo.title', ['name' => $person->fullName()])])
    @endif

    {{-- Effacer les données du client (direction) : fenêtre à part, ouverte par le menu. --}}
    @if (! $erased)
        @can('clients.erase')
            <livewire:clients.erase :person-id="$person->id" :key="'erase-'.$person->id" />
        @endcan
    @endif

    {{-- C'est un doublon : fusionner une autre fiche dans celle-ci --}}
    @if ($canMerge && $live)
        <div x-show="merge" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-40 flex items-end justify-center bg-scrim sm:items-center sm:p-6" x-on:keydown.escape.window="merge = false">
            <section role="dialog" aria-modal="true" aria-labelledby="merge-title" x-trap.noscroll="merge" class="w-full max-w-lg rounded-t-lg bg-surface shadow-sheet sm:rounded-lg">
                <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4">
                    <h2 id="merge-title" class="text-xl font-extrabold">{{ __('clients::clients.merge.title') }}</h2>
                    <button type="button" x-on:click="merge = false" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $f('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>
                <form wire:submit="merge" class="grid gap-4 px-5 py-4">
                    <p class="text-sm text-ink-muted">{{ __('clients::clients.merge.intro', ['code' => $person->code]) }}</p>
                    <x-ui.input name="mergeCode" wire:model="mergeCode" :label="__('clients::clients.merge.code')" autocomplete="off" />
                    <div class="flex justify-end gap-2">
                        <x-ui.button variant="ghost" x-on:click="merge = false">{{ $f('cancel') }}</x-ui.button>
                        <x-ui.button type="submit" wire:confirm="{{ __('clients::clients.merge.confirm') }}">{{ __('clients::clients.merge.action') }}</x-ui.button>
                    </div>
                </form>
            </section>
        </div>
    @endif
    </div>
@endif
</div>
