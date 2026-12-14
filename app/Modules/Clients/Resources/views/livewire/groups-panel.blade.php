{{-- Fiche client : convention (badge, matricule) et étiquettes. Chaque toucher enregistre. --}}
@php
    $g = fn (string $key, array $replace = []): string => __('clients::clients.groups.'.$key, $replace);
    $pill = 'ng-press inline-flex h-10 items-center gap-2 rounded-full border px-3.5 text-[15px] font-semibold disabled:cursor-progress';
@endphp
<div>
    @if ($conventions->isNotEmpty() || $tags->isNotEmpty() || $canConfigure)
        <section aria-labelledby="groups-{{ $personId }}" class="grid gap-4 rounded-md border border-line bg-surface p-5 sm:p-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="groups-{{ $personId }}" class="text-lg font-extrabold">{{ $g('panel_title') }}</h2>
                <p class="text-sm font-semibold text-success" role="status" wire:loading.remove>
                    @if ($saved !== '')<span wire:key="saved-{{ $saved }}-{{ now()->getTimestamp() }}" x-data x-init="setTimeout(() => $el.remove(), 2200)" class="inline-flex items-center gap-1"><x-ui.icon name="check" :size="16" :stroke="2" />{{ $g('saved') }}</span>@endif
                </p>
            </div>

            @if ($conventions->isNotEmpty())
                <div class="grid gap-2.5">
                    <p class="text-sm font-bold">{{ $g('convention') }}</p>
                    @if ($canManage)
                        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ $g('convention') }}">
                            <button type="button" role="radio" aria-checked="{{ $person->convention_id === null ? 'true' : 'false' }}" wire:click="pickConvention(null)" wire:loading.attr="disabled"
                                    class="{{ $pill }} {{ $person->convention_id === null ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:bg-surface-sunken' }}">{{ $g('none') }}</button>
                            @foreach ($conventions as $c)
                                @php($on = $person->convention_id === $c->id)
                                <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="pick-{{ $c->public_id }}" wire:click="pickConvention('{{ $c->public_id }}')" wire:loading.attr="disabled"
                                        class="{{ $pill }} {{ $on ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:bg-surface-sunken' }}">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="{{ $on ? $c->color : 'none' }}" stroke="{{ $c->color }}" stroke-width="2" stroke-linejoin="round" aria-hidden="true" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>
                                    {{ $c->name->in() }}@if ($c->isArchived())<span class="text-sm font-normal text-ink-muted">· {{ $g('ended') }}</span>@endif
                                </button>
                            @endforeach
                        </div>
                        @error('convention')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                        @if ($person->convention?->asks_reference)
                            <div class="grid max-w-sm gap-1.5">
                                <label for="conv-ref-{{ $personId }}" class="text-sm font-semibold">{{ $g('reference') }}</label>
                                <input id="conv-ref-{{ $personId }}" wire:model="reference" wire:blur="saveReference" x-on:keydown.enter.prevent="$wire.saveReference()" maxlength="40" autocomplete="off"
                                       @error('reference') aria-invalid="true" @enderror
                                       class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base hover:border-ink-muted">
                                @error('reference')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    @elseif ($person->convention !== null)
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.partner :label="$person->convention->name->in()" :color="$person->convention->color" />
                            @if ($person->convention_ref)<span class="text-sm text-ink-muted">{{ $g('reference') }} : {{ $person->convention_ref }}</span>@endif
                        </div>
                    @else
                        <p class="text-[15px] text-ink-muted">{{ $g('none') }}</p>
                    @endif
                </div>
            @endif

            @if ($tags->isNotEmpty())
                <div class="grid gap-2.5">
                    <p class="text-sm font-bold">{{ $g('tags') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($tags as $t)
                            @php($on = in_array($t->id, $chosen, true))
                            @if ($canManage)
                                <button type="button" aria-pressed="{{ $on ? 'true' : 'false' }}" wire:key="tag-{{ $t->public_id }}" wire:click="toggleTag({{ $t->id }})" wire:loading.attr="disabled"
                                        class="{{ $pill }} {{ $on ? 'border-ink bg-ink text-ink-inverse' : 'border-dashed border-line-control bg-surface hover:bg-surface-sunken' }}">
                                    <x-ui.icon :name="$on ? 'check' : 'plus'" :size="16" :stroke="2" />{{ $t->name->in() }}
                                </button>
                            @elseif ($on)
                                <span class="inline-flex h-8 items-center gap-1.5 rounded-full bg-surface-sunken px-3 text-sm font-semibold"><x-ui.icon name="tag" :size="14" />{{ $t->name->in() }}</span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($conventions->isEmpty() && $tags->isEmpty() && $canConfigure)
                <p class="text-[15px] text-ink-muted">{{ $g('panel_empty') }} <a href="{{ route('settings.conventions') }}" wire:navigate class="font-semibold text-brand-ink underline underline-offset-2">{{ $g('panel_settings') }}</a></p>
            @endif
        </section>
    @endif
</div>
