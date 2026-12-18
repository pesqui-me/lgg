{{-- Réglages › Accès (direction) : la sortie au 2e passage et le temps « en salle », par salle.
     Chaque changement s'enregistre aussitôt. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('access::access.settings.'.$key, $replace);
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink disabled:cursor-progress focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $section = 'grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5';
    $hours = fn (int $minutes): string => $minutes % 60 === 0
        ? __('access::access.duration.whole_hours', ['h' => intdiv($minutes, 60)])
        : ($minutes < 60 ? __('access::access.duration.minutes', ['m' => $minutes]) : __('access::access.duration.hours', ['h' => intdiv($minutes, 60), 'm' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]));
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @if ($branch !== null && count($branches) > 1)
            <div class="inline-flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5" role="group" aria-label="{{ $t('branch') }}">
                @foreach ($branches as $b)
                    <button type="button" wire:click="pick({{ $b->id }})" aria-pressed="{{ $b->id === $branch->id ? 'true' : 'false' }}"
                            @class(['ng-press min-h-10 rounded-[5px] px-3.5 text-sm font-bold', 'bg-ink text-ink-inverse' => $b->id === $branch->id, 'hover:bg-surface-sunken' => $b->id !== $branch->id])>{{ $b->name }}</button>
                @endforeach
            </div>
        @endif
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif
    @if ($error !== '')
        <p role="alert" class="flex max-w-[880px] items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}
        </p>
    @endif

    @if ($branch === null)
        <p class="rounded-md border border-line bg-surface p-6 text-ink-muted">{{ $t('no_branch') }}</p>
    @else
        <div class="grid max-w-[880px] grid-cols-1 gap-4">
            <section aria-labelledby="access-passages" class="{{ $section }}">
                <h2 id="access-passages" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="scan-line" :size="18" />{{ $t('passages') }}</h2>
                <div class="flex items-start gap-3.5">
                    <div class="min-w-0 flex-1">
                        <p id="access-exit" class="text-[15px] font-bold">{{ $t('exit_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('exit_hint') }}</p>
                    </div>
                    <button type="button" role="switch" aria-checked="{{ $exitOnRescan ? 'true' : 'false' }}" aria-labelledby="access-exit"
                            wire:click="flipExit" wire:loading.attr="disabled" wire:target="flipExit" class="{{ $switch }}">
                        <span class="{{ $knob }}"></span>
                    </button>
                </div>
                <div class="grid gap-2.5 border-t border-line pt-4">
                    <div>
                        <p id="access-stay" class="text-[15px] font-bold">{{ $t('stay_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('stay_hint') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-1.5" role="group" aria-labelledby="access-stay">
                        @foreach ($choices as $m)
                            <button type="button" wire:click="stay({{ $m }})" aria-pressed="{{ $stay === $m ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3.5 text-sm font-bold ng-tabular', 'border-ink bg-ink text-ink-inverse' => $stay === $m, 'border-line-control bg-surface hover:border-ink' => $stay !== $m])>{{ $hours($m) }}</button>
                        @endforeach
                    </div>
                </div>
            </section>

            <section aria-labelledby="access-let" class="{{ $section }}">
                <h2 id="access-let" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="user-check" :size="18" />{{ $t('let_in') }}</h2>
                <div class="flex items-start gap-3.5">
                    <div class="min-w-0 flex-1">
                        <p id="access-let-on" class="text-[15px] font-bold">{{ $t('let_in_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('let_in_hint') }}</p>
                    </div>
                    <button type="button" role="switch" aria-checked="{{ $letIn ? 'true' : 'false' }}" aria-labelledby="access-let-on"
                            wire:click="flipLetIn" wire:loading.attr="disabled" wire:target="flipLetIn" class="{{ $switch }}">
                        <span class="{{ $knob }}"></span>
                    </button>
                </div>
                @if ($letIn)
                    <div class="grid gap-2.5 border-t border-line pt-4">
                        <div>
                            <p id="access-free" class="text-[15px] font-bold">{{ $t('free_title') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('free_hint') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-1.5" role="group" aria-labelledby="access-free">
                            @foreach ($freeChoices as $n)
                                <button type="button" wire:click="letInFree({{ $n }})" aria-pressed="{{ $letInFree === $n ? 'true' : 'false' }}"
                                        @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $letInFree === $n, 'border-line-control bg-surface hover:border-ink' => $letInFree !== $n])>{{ trans_choice('access::access.settings.free_choice', $n, ['count' => $n]) }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            <section aria-labelledby="access-journal" class="{{ $section }}">
                <h2 id="access-journal" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="history" :size="18" />{{ $t('journal') }}</h2>
                <p class="text-[14px]">{{ $t('journal_hint') }}</p>
                <p class="rounded-sm bg-surface-sunken px-3 py-2.5 text-[13px] text-ink-muted">{{ $t('next') }}</p>
            </section>
        </div>
    @endif
</div>
