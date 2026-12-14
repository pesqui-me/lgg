{{-- Réglages › Conventions et étiquettes (direction). --}}
@php
    $g = fn (string $key, array $replace = []): string => __('clients::clients.groups.'.$key, $replace);
    $field = 'h-11 w-full rounded-sm border border-line-control bg-surface px-3 text-base hover:border-ink-muted aria-invalid:border-danger';
    $ghost = 'ng-press inline-flex h-10 items-center gap-1.5 rounded-sm px-3 text-sm font-semibold hover:bg-surface-sunken';
@endphp
<div class="grid max-w-[920px] gap-8">
    <header class="grid gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $g('title') }}</h1>
        <p class="max-w-[64ch] text-ink-muted">{{ $g('intro') }}</p>
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-line bg-surface px-4 py-3 text-[15px] font-semibold">
            <x-ui.icon name="check" :size="18" :stroke="2" class="text-success" />{{ $notice }}
        </p>
    @endif

    {{-- Conventions --}}
    <section aria-labelledby="conv-title" class="grid gap-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="grid gap-0.5">
                <h2 id="conv-title" class="text-[22px] font-extrabold leading-tight">{{ $g('conventions') }}</h2>
                <p class="text-[15px] text-ink-muted">{{ $g('conventions_hint') }}</p>
            </div>
            @if ($editing === null && $conventions->isNotEmpty())
                <button type="button" wire:click="startConvention" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome hover:bg-[#3a3a37]">
                    <x-ui.icon name="plus" :size="18" />{{ $g('new_convention') }}
                </button>
            @endif
        </div>

        @if ($editing !== null)
            <form wire:submit="saveConvention" wire:key="conv-form-{{ $editing }}" class="grid gap-4 rounded-md border-2 border-ink bg-surface p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-extrabold">{{ $editing === 'new' ? ($template ? $g('templates.'.$template) : $g('new_convention')) : $g('edit_convention') }}</h3>
                    {{-- Aperçu des deux badges : le nom complet (scan, fiche) et l'abréviation (liste, carte). --}}
                    <div class="flex min-w-0 flex-wrap items-center gap-2" aria-hidden="true">
                        <span class="inline-flex h-7 max-w-full items-center gap-1.5 rounded-full border-[1.5px] bg-surface px-2.5 text-[13px] font-bold text-ink" :style="`border-color: ${$wire.color}`">
                            <svg width="15" height="15" viewBox="0 0 24 24" :fill="$wire.color" :stroke="$wire.color" stroke-width="1.75" stroke-linejoin="round" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>
                            <span class="truncate" x-text="($wire.name || '').trim() || @js($g('preview_name'))"></span>
                        </span>
                        <span x-show="($wire.badge || '').trim() !== ''" class="inline-flex h-6 items-center gap-1.5 rounded-full border-[1.5px] bg-surface px-2 text-xs font-bold text-ink" :style="`border-color: ${$wire.color}`">
                            <svg width="13" height="13" viewBox="0 0 24 24" :fill="$wire.color" :stroke="$wire.color" stroke-width="1.75" stroke-linejoin="round" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>
                            <span x-text="($wire.badge || '').trim()"></span>
                        </span>
                    </div>
                </div>
                <div class="grid gap-3.5 sm:grid-cols-[minmax(0,1fr)_160px]">
                    <div class="grid gap-1.5">
                        <label for="conv-name" class="text-sm font-semibold">{{ $g('name') }}</label>
                        <input id="conv-name" wire:model="name" maxlength="80" autofocus placeholder="{{ $g('name_placeholder.'.($template ?? 'administration')) }}"
                               @error('name') aria-invalid="true" aria-describedby="conv-name-error" @enderror class="{{ $field }}">
                        @error('name')<p id="conv-name-error" role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-1.5">
                        <label for="conv-badge" class="text-sm font-semibold">{{ $g('badge') }}</label>
                        <input id="conv-badge" wire:model="badge" maxlength="12" placeholder="{{ $g('badge_placeholder.'.($template ?? 'administration')) }}"
                               @error('badge') aria-invalid="true" @enderror class="{{ $field }} uppercase">
                        @error('badge')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="-mt-2 text-sm text-ink-muted">{{ $g('badge_hint') }}</p>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-semibold">{{ $g('color') }}</legend>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($palette as $swatch)
                            <label class="relative">
                                <input type="radio" wire:model="color" value="{{ $swatch }}" class="peer sr-only">
                                <span class="block size-10 cursor-pointer rounded-full border-4 border-surface shadow-[0_0_0_1px_var(--ng-line-control)] peer-checked:shadow-[0_0_0_3px_var(--ng-ink)] peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus" style="background: {{ $swatch }}"></span>
                                <span class="sr-only">{{ $swatch }}</span>
                            </label>
                        @endforeach
                        <label class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-full border border-line-control px-3 text-sm font-semibold hover:bg-surface-sunken">
                            <input type="color" wire:model="color" class="size-6 cursor-pointer rounded-full border-0 bg-transparent p-0">
                            {{ $g('custom_color') }}
                        </label>
                    </div>
                    @error('color')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                </fieldset>

                <label class="flex items-start gap-3 text-[15px]">
                    <input type="checkbox" wire:model="asksReference" class="mt-0.5 size-5 shrink-0 accent-[var(--ng-brand)]">
                    <span><span class="font-semibold">{{ $g('asks_reference') }}</span><span class="block text-sm text-ink-muted">{{ $g('asks_reference_hint') }}</span></span>
                </label>

                <div class="flex flex-wrap gap-2.5">
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveConvention" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-brand px-5 text-[15px] font-bold text-on-brand hover:bg-brand-strong disabled:cursor-progress">
                        <x-ui.icon name="loader-circle" :size="18" class="animate-spin" wire:loading wire:target="saveConvention" />{{ $g('save') }}
                    </button>
                    <button type="button" wire:click="cancelConvention" class="ng-press inline-flex h-11 items-center rounded-sm border border-line-control bg-surface px-4 text-[15px] font-semibold hover:bg-surface-sunken">{{ $g('cancel') }}</button>
                </div>
            </form>
        @endif

        @if ($conventions->isEmpty() && $editing === null)
            <div class="grid gap-4 rounded-md border border-dashed border-line-control bg-surface p-5 sm:p-6">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-sm bg-surface-sunken" aria-hidden="true"><x-ui.icon name="shield" /></span>
                    <div class="grid gap-1">
                        <p class="text-lg font-bold leading-tight">{{ $g('empty_title') }}</p>
                        <p class="text-[15px] text-ink-muted">{{ $g('empty_body') }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($templates as $t)
                        <button type="button" wire:click="startConvention('{{ $t }}')" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:border-ink hover:bg-surface-sunken">
                            <x-ui.icon name="plus" :size="16" />{{ $g('templates.'.$t) }}
                        </button>
                    @endforeach
                    <button type="button" wire:click="startConvention" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-dashed border-line-control px-3.5 text-[15px] font-semibold text-ink-muted hover:border-ink hover:bg-surface-sunken hover:text-ink">
                        <x-ui.icon name="plus" :size="16" />{{ $g('templates.other') }}
                    </button>
                </div>
            </div>
        @endif

        @if ($conventions->isNotEmpty())
            <ul class="divide-y divide-line overflow-hidden rounded-md border border-line bg-surface">
                @foreach ($conventions as $c)
                    <li wire:key="conv-{{ $c->public_id }}" class="grid gap-3 px-4 py-4 sm:px-5">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <div class="grid min-w-0 flex-[1_1_260px] gap-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.partner :label="$c->name->in()" :color="$c->color" />
                                    <span class="rounded-xs bg-surface-sunken px-1.5 py-0.5 font-mono text-xs font-bold">{{ $c->badge }}</span>
                                </div>
                                <p class="text-sm text-ink-muted">
                                    {{ trans_choice('clients::clients.groups.members', $c->members_count, ['count' => $c->members_count]) }}{{ $c->asks_reference ? ' · '.$g('with_reference') : '' }}
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <button type="button" wire:click="editConvention('{{ $c->public_id }}')" class="{{ $ghost }}"><x-ui.icon name="sliders-horizontal" :size="16" />{{ $g('edit') }}</button>
                                <button type="button" wire:click="archiveConvention('{{ $c->public_id }}')" class="{{ $ghost }} text-ink-muted">{{ $g('archive') }}</button>
                            </div>
                        </div>
                        @if (($legacy[$c->id] ?? 0) > 0)
                            <div class="flex flex-wrap items-center gap-3 rounded-sm bg-warning-soft px-3.5 py-2.5 text-[15px]">
                                <p class="min-w-0 flex-[1_1_260px]">{{ trans_choice('clients::clients.groups.legacy', $legacy[$c->id], ['count' => $legacy[$c->id], 'badge' => $c->badge]) }}</p>
                                <button type="button" wire:click="adopt('{{ $c->public_id }}')" wire:loading.attr="disabled" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm bg-chrome px-3.5 text-sm font-semibold text-on-chrome">{{ $g('adopt') }}</button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($archived->isNotEmpty())
            <details class="rounded-md border border-line bg-surface px-4 py-3">
                <summary class="cursor-pointer text-[15px] font-semibold">{{ trans_choice('clients::clients.groups.archived_title', $archived->count(), ['count' => $archived->count()]) }}</summary>
                <ul class="mt-3 grid gap-2">
                    @foreach ($archived as $c)
                        <li wire:key="conv-old-{{ $c->public_id }}" class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-ink-muted">{{ $c->name->in() }} · {{ trans_choice('clients::clients.groups.members', $c->members_count, ['count' => $c->members_count]) }}</span>
                            <button type="button" wire:click="archiveConvention('{{ $c->public_id }}', false)" class="{{ $ghost }}">{{ $g('restore') }}</button>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>

    {{-- Étiquettes --}}
    <section aria-labelledby="tags-title" class="grid gap-4">
        <div class="grid gap-0.5">
            <h2 id="tags-title" class="text-[22px] font-extrabold leading-tight">{{ $g('tags') }}</h2>
            <p class="text-[15px] text-ink-muted">{{ $g('tags_hint') }}</p>
        </div>

        <div class="grid gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            @if ($tags->isNotEmpty())
                <ul class="flex flex-wrap gap-2">
                    @foreach ($tags as $t)
                        <li wire:key="tag-{{ $t->public_id }}">
                            @if ($renaming === $t->public_id)
                                <form wire:submit="saveTagName" class="flex items-center gap-1.5">
                                    <label for="tag-rename" class="sr-only">{{ $g('rename') }}</label>
                                    <input id="tag-rename" wire:model="tagName" maxlength="40" autofocus x-on:keydown.escape="$wire.set('renaming', null)"
                                           class="h-10 w-44 rounded-full border-2 border-ink bg-surface px-3.5 text-[15px] font-semibold">
                                    <button type="submit" class="ng-press flex size-10 items-center justify-center rounded-full bg-chrome text-on-chrome" aria-label="{{ $g('save') }}"><x-ui.icon name="check" :size="18" :stroke="2" /></button>
                                </form>
                                @error('tagName')<p role="alert" class="mt-1 text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                            @else
                                <span class="inline-flex h-10 items-center overflow-hidden rounded-full border border-line-control bg-surface text-[15px]">
                                    <button type="button" wire:click="renameTag('{{ $t->public_id }}')" class="flex h-full items-center gap-2 pl-3.5 pr-2 font-semibold hover:bg-surface-sunken" title="{{ $g('rename') }}">
                                        <x-ui.icon name="tag" :size="16" class="text-ink-muted" />{{ $t->name->in() }}
                                        <span class="text-sm font-normal text-ink-muted ng-tabular">{{ $t->people_count }}</span>
                                    </button>
                                    <button type="button" wire:click="archiveTag('{{ $t->public_id }}')" class="flex h-full w-9 items-center justify-center border-l border-line text-ink-muted hover:bg-surface-sunken hover:text-ink" aria-label="{{ $g('remove_tag', ['name' => $t->name->in()]) }}">
                                        <x-ui.icon name="x" :size="16" />
                                    </button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <form wire:submit="addTag" class="flex flex-wrap items-start gap-2">
                <div class="grid min-w-0 flex-[1_1_240px] gap-1">
                    <label for="tag-new" class="sr-only">{{ $g('new_tag') }}</label>
                    <input id="tag-new" wire:model="newTag" maxlength="40" placeholder="{{ $g('new_tag') }}" @error('newTag') aria-invalid="true" @enderror class="{{ $field }}">
                    @error('newTag')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-semibold hover:bg-surface-sunken">
                    <x-ui.icon name="plus" :size="18" />{{ $g('add') }}
                </button>
            </form>

            @if ($suggestions !== [])
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-ink-muted">{{ $g('suggested') }}</span>
                    @foreach ($suggestions as $s)
                        <button type="button" wire:click="addTag(@js($s))" class="ng-press inline-flex h-9 items-center gap-1 rounded-full border border-dashed border-line-control px-3 text-sm font-semibold hover:bg-surface-sunken">
                            <x-ui.icon name="plus" :size="14" />{{ $s }}
                        </button>
                    @endforeach
                </div>
            @endif

            @if ($archivedTags->isNotEmpty())
                <details>
                    <summary class="cursor-pointer text-sm font-semibold text-ink-muted">{{ trans_choice('clients::clients.groups.archived_tags', $archivedTags->count(), ['count' => $archivedTags->count()]) }}</summary>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($archivedTags as $t)
                            <li wire:key="tag-old-{{ $t->public_id }}">
                                <button type="button" wire:click="archiveTag('{{ $t->public_id }}', false)" class="ng-press inline-flex h-9 items-center gap-1.5 rounded-full border border-line px-3 text-sm text-ink-muted hover:bg-surface-sunken">
                                    {{ $t->name->in() }} · {{ $g('restore') }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </section>
</div>
