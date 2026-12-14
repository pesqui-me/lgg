{{-- Fiche client : effacer les données du client qui le demande (direction). Ouverte par le menu « … ». --}}
@php
    $e = fn (string $key, array $replace = []): string => __('clients::clients.erase.'.$key, $replace);
    $code = (string) $person->code;
@endphp
<div x-data="{ show: false, typed: '', code: @js($code) }" x-on:ng-erase-open.window="show = true; typed = ''; $wire.check()">
    <div x-show="show" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-40 flex items-end justify-center bg-scrim sm:items-center sm:p-6" x-on:keydown.escape.window="show = false">
        <section role="dialog" aria-modal="true" aria-labelledby="erase-title" x-trap.noscroll="show" class="max-h-[92dvh] w-full max-w-xl overflow-y-auto rounded-t-lg bg-surface shadow-sheet sm:rounded-lg">
            <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                <div class="min-w-0">
                    <h2 id="erase-title" class="text-xl font-extrabold leading-tight">{{ $e('title', ['name' => $person->fullName()]) }}</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ $e('intro') }}</p>
                </div>
                <button type="button" x-on:click="show = false" class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('clients::clients.profile.close') }}"><x-ui.icon name="x" :size="20" /></button>
            </div>

            <div class="grid gap-4 px-5 py-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-md border border-danger/30 bg-danger-soft p-3.5">
                        <p class="flex items-center gap-1.5 text-[13px] font-bold uppercase tracking-[0.06em] text-danger"><x-ui.icon name="eraser" :size="15" />{{ $e('gone_title') }}</p>
                        <ul class="mt-2 grid gap-1 text-[14px]">
                            @foreach (['identity', 'contact', 'photo', 'notes', 'card', 'groups', 'online'] as $item)
                                <li class="flex gap-2"><x-ui.icon name="x" :size="15" class="mt-0.5 text-danger" />{{ $e('gone.'.$item) }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="rounded-md border border-line bg-surface-sunken p-3.5">
                        <p class="flex items-center gap-1.5 text-[13px] font-bold uppercase tracking-[0.06em] text-ink-muted"><x-ui.icon name="lock" :size="15" />{{ $e('kept_title') }}</p>
                        <ul class="mt-2 grid gap-1 text-[14px]">
                            <li class="flex gap-2"><x-ui.icon name="check" :size="15" class="mt-0.5 text-success" />{{ $e('kept.code', ['code' => $code]) }}</li>
                            @foreach (['sales', 'entitlements', 'consents'] as $item)
                                <li class="flex gap-2"><x-ui.icon name="check" :size="15" class="mt-0.5 text-success" />{{ $e('kept.'.$item) }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <p class="text-[13.5px] text-ink-muted">
                    {{ $e('archive_hint') }}
                    @can('clients.export')
                        <a href="{{ route('clients.record', $person->public_id) }}" class="font-semibold text-brand-ink hover:underline">{{ $e('record_first') }}</a>
                    @endcan
                </p>

                @if ($blockers === null)
                    <p class="flex items-center gap-2 text-sm text-ink-muted" role="status"><x-ui.icon name="loader-circle" :size="16" class="animate-spin" />{{ $e('checking') }}</p>
                @elseif ($blockers !== [])
                    <div class="rounded-md border border-warning bg-warning-soft px-4 py-3" role="alert">
                        <p class="text-[15px] font-extrabold">{{ $e('blocked') }}</p>
                        <ul class="mt-1 grid gap-0.5 text-[14px]">
                            @foreach ($blockers as $blocker)
                                <li class="flex gap-2"><x-ui.icon name="circle-alert" :size="15" class="mt-0.5 text-warning" />{{ $blocker }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="flex justify-end">
                        <x-ui.button variant="secondary" x-on:click="show = false">{{ __('clients::clients.profile.close') }}</x-ui.button>
                    </div>
                @else
                    <form wire:submit="erase" class="grid gap-3">
                        <x-ui.input name="confirm" wire:model="confirm" x-model="typed" :label="$e('confirm', ['code' => $code])" autocomplete="off" autocapitalize="characters" spellcheck="false" class="font-mono uppercase tracking-wide" />
                        <div class="flex flex-wrap justify-end gap-2">
                            <x-ui.button variant="ghost" x-on:click="show = false">{{ __('clients::clients.profile.cancel') }}</x-ui.button>
                            <x-ui.button type="submit" variant="danger" x-bind:disabled="typed.trim().toUpperCase() !== code" wire:loading.attr="disabled" wire:target="erase">
                                <x-ui.icon name="eraser" :size="18" />{{ $e('action') }}
                            </x-ui.button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    </div>
</div>
