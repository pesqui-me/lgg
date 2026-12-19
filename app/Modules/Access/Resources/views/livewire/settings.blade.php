{{-- Réglages › Accès (direction) : horaires de la salle, sortie au 2e passage, temps « en salle »,
     « laisser entrer », et ce que donne chaque formule à la porte. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('access::access.settings.'.$key, $replace);
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink disabled:cursor-progress focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $input = 'h-10 w-full min-w-0 rounded-sm border border-line-control bg-surface px-2.5 text-[15px] ng-tabular focus:border-ink focus:outline-none disabled:opacity-40';
    $dayName = fn (int $d): string => __('access::access.settings.days.'.$d);
    $dayShort = fn (int $d): string => __('catalog::catalog.access.days.short.'.$d);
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
            <section aria-labelledby="access-hours" class="{{ $section }}">
                <div>
                    <h2 id="access-hours" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="clock" :size="18" />{{ $t('hours') }}</h2>
                    <p class="mt-1 text-[13px] text-ink-muted">{{ $t('hours_hint') }}</p>
                </div>
                <form wire:submit="saveHours" class="grid gap-2">
                    <div class="grid max-w-[560px] grid-cols-[6.5rem_minmax(0,1fr)_minmax(0,1fr)_3rem] items-center gap-x-3 gap-y-2">
                        <span></span>
                        <span class="text-[12px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('opens') }}</span>
                        <span class="text-[12px] font-bold uppercase tracking-wide text-ink-muted">{{ $t('closes') }}</span>
                        <span aria-hidden="true"></span>
                        @foreach ($week as $d => $row)
                            <span id="day-{{ $d }}" class="text-[15px] font-bold">{{ $dayName($d) }}</span>
                            <input type="text" inputmode="numeric" maxlength="5" pattern="[0-2][0-9]:[0-5][0-9]" wire:model="week.{{ $d }}.from" aria-label="{{ $t('opens') }} · {{ $dayName($d) }}" class="{{ $input }}" @disabled(! $row['open'])>
                            <input type="text" inputmode="numeric" maxlength="5" pattern="[0-2][0-9]:[0-5][0-9]" wire:model="week.{{ $d }}.to" aria-label="{{ $t('closes') }} · {{ $dayName($d) }}" class="{{ $input }}" @disabled(! $row['open'])>
                            <button type="button" role="switch" aria-checked="{{ $row['open'] ? 'true' : 'false' }}" aria-label="{{ $t('open_day') }} · {{ $dayName($d) }}"
                                    wire:click="flipDay({{ $d }})" class="{{ $switch }}"><span class="{{ $knob }}"></span></button>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <x-ui.button type="submit" variant="dark" wire:loading.attr="disabled" wire:target="saveHours">{{ $t('save_hours') }}</x-ui.button>
                        <p class="text-[13px] text-ink-muted">{{ $t('hours_closing') }}</p>
                    </div>
                </form>
            </section>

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

            <section aria-labelledby="access-capacity" class="{{ $section }}">
                <h2 id="access-capacity" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="users" :size="18" />{{ $t('capacity') }}</h2>
                <form wire:submit="saveCapacity" class="flex flex-wrap items-end gap-3">
                    <label for="access-places" class="grid gap-1">
                        <span class="text-[15px] font-bold">{{ $t('capacity_title') }}</span>
                        <span class="text-[13px] text-ink-muted">{{ $t('capacity_hint', ['percent' => \App\Modules\Access\Queries\AccessRules::FULL_PERCENT]) }}</span>
                        <input id="access-places" wire:model="places" inputmode="numeric" maxlength="5" placeholder="60" class="{{ $input }} mt-1 w-32">
                    </label>
                    <x-ui.button type="submit" variant="secondary">{{ $t('capacity_save') }}</x-ui.button>
                </form>
            </section>

            <section aria-labelledby="access-offline" class="{{ $section }}">
                <h2 id="access-offline" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="wifi-off" :size="18" />{{ $t('offline') }}</h2>
                <div class="flex items-start gap-3.5">
                    <div class="min-w-0 flex-1">
                        <p id="access-offline-on" class="text-[15px] font-bold">{{ $t('offline_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('offline_hint') }}</p>
                    </div>
                    <button type="button" role="switch" aria-checked="{{ $offlineDesk ? 'true' : 'false' }}" aria-labelledby="access-offline-on"
                            wire:click="flipOfflineDesk" wire:loading.attr="disabled" wire:target="flipOfflineDesk" class="{{ $switch }}">
                        <span class="{{ $knob }}"></span>
                    </button>
                </div>
            </section>

            <section aria-labelledby="access-cards" class="{{ $section }}">
                <h2 id="access-cards" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="smartphone" :size="18" />{{ $t('cards') }}</h2>
                <div class="flex items-start gap-3.5">
                    <div class="min-w-0 flex-1">
                        <p id="access-live-on" class="text-[15px] font-bold">{{ $t('live_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('live_hint') }}</p>
                    </div>
                    <button type="button" role="switch" aria-checked="{{ $liveQr ? 'true' : 'false' }}" aria-labelledby="access-live-on"
                            wire:click="flipLiveQr" wire:loading.attr="disabled" wire:target="flipLiveQr" class="{{ $switch }}">
                        <span class="{{ $knob }}"></span>
                    </button>
                </div>
                <div class="grid gap-2.5 border-t border-line pt-4">
                    <div>
                        <p id="access-lent" class="text-[15px] font-bold">{{ $t('lent_title') }}</p>
                        <p class="text-[13px] text-ink-muted">{{ $t('lent_hint') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-1.5" role="group" aria-labelledby="access-lent">
                        @foreach ($lentChoices as $n)
                            <button type="button" wire:click="lentMinutes({{ $n }})" aria-pressed="{{ $lent === $n ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $lent === $n, 'border-line-control bg-surface hover:border-ink' => $lent !== $n])>{{ $n === 0 ? $t('lent_off') : $hours($n) }}</button>
                        @endforeach
                    </div>
                </div>
            </section>

            <section aria-labelledby="access-points" class="{{ $section }}">
                <div>
                    <h2 id="access-points" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="log-in" :size="18" />{{ $t('points') }}</h2>
                    <p class="text-[13px] text-ink-muted">{{ $t('points_hint') }}</p>
                </div>
                <ul class="grid grid-cols-1 divide-y divide-line rounded-sm border border-line">
                    <li class="flex items-center gap-3 px-3.5 py-3">
                        <x-ui.icon name="monitor-smartphone" :size="20" class="shrink-0 text-ink-muted" />
                        <div class="min-w-0 flex-1">
                            <p class="text-[15px] font-bold">{{ $t('point_desk') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('point_desk_hint') }}</p>
                        </div>
                    </li>
                    @foreach ($points as $p)
                        @php
                            $kiosk = $p->kind === \App\Modules\Access\Enums\PointKind::Kiosk;
                            $local = fn ($at) => $at->setTimezone($timezone);
                        @endphp
                        <li wire:key="point-{{ $p->public_id }}" @class(['grid gap-2 px-3.5 py-3', 'opacity-60' => ! $p->isActive()])>
                            <div class="flex items-center gap-3">
                                <x-ui.icon :name="$kiosk ? 'qr-code' : 'repeat'" :size="20" class="shrink-0 text-ink-muted" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[15px] font-bold">{{ $p->name }}</p>
                                    <p class="text-[13px] text-ink-muted">
                                        {{ $t('point_kinds.'.$p->kind->value) }} · {{ $t('point_directions.'.$p->direction->value) }}
                                        @if (! $p->isActive())
                                            · {{ $t('point_off') }}
                                        @elseif ($kiosk && $p->isPaired())
                                            · {{ $t('point_paired', ['date' => $local($p->paired_at)->locale(app()->getLocale())->isoFormat('D MMM')]) }}@if ($p->last_seen_at) · {{ $t('point_seen', ['time' => $local($p->last_seen_at)->format('H:i')]) }}@endif
                                        @elseif (! $kiosk)
                                            · {{ $t('point_turnstile_later') }}
                                        @endif
                                    </p>
                                </div>
                                @if ($kiosk)
                                    <button type="button" wire:click="renewPoint('{{ $p->public_id }}')" class="ng-press inline-flex min-h-10 items-center rounded-sm border border-line-control px-3 text-sm font-bold hover:border-ink">{{ $p->isPaired() ? $t('point_new_tablet') : $t('point_new_code') }}</button>
                                @endif
                                <button type="button" wire:click="switchPoint('{{ $p->public_id }}')" class="ng-press inline-flex min-h-10 items-center rounded-sm border border-line-control px-3 text-sm font-bold hover:border-ink">{{ $p->isActive() ? $t('point_switch_off') : $t('point_switch_on') }}</button>
                            </div>
                            @if ($kiosk && ! $p->isPaired() && $p->pairing_code !== null && $p->pairing_expires_at?->isFuture())
                                <div class="grid gap-1 rounded-sm bg-surface-sunken px-3.5 py-3 text-[14px]">
                                    <p>{{ $t('point_pair_steps', ['url' => route('access.kiosk.pair')]) }}</p>
                                    <p class="text-[24px] font-extrabold tracking-[0.2em] ng-tabular">{{ $p->pairing_code }}</p>
                                    <p class="text-[13px] text-ink-muted">{{ $t('point_pair_until', ['time' => $local($p->pairing_expires_at)->format('H:i')]) }}</p>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <form wire:submit="addPoint" class="grid gap-3 border-t border-line pt-4">
                    <p class="text-[15px] font-bold">{{ $t('point_add') }}</p>
                    <label for="point-name" class="grid gap-1">
                        <span class="text-[13px] font-semibold">{{ $t('point_name') }}</span>
                        <input id="point-name" wire:model="pointName" maxlength="60" placeholder="{{ $t('point_name_example') }}" class="{{ $input }} max-w-md">
                    </label>
                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ $t('point_kind') }}">
                        @foreach (['kiosk', 'turnstile'] as $kind)
                            <button type="button" wire:click="$set('pointKind', '{{ $kind }}')" aria-pressed="{{ $pointKind === $kind ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $pointKind === $kind, 'border-line-control bg-surface hover:border-ink' => $pointKind !== $kind])>{{ $t('point_kinds.'.$kind) }}</button>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ $t('point_direction') }}">
                        @foreach (['in', 'out', 'both'] as $dir)
                            <button type="button" wire:click="$set('pointDirection', '{{ $dir }}')" aria-pressed="{{ $pointDirection === $dir ? 'true' : 'false' }}"
                                    @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3.5 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $pointDirection === $dir, 'border-line-control bg-surface hover:border-ink' => $pointDirection !== $dir])>{{ $t('point_directions.'.$dir) }}</button>
                        @endforeach
                    </div>
                    <div><button type="submit" class="ng-press inline-flex min-h-11 items-center gap-2 rounded-sm bg-ink px-4 text-sm font-bold text-ink-inverse"><x-ui.icon name="plus" :size="16" />{{ $t('point_add_button') }}</button></div>
                </form>
            </section>

            <section aria-labelledby="access-offers" class="{{ $section }}">
                <div>
                    <h2 id="access-offers" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="ticket" :size="18" />{{ $t('offers') }}</h2>
                    <p class="mt-1 text-[13px] text-ink-muted">{{ $t('offers_hint') }}</p>
                </div>
                @if ($offers === [])
                    <p class="text-[14px] text-ink-muted">{{ $t('no_offers') }}</p>
                @else
                    <ul class="grid grid-cols-1 divide-y divide-line border-t border-line">
                        @foreach ($offers as $o)
                            <li wire:key="offer-{{ $o->offerPublicId }}" class="grid gap-3 py-3">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <p class="min-w-0 flex-1 text-[15px] font-bold">{{ $o->name }}</p>
                                    @if ($editing !== $o->offerPublicId)
                                        <x-ui.button type="button" variant="secondary" wire:click="editOffer('{{ $o->offerPublicId }}')">{{ $t('edit') }}</x-ui.button>
                                    @endif
                                </div>
                                @if ($editing !== $o->offerPublicId)
                                    <dl class="grid gap-x-6 gap-y-1 text-[14px] sm:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)]">
                                        <div class="flex gap-2"><dt class="text-ink-muted">{{ $t('access_hours') }}</dt><dd @class(['font-semibold', 'text-warning' => $o->limited()])>{{ $o->describe() }}</dd></div>
                                        <div class="flex gap-2"><dt class="text-ink-muted">{{ $t('guests') }}</dt><dd class="font-semibold">{{ trans_choice('access::access.settings.guests_value', $o->guestsPerMonth, ['count' => $o->guestsPerMonth]) }}</dd></div>
                                        @if ($multi)
                                            <div class="flex gap-2"><dt class="text-ink-muted">{{ $t('visits') }}</dt><dd class="font-semibold">{{ $o->allBranches ? $t('all_branches') : trans_choice('access::access.settings.visits_value', $o->visitsElsewhere, ['count' => $o->visitsElsewhere]) }}</dd></div>
                                        @endif
                                    </dl>
                                @else
                                    <form wire:submit="saveOffer" class="grid gap-3 rounded-sm bg-surface-sunken p-3">
                                        <p class="text-[14px] font-bold">{{ $t('access_hours') }}</p>
                                        @if ($ranges === [])
                                            <p class="text-[14px] text-ink-muted">{{ $t('any_time') }}</p>
                                        @endif
                                        @foreach ($ranges as $i => $slot)
                                            <div wire:key="slot-{{ $i }}" class="grid gap-2 rounded-sm border border-line bg-surface p-2.5">
                                                <div class="flex flex-wrap gap-1" role="group" aria-label="{{ $t('slot_days') }}">
                                                    @foreach (range(1, 7) as $d)
                                                        <button type="button" wire:click="flipSlotDay({{ $i }}, {{ $d }})" aria-pressed="{{ in_array($d, $slot['days'], true) ? 'true' : 'false' }}" aria-label="{{ $dayName($d) }}"
                                                                @class(['ng-press inline-flex size-10 items-center justify-center rounded-sm border text-[13px] font-bold', 'border-ink bg-ink text-ink-inverse' => in_array($d, $slot['days'], true), 'border-line-control bg-surface hover:border-ink' => ! in_array($d, $slot['days'], true)])>{{ $dayShort($d) }}</button>
                                                    @endforeach
                                                </div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <label class="text-[13px] text-ink-muted" for="slot-from-{{ $i }}">{{ $t('from') }}</label>
                                                    <input id="slot-from-{{ $i }}" type="text" inputmode="numeric" maxlength="5" wire:model="ranges.{{ $i }}.from" class="{{ $input }} !w-24">
                                                    <label class="text-[13px] text-ink-muted" for="slot-to-{{ $i }}">{{ $t('to') }}</label>
                                                    <input id="slot-to-{{ $i }}" type="text" inputmode="numeric" maxlength="5" wire:model="ranges.{{ $i }}.to" class="{{ $input }} !w-24">
                                                    <button type="button" wire:click="removeSlot({{ $i }})" class="ml-auto rounded-sm px-2 py-1 text-[13px] font-bold text-danger hover:bg-danger-soft">{{ $t('remove_slot') }}</button>
                                                </div>
                                            </div>
                                        @endforeach
                                        @if (count($ranges) < \App\Modules\Catalog\Data\OfferAccess::MAX_SLOTS)
                                            <button type="button" wire:click="addSlot" class="justify-self-start rounded-sm border border-dashed border-line-control px-3 py-2 text-[13px] font-bold hover:border-ink">{{ $ranges === [] ? $t('limit_hours') : $t('add_slot') }}</button>
                                        @endif
                                        @if ($multi && ! $o->allBranches)
                                            <div class="grid gap-1.5 border-t border-line pt-3">
                                                <label for="offer-visits" class="text-[14px] font-bold">{{ $t('visits_title') }}</label>
                                                <p class="text-[13px] text-ink-muted">{{ $t('visits_hint') }}</p>
                                                <input id="offer-visits" type="number" min="0" max="31" wire:model="visits" class="{{ $input }} !w-24">
                                            </div>
                                        @endif
                                        <div class="grid gap-1.5 border-t border-line pt-3">
                                            <label for="offer-guests" class="text-[14px] font-bold">{{ $t('guests_title') }}</label>
                                            <p class="text-[13px] text-ink-muted">{{ $t('guests_hint') }}</p>
                                            <input id="offer-guests" type="number" min="0" max="10" wire:model="guests" class="{{ $input }} !w-24">
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <x-ui.button type="submit" variant="dark" wire:loading.attr="disabled" wire:target="saveOffer">{{ $t('save') }}</x-ui.button>
                                            <x-ui.button type="button" variant="secondary" wire:click="cancelOffer">{{ $t('cancel') }}</x-ui.button>
                                        </div>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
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
