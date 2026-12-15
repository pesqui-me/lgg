{{-- Réglages › Abonnements (direction) : règles de pause, de renouvellement en ligne, de prévente, et qui est prévenu, par succursale. Chaque
     changement s'enregistre aussitôt. À droite, ce que l'accueil verra dans « Mettre en pause ». --}}
@php
    $t = fn (string $key, array $replace = []): string => __('entitlements::entitlements.rules.'.$key, $replace);
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink disabled:cursor-progress focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $section = 'grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5';
    $row = 'flex items-start gap-3.5 border-t border-line pt-4';
    $g = fn (string $key, array $replace = []): string => __('entitlements::entitlements.reminders.grid.'.$key, $replace);
    // Téléphone : le moment sur toute la largeur, les quatre cases dessous avec leur nom ; plus large : un tableau.
    $cols = 'grid grid-cols-4 gap-x-1 gap-y-1.5 sm:grid-cols-[minmax(0,1fr)_repeat(4,4.75rem)] sm:gap-y-0';
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @if ($branch !== null && (count($branches) > 1 || $others !== []))
            <div class="flex flex-col items-start gap-1.5 sm:items-end">
                @if (count($branches) > 1)
                    <div class="inline-flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5" role="group" aria-label="{{ $t('branch') }}">
                        @foreach ($branches as $b)
                            <button type="button" wire:click="pick({{ $b->id }})" aria-pressed="{{ $b->id === $branch->id ? 'true' : 'false' }}"
                                    @class(['ng-press min-h-10 rounded-[5px] px-3.5 text-sm font-bold', 'bg-ink text-ink-inverse' => $b->id === $branch->id, 'hover:bg-surface-sunken' => $b->id !== $branch->id])>{{ $b->name }}</button>
                        @endforeach
                    </div>
                @endif
                @if ($others !== [])
                    <button type="button" wire:click="copy" wire:loading.attr="disabled" wire:target="copy"
                            class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken disabled:opacity-60">
                        <x-ui.icon name="copy" :size="15" />{{ count($others) === 1 ? $t('copy_one', ['branch' => $others[0]->name]) : $t('copy_all') }}
                    </button>
                @endif
            </div>
        @endif
    </header>

    {{-- « Enregistré » : un message bref en bas de l'écran, qui ne fait pas bouger la page. --}}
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

    @if ($branch === null || $pause === null)
        <p class="rounded-md border border-line bg-surface p-6 text-ink-muted">{{ $t('no_branch') }}</p>
    @else
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="grid grid-cols-1 gap-4">
                <section aria-labelledby="rules-pauses" class="{{ $section }}">
                    <h2 id="rules-pauses" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="pause" :size="18" />{{ $t('pauses') }}</h2>
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-2">
                        <span class="basis-full text-[15px] font-bold">{{ $t('length') }}</span>
                        {{-- « de 7 » et « à 30 jours » restent groupés quand la ligne se coupe (téléphone). --}}
                        <span class="inline-flex items-center gap-2.5">
                            <span class="text-[15px]">{{ $t('from') }}</span>
                            @include('entitlements::livewire.rules-stepper', ['field' => 'min', 'value' => $pause->min, 'label' => $t('min_label'), 'floor' => 1, 'ceil' => $limit])
                        </span>
                        <span class="inline-flex items-center gap-2.5">
                            <span class="text-[15px]">{{ $t('to') }}</span>
                            @include('entitlements::livewire.rules-stepper', ['field' => 'max', 'value' => $pause->max, 'label' => $t('max_label'), 'floor' => 1, 'ceil' => $limit])
                            <span class="text-[15px]">{{ $t('days') }}</span>
                        </span>
                    </div>

                    <div class="{{ $row }}">
                        <div class="min-w-0 flex-1">
                            <p id="rules-month" class="text-[15px] font-bold">{{ $t('one_per_month') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('one_per_month_hint') }}</p>
                        </div>
                        <button type="button" role="switch" aria-checked="{{ $pause->onePerMonth ? 'true' : 'false' }}" aria-labelledby="rules-month"
                                wire:click="flip('onePerMonth')" wire:loading.attr="disabled" wire:target="flip" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                    </div>

                    <div class="{{ $row }}">
                        <div class="grid min-w-0 flex-1 gap-3">
                            <div>
                                <p id="rules-medical" class="text-[15px] font-bold">{{ $t('medical') }}</p>
                                <p class="text-[13px] text-ink-muted">{{ $t('medical_hint') }}</p>
                            </div>
                            @if ($pause->medical)
                                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-2">
                                    <span class="text-[15px]">{{ $t('medical_upto') }}</span>
                                    @include('entitlements::livewire.rules-stepper', ['field' => 'medicalMax', 'value' => $pause->medicalMax, 'label' => $t('medical_label'), 'floor' => $pause->max, 'ceil' => $limit])
                                    <span class="text-[15px]">{{ $t('days') }}</span>
                                </div>
                            @endif
                        </div>
                        <button type="button" role="switch" aria-checked="{{ $pause->medical ? 'true' : 'false' }}" aria-labelledby="rules-medical"
                                wire:click="flip('medical')" wire:loading.attr="disabled" wire:target="flip" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                    </div>

                    <div class="{{ $row }}">
                        <div class="min-w-0 flex-1">
                            <p id="rules-phone" class="text-[15px] font-bold">{{ $t('phone_requests') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('phone_requests_hint') }}</p>
                        </div>
                        <button type="button" role="switch" aria-checked="{{ $pause->phoneRequests ? 'true' : 'false' }}" aria-labelledby="rules-phone"
                                wire:click="flip('phoneRequests')" wire:loading.attr="disabled" wire:target="flip" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                    </div>
                </section>

                <section aria-labelledby="rules-renew" class="{{ $section }}">
                    <h2 id="rules-renew" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="repeat" :size="18" />{{ $t('renew') }}</h2>
                    <div class="flex items-start gap-3.5">
                        <div class="min-w-0 flex-1">
                            <p id="rules-renew-online" class="text-[15px] font-bold">{{ $t('renew_online') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $t('renew_online_hint') }}</p>
                        </div>
                        <button type="button" role="switch" aria-checked="{{ $renewOnline ? 'true' : 'false' }}" aria-labelledby="rules-renew-online"
                                wire:click="flip('renewOnline')" wire:loading.attr="disabled" wire:target="flip" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                    </div>
                    @if ($renewOnline && ! $paymentsOn)
                        <p class="-mt-1 flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2.5 text-[13px] font-semibold text-warning">
                            <x-ui.icon name="circle-alert" :size="16" class="mt-px shrink-0" />{{ $t('renew_no_payments') }}
                        </p>
                    @endif
                </section>

                <section aria-labelledby="rules-presale" class="{{ $section }}">
                    <h2 id="rules-presale" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="calendar-clock" :size="18" />{{ $t('presale') }}</h2>
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-2">
                        <span class="text-[15px] font-bold">{{ $t('presale_label') }}</span>
                        @include('entitlements::livewire.rules-stepper', ['field' => 'presale', 'value' => $presale, 'label' => $t('presale_aria'), 'floor' => 1, 'ceil' => $limit])
                        <span class="text-[15px]">{{ $t('presale_days') }}</span>
                    </div>
                    <p class="-mt-1 text-[13px] text-ink-muted">{{ $t('presale_hint') }}</p>
                </section>

                {{-- Ce que le gérant fait seul : les jours offerts jusqu'à la limite ; au-delà, la demande arrive à la direction. --}}
                <section aria-labelledby="rules-manager" class="{{ $section }}">
                    <h2 id="rules-manager" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="shield" :size="18" />{{ $t('manager') }}</h2>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="min-w-0 flex-[1_1_14rem]">
                            <p class="text-[15px] font-bold">{{ $t('gift') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $giftMax === 0 ? $t('gift_hint_none') : $t('gift_hint') }}</p>
                        </div>
                        <span class="inline-flex items-center gap-2.5">
                            @include('entitlements::livewire.rules-stepper', ['field' => 'gift', 'value' => $giftMax, 'label' => $t('gift_aria'), 'floor' => 0, 'ceil' => $giftLimit])
                            <span class="text-[15px]">{{ $t('gift_days') }}</span>
                        </span>
                    </div>
                    <ul class="grid gap-2 border-t border-line pt-4 text-[14px]">
                        <li class="flex items-start gap-2"><x-ui.icon name="check" :size="16" class="mt-0.5 shrink-0 text-success" />{{ $t('manager_can') }}</li>
                        <li class="flex items-start gap-2"><x-ui.icon name="lock" :size="16" class="mt-0.5 shrink-0 text-ink-muted" />{{ $t('manager_cannot') }}</li>
                    </ul>
                </section>
            </div>

            {{-- Ce que l'accueil voit, avec ces règles, dans le tiroir « Mettre en pause ». --}}
            <aside aria-labelledby="rules-preview" class="grid content-start gap-3 rounded-md border border-dashed border-line-control bg-surface-sunken/50 p-4 text-[14px] lg:sticky lg:top-4">
                <h2 id="rules-preview" class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $t('preview') }}</h2>
                <p class="font-extrabold">{{ __('entitlements::entitlements.pause.days') }}</p>
                <div class="flex flex-wrap gap-1.5" aria-hidden="true">
                    @foreach ($pause->lengths() as $n)
                        <span class="inline-flex min-h-8 items-center rounded-sm border border-line-control bg-surface px-2.5 text-[13px] font-bold">{{ trans_choice('entitlements::entitlements.pause.days_chip', $n, ['count' => $n]) }}</span>
                    @endforeach
                </div>
                <p class="text-[13px] text-ink-muted">{{ $pause->onePerMonth
                    ? __('entitlements::entitlements.pause.rule_month', ['branch' => $branch->name, 'min' => $pause->min, 'max' => $pause->max])
                    : __('entitlements::entitlements.pause.rule', ['branch' => $branch->name, 'min' => $pause->min, 'max' => $pause->max]) }}</p>
                @if ($pause->medical)
                    <p class="flex items-start gap-2 border-t border-line pt-3 text-[13px]"><x-ui.icon name="heart-pulse" :size="16" class="mt-0.5 shrink-0 text-ink-muted" />{{ __('entitlements::entitlements.pause.rule_medical', ['max' => $pause->medicalMax]) }}</p>
                @endif
                <p class="border-t border-line pt-3 text-[13px] text-ink-muted">{{ $t('preview_hint') }}</p>
            </aside>
        </div>

        {{-- Qui est prévenu, et quand : le client par e-mail, l'équipe dans NOGYM. Une case = un clic. --}}
        <section aria-labelledby="rules-who" class="{{ $section }}" x-data="{ sel: @js($grid[0]['row'] ?? '') }">
            <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                <div class="grid max-w-[70ch] gap-1">
                    <h2 id="rules-who" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="bell-ring" :size="18" />{{ $g('title') }}</h2>
                    <p class="text-[14px] text-ink-muted">{{ $g('intro') }}</p>
                </div>
                @if ($canAllRules)
                    <a href="{{ route('notifications.rules') }}" wire:navigate class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">
                        {{ $g('all_rules') }}<x-ui.icon name="arrow-right" :size="15" />
                    </a>
                @endif
            </div>
            <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div role="table" aria-labelledby="rules-who" class="grid min-w-0">
                    <div role="row" class="{{ $cols }} hidden items-end border-b border-line pb-2 text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted sm:grid">
                        <span role="columnheader" class="px-2">{{ $g('when') }}</span>
                        @foreach (\App\Modules\Entitlements\Queries\ReminderGrid::WHO as $who)
                            <span role="columnheader" class="text-center">{{ $g('who.'.$who) }}</span>
                        @endforeach
                    </div>
                    @foreach ($grid as $line)
                        <div role="row" wire:key="who-{{ $line['row'] }}" class="{{ $cols }} items-center rounded-sm border-b border-line py-2 sm:py-1.5"
                             :class="sel === @js($line['row']) ? 'bg-brand-soft/50' : ''">
                            <button type="button" role="rowheader" x-on:click="sel = @js($line['row'])" :aria-current="(sel === @js($line['row'])).toString()"
                                    class="col-span-4 min-h-11 rounded-sm px-2 py-1 text-left hover:bg-surface-sunken sm:col-span-1">
                                <span class="block text-[15px] font-bold leading-snug">{{ $g('rows.'.$line['row'].'.label') }}</span>
                                <span class="block text-[13px] text-ink-muted">{{ $g('rows.'.$line['row'].'.hint') }}</span>
                            </button>
                            @foreach ($line['state'] as $who => $on)
                                <span role="cell" class="flex flex-col items-center gap-0.5">
                                    @if ($on === null)
                                        <span class="inline-flex size-10 items-center justify-center text-ink-muted" title="{{ $g('no_client_short') }}">—<span class="sr-only">{{ $g('no_client_short') }}</span></span>
                                    @else
                                        <button type="button" wire:click="notify(@js($line['row']), @js($who))" x-on:click="sel = @js($line['row'])"
                                                aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                aria-label="{{ $g('who.'.$who) }} : {{ $g('rows.'.$line['row'].'.label') }}"
                                                title="{{ $on ? $g('cell_on') : $g('cell_off') }}"
                                                wire:loading.attr="disabled" wire:target="notify" @disabled($who !== 'client' && ! $canTeam)
                                                @class([
                                                    'ng-press inline-flex size-10 items-center justify-center rounded-full transition-colors disabled:cursor-not-allowed',
                                                    'bg-ink text-ink-inverse hover:bg-[#3a3a37]' => $on,
                                                    'border-[1.5px] border-dashed border-line-control text-ink-muted/0 hover:border-ink-muted hover:text-ink-muted' => ! $on,
                                                ])>
                                            <x-ui.icon :name="$who === 'client' ? 'mail' : 'check'" :size="16" :stroke="2" />
                                        </button>
                                    @endif
                                    <span class="text-[11px] font-semibold text-ink-muted sm:hidden" aria-hidden="true">{{ $g('who.'.$who) }}</span>
                                </span>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <div class="grid content-start gap-3 rounded-md border border-dashed border-line-control bg-surface-sunken/50 p-4 xl:sticky xl:top-4">
                    @foreach ($grid as $line)
                        <div wire:key="who-preview-{{ $line['row'] }}" x-show="sel === @js($line['row'])" @if (! $loop->first) x-cloak @endif class="grid gap-3">
                            <h3 class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $g('preview_title') }} · {{ $g('rows.'.$line['row'].'.label') }}</h3>
                            @if ($line['preview'] !== null && $line['state']['client'] === true)
                                @php($mail = $line['preview'])
                                <div class="grid gap-2 rounded-sm border border-line bg-surface p-3.5 text-[14px]">
                                    <p class="flex items-start gap-2 font-extrabold"><x-ui.icon name="mail" :size="16" class="mt-0.5 shrink-0" />{{ $mail->subject }}</p>
                                    <p>{{ $mail->greeting }}</p>
                                    @foreach ($mail->lines as $text)
                                        <p>{{ $text }}</p>
                                    @endforeach
                                    @if ($mail->button !== null)
                                        <span class="inline-flex w-fit items-center rounded-sm bg-ink px-3 py-1.5 text-[13px] font-bold text-ink-inverse">{{ $mail->button }}</span>
                                    @endif
                                    <p class="text-ink-muted">{{ $mail->sign }} {{ $mail->club }}</p>
                                </div>
                            @else
                                <p class="text-[14px] text-ink-muted">{{ $line['preview'] === null ? $g('no_client') : $g('client_off') }}</p>
                            @endif
                            <p class="text-[13px]"><span class="font-bold">{{ $g('good_to_know') }}</span> {{ $g('rows.'.$line['row'].'.note') }}</p>
                        </div>
                    @endforeach
                    <p class="border-t border-line pt-3 text-[13px] text-ink-muted">{{ $g('footer') }}</p>
                </div>
            </div>
        </section>

        {{-- Fermeture exceptionnelle : les jours rendus à tous les abonnés de la succursale choisie. --}}
        <livewire:entitlements.closures :branch-id="$branch->id" :key="'closures-'.$branch->id" />
    @endif
</div>
