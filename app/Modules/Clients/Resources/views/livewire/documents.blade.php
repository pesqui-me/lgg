{{-- Bloc Documents de la fiche : pièces du client, leur état, et la fenêtre pour en ajouter une
     (photo ou fichier), la remplacer ou corriger sa date. Une photo s'ouvre en grand sur place,
     un PDF dans un onglet. --}}
@php
    $d = fn (string $key, array $replace = []): string => __('clients::clients.documents.'.$key, $replace);
    $short = fn ($date): string => $date->settings(['locale' => $locale])->isoFormat('D MMM');
    $long = fn ($date): string => $date->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
    $name = fn ($doc): string => \App\Modules\Clients\Queries\ClientDocuments::name($doc);
    $chip = 'ng-press inline-flex h-10 items-center gap-2 rounded-full border px-3.5 text-[14px] font-semibold';
    $current = $replacing ?? ($target !== null ? $documents->firstWhere('public_id', $target) : null);
@endphp
{{-- « Remplacer » d'un bandeau d'expiration (lien #doc-…) ouvre directement la fenêtre de remplacement. --}}
<div x-data="{ open: $wire.entangle('mode'), view: null, menu: null, archived: @js($archived) }" x-on:keydown.escape.window="view = null; menu = null"
     x-on:click.window="const a = $event.target.closest('a[href^=&quot;#doc-&quot;]'); if (a && !$el.contains(a) && !archived) { $event.preventDefault(); open = 'add'; $wire.replace(a.getAttribute('href').slice(5)) }">
    <section id="documents" aria-labelledby="docs-title" class="scroll-mt-24 rounded-md border border-line bg-surface">
        <div class="flex items-center justify-between gap-3 px-4 pt-4 pb-1 sm:px-5">
            <h2 id="docs-title" class="text-lg font-extrabold">{{ $d('title') }}</h2>
            @unless ($archived)
                <button type="button" x-on:click="open = 'add'; $wire.add()" class="ng-press inline-flex h-9 items-center gap-1.5 rounded-sm px-2.5 text-sm font-semibold text-brand-ink hover:bg-surface-sunken">
                    <x-ui.icon name="plus" :size="16" />{{ $d('add') }}
                </button>
            @endunless
        </div>

        @if ($documents->isEmpty())
            <p class="px-4 pt-1 pb-4 text-sm text-ink-muted sm:px-5">{{ $d('empty') }}</p>
        @else
            <ul class="divide-y divide-line pb-1">
                @foreach ($documents as $doc)
                    @php
                        $state = $doc->stateOn($today);
                        $url = route('clients.document', ['client' => $personPublicId, 'document' => $doc->public_id]);
                        $meta = array_filter([
                            $doc->kind !== \App\Modules\Clients\Enums\DocumentKind::Other ? $doc->label : null,
                            $doc->expires_on === null ? $d('undated') : ($state === \App\Modules\Clients\Enums\DocumentState::Valid ? $d('until', ['date' => $long($doc->expires_on)]) : null),
                            $doc->isPdf() ? $d('pdf') : null,
                        ]);
                    @endphp
                    <li id="doc-{{ $doc->public_id }}" wire:key="doc-{{ $doc->public_id }}" class="flex items-start gap-3 px-4 py-3 target:bg-brand-soft sm:px-5">
                        <span @class(['mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full',
                            'bg-danger-soft text-danger' => $state === \App\Modules\Clients\Enums\DocumentState::Expired,
                            'bg-warning-soft text-warning' => $state === \App\Modules\Clients\Enums\DocumentState::Expiring,
                            'bg-surface-sunken text-ink-muted' => in_array($state, [\App\Modules\Clients\Enums\DocumentState::Valid, \App\Modules\Clients\Enums\DocumentState::Undated], true)]) aria-hidden="true"><x-ui.icon :name="$doc->kind->icon()" :size="17" /></span>
                        <div class="min-w-0 flex-1">
                            @if ($doc->isPdf())
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="text-[15px] leading-snug font-semibold break-words hover:underline">{{ $name($doc) }}</a>
                            @else
                                <a href="{{ $url }}" x-on:click.prevent="view = { url: '{{ $url }}', name: @js($name($doc)) }" class="text-[15px] leading-snug font-semibold break-words hover:underline">{{ $name($doc) }}</a>
                            @endif
                            {{-- L'état d'abord, puis la précision et la date. --}}
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-muted">
                                @if ($state === \App\Modules\Clients\Enums\DocumentState::Expired)
                                    <x-ui.badge tone="danger">{{ $d('state.expired', ['date' => $short($doc->expires_on)]) }}</x-ui.badge>
                                @elseif ($state === \App\Modules\Clients\Enums\DocumentState::Expiring)
                                    <x-ui.badge tone="warning">{{ $d('state.expiring', ['date' => $short($doc->expires_on)]) }}</x-ui.badge>
                                @elseif ($state === \App\Modules\Clients\Enums\DocumentState::Valid)
                                    <x-ui.badge tone="success">{{ $d('state.valid') }}</x-ui.badge>
                                @endif
                                @if ($meta !== [])
                                    <span class="min-w-0 break-words">{{ implode(' · ', $meta) }}</span>
                                @endif
                            </div>
                        </div>
                        @unless ($archived)
                            <div class="relative" x-on:click.outside="if (menu === '{{ $doc->public_id }}') menu = null">
                                <button type="button" x-on:click="menu = menu === '{{ $doc->public_id }}' ? null : '{{ $doc->public_id }}'" x-bind:aria-expanded="menu === '{{ $doc->public_id }}'" aria-haspopup="menu"
                                        aria-label="{{ $d('more', ['document' => $name($doc)]) }}" title="{{ $d('more', ['document' => $name($doc)]) }}"
                                        class="ng-press flex size-9 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink"><x-ui.icon name="ellipsis" :size="18" /></button>
                                <div x-show="menu === '{{ $doc->public_id }}'" x-cloak x-transition.origin.top.right role="menu" class="absolute top-full right-0 z-30 mt-1 w-56 rounded-md border border-line bg-surface p-1.5 shadow-xl">
                                    <button type="button" role="menuitem" x-on:click="menu = null; open = 'add'; $wire.replace('{{ $doc->public_id }}')" class="ng-press flex h-10 w-full items-center gap-2.5 rounded-sm px-3 text-left text-[15px] font-semibold hover:bg-surface-sunken"><x-ui.icon name="refresh-cw" :size="16" />{{ $d('replace') }}</button>
                                    <button type="button" role="menuitem" x-on:click="menu = null; open = 'edit'; $wire.edit('{{ $doc->public_id }}')" class="ng-press flex h-10 w-full items-center gap-2.5 rounded-sm px-3 text-left text-[15px] font-semibold hover:bg-surface-sunken"><x-ui.icon name="pencil" :size="16" />{{ $d('edit') }}</button>
                                    <div class="my-1 h-px bg-line" role="separator"></div>
                                    <button type="button" role="menuitem" wire:click="remove('{{ $doc->public_id }}')" wire:confirm="{{ $d('remove_confirm', ['document' => $name($doc)]) }}" x-on:click="menu = null" class="ng-press flex h-10 w-full items-center gap-2.5 rounded-sm px-3 text-left text-[15px] font-semibold text-danger hover:bg-surface-sunken"><x-ui.icon name="trash-2" :size="16" />{{ $d('remove') }}</button>
                                </div>
                            </div>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Une photo de document, en grand, sans quitter la fiche. --}}
        <div x-show="view" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-50 flex flex-col bg-[rgba(20,20,18,.92)] p-3 sm:p-6" x-on:click.self="view = null">
            <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 pb-3 text-ink-inverse">
                <p class="truncate text-lg font-bold" x-text="view?.name"></p>
                <div class="flex items-center gap-2">
                    <a x-bind:href="view?.url" target="_blank" rel="noopener" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm border border-white/30 px-3 text-sm font-semibold hover:bg-white/10"><x-ui.icon name="share" :size="16" />{{ $d('open_tab') }}</a>
                    <button type="button" x-on:click="view = null" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-white/10" aria-label="{{ $d('close') }}"><x-ui.icon name="x" :size="22" /></button>
                </div>
            </div>
            <div class="flex min-h-0 flex-1 items-center justify-center" x-on:click.self="view = null">
                <img x-bind:src="view?.url" x-bind:alt="view?.name" class="max-h-full max-w-full rounded-md bg-white object-contain shadow-sheet">
            </div>
        </div>

    {{-- Ajouter, remplacer ou corriger un document. --}}
        <div x-show="open !== ''" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-40 flex items-end justify-center bg-scrim sm:items-center sm:p-6" x-on:keydown.escape.window="if (open !== '') { open = ''; $wire.close() }">
            <section role="dialog" aria-modal="true" aria-labelledby="doc-dialog-title" x-trap.noscroll="open !== ''"
                     x-data="ngDocument({ model: 'file' })" x-effect="if (open === '') reset()"
                     class="flex max-h-[94dvh] w-full max-w-xl flex-col overflow-hidden rounded-t-lg bg-surface shadow-sheet sm:rounded-lg">
                <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4">
                    <h2 id="doc-dialog-title" class="text-xl font-extrabold">
                        @if ($mode === 'edit' && $current)
                            {{ $d('edit_title', ['document' => $name($current)]) }}
                        @elseif ($current)
                            {{ $d('replace_title', ['document' => $name($current)]) }}
                        @else
                            {{ $d('add_title') }}
                        @endif
                    </h2>
                    <button type="button" x-on:click="open = ''; $wire.close()" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $d('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <form id="doc-form" wire:submit="save" class="grid gap-5 overflow-y-auto px-5 py-4">
                    @if ($mode !== 'edit')
                        {{-- Le fichier : photo (téléphone, tablette ou webcam) ou import. --}}
                        <div class="grid gap-2">
                            <p class="text-[13px] font-semibold tracking-wide">{{ $d('file') }}</p>
                            <input type="file" x-ref="capture" accept="image/*" capture="environment" class="hidden" x-on:change="chosen($event)">
                            <input type="file" x-ref="browse" accept="image/jpeg,image/png,image/webp,application/pdf,.pdf" class="hidden" x-on:change="chosen($event)">

                            <div x-show="camera" x-cloak class="grid gap-2">
                                <div class="relative overflow-hidden rounded-md bg-chrome">
                                    <video x-ref="video" playsinline muted class="aspect-[4/3] w-full object-cover"></video>
                                    {{-- Cadre au format carte : on y pose la pièce. --}}
                                    <span class="pointer-events-none absolute inset-[12%_10%] rounded-md border-2 border-dashed border-white/80" aria-hidden="true"></span>
                                    <p x-show="cameraError === 'denied'" class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm font-semibold text-on-chrome">{{ $d('camera.denied') }}</p>
                                    <p x-show="cameraError === 'missing'" class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm font-semibold text-on-chrome">{{ $d('camera.missing') }}</p>
                                </div>
                                <div class="flex gap-2">
                                    <x-ui.button type="button" x-ref="snap" x-on:click="snap()" x-bind:disabled="!stream" class="flex-1"><x-ui.icon name="camera" :size="18" />{{ $d('snap') }}</x-ui.button>
                                    <x-ui.button type="button" variant="ghost" x-on:click="stopCamera()">{{ $d('camera_cancel') }}</x-ui.button>
                                </div>
                            </div>

                            <div x-show="!camera && !picked" class="grid gap-2 rounded-md border-2 border-dashed p-4 transition-colors"
                                 x-bind:class="dragging ? 'border-brand bg-brand-soft' : 'border-line-control bg-surface-sunken/40'"
                                 x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop.prevent="dropped($event)">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <button type="button" x-on:click="photograph()" class="ng-press flex h-14 items-center justify-center gap-2 rounded-sm bg-brand px-4 text-[15px] font-extrabold text-on-brand hover:bg-brand-strong"><x-ui.icon name="camera" :size="20" />{{ $d('photograph') }}</button>
                                    <button type="button" x-on:click="browse()" class="ng-press flex h-14 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-semibold hover:border-ink"><x-ui.icon name="upload" :size="20" />{{ $d('browse') }}</button>
                                </div>
                                <p class="text-center text-[13px] text-ink-muted pointer-coarse:hidden">{{ $d('drop') }}</p>
                            </div>

                            <div x-show="picked" x-cloak class="grid gap-2 rounded-md border border-line p-3">
                                <div class="flex items-center gap-3">
                                    <template x-if="picked && !picked.pdf">
                                        <img x-bind:src="picked.url" alt="" class="h-20 w-28 shrink-0 rounded-sm bg-surface-sunken object-contain">
                                    </template>
                                    <template x-if="picked && picked.pdf">
                                        <span class="flex h-20 w-16 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink-muted"><x-ui.icon name="file-text" :size="28" /></span>
                                    </template>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[15px] font-semibold" x-text="picked?.name"></p>
                                        <p class="text-[13px] text-ink-muted" x-text="picked ? size(picked.size) : ''"></p>
                                    </div>
                                    <button type="button" x-on:click="reset()" x-bind:disabled="busy" class="ng-press inline-flex h-9 items-center rounded-sm px-2.5 text-sm font-semibold text-brand-ink hover:bg-surface-sunken disabled:opacity-50">{{ $d('change') }}</button>
                                </div>
                                <div x-show="busy || progress < 100" class="h-1.5 overflow-hidden rounded-full bg-surface-sunken" role="progressbar" aria-label="{{ $d('uploading') }}" x-bind:aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
                                    <div class="h-full rounded-full bg-brand transition-[width] duration-200" x-bind:style="`width: ${progress}%`"></div>
                                </div>
                            </div>

                            <p x-show="failed === 'type'" x-cloak class="text-sm text-danger">{{ $d('failed.type') }}</p>
                            <p x-show="failed === 'too_big'" x-cloak class="text-sm text-danger">{{ $d('failed.too_big') }}</p>
                            <p x-show="failed === 'upload'" x-cloak class="text-sm text-danger">{{ $d('failed.upload') }}</p>
                            @error('file') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    {{-- Le type : un toucher. --}}
                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-semibold tracking-wide">{{ $d('kind') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($kinds as $k)
                                <label wire:key="kind-{{ $k->value }}" class="{{ $chip }} cursor-pointer has-checked:border-ink has-checked:bg-ink has-checked:text-ink-inverse border-line-control bg-surface hover:bg-surface-sunken has-focus-visible:ring-2 has-focus-visible:ring-brand">
                                    <input type="radio" wire:model.live="kind" value="{{ $k->value }}" class="sr-only">
                                    <x-ui.icon :name="$k->icon()" :size="16" />{{ $d('kinds.'.$k->value) }}
                                </label>
                            @endforeach
                        </div>
                        @error('kind') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    </fieldset>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="label" id="doc-label" wire:model="label" maxlength="80" :label="$kind === 'other' ? $d('label') : $d('label_optional')" :hint="$d('label_hint')" />
                        <x-ui.input name="expiresOn" id="doc-expires" type="date" wire:model="expiresOn" :label="$d('expires')" :hint="$kind === 'student_card' ? $d('expires_hint_student') : $d('expires_hint')" />
                    </div>
                </form>

                <div class="flex items-center justify-end gap-2 border-t border-line bg-surface-sunken/50 px-5 py-3">
                    <x-ui.button variant="ghost" x-on:click="open = ''; $wire.close()">{{ $d('cancel') }}</x-ui.button>
                    <x-ui.button type="submit" form="doc-form" x-bind:disabled="busy || camera" wire:loading.attr="disabled" wire:target="save,file">{{ $d('save') }}</x-ui.button>
                </div>
            </section>
        </div>
</div>
