{{--
    « Mon abonnement » sur le téléphone du client (page de sa carte, sans compte) : abonnement en
    cours, jours restants, déjà payé ensuite, carnets, renouvellement en ligne et demande de pause
    (feuilles du bas).
--}}
@php
    // Une date abrégée en fin de phrase (« 31 déc. ») garde un seul point.
    $m = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.member.'.$key, $replace)) ?? '';
    // Dates sans coupure (« jeu. 17 déc. » reste sur une ligne).
    $d = fn (?\Carbon\CarbonImmutable $day, string $format = 'ddd D MMM'): string => $day === null ? '' : str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($format));
    $card = 'grid gap-3 rounded-[16px] border border-line bg-surface p-4';
    $chip = 'ng-press inline-flex min-h-11 items-center rounded-full border px-4 text-[15px] font-bold aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-ink-inverse border-line-control bg-surface text-ink';
    $branchOf = fn ($right): string => $right->all_branches ? $m('all_branches') : ($branches[$right->branch_id] ?? '');
    $pending = $request?->isPending() === true;
@endphp
<div class="grid gap-4">
    {{-- Retour de la page de paiement d'un renouvellement. --}}
    @if ($returned !== null)
        @if ($returned->paid)
            @php
                $startsDay = $returned->startsOn !== null ? \Carbon\CarbonImmutable::parse($returned->startsOn) : null;
                $startsToday = $startsDay !== null && $membership !== null && $startsDay->isSameDay($membership['today']);
            @endphp
            <div role="status" class="flex items-start gap-2.5 rounded-[12px] bg-success-soft px-3.5 py-3 text-success">
                <x-ui.icon name="check" :size="20" :stroke="2.25" class="mt-0.5 shrink-0" />
                <div class="grid min-w-0 flex-1 gap-0.5 text-[15px] leading-snug">
                    <p class="font-extrabold">{{ $m('renew_paid') }}</p>
                    <p class="font-semibold">{{ match (true) {
                        $startsDay === null => $m('renew_paid_desk'),
                        $startsToday => $m('renew_paid_today', ['offer' => $returned->offerName]),
                        default => $m('renew_paid_from', ['offer' => $returned->offerName, 'date' => $d($startsDay)]),
                    } }}</p>
                    @if ($returned->email !== '')
                        <p class="text-[13px] break-all">{{ $m('renew_mailed', ['email' => $returned->email]) }}</p>
                    @endif
                </div>
                <button type="button" wire:click="dismissRenewal" x-on:click="history.replaceState(null, '', location.pathname)"
                        class="ng-press -me-1 -mt-1 grid size-9 shrink-0 place-items-center rounded-sm" aria-label="{{ $m('close') }}"><x-ui.icon name="x" :size="18" /></button>
            </div>
        @else
            {{-- La confirmation du fournisseur peut arriver quelques secondes après le retour. --}}
            <div role="status" wire:poll.5s class="flex items-start gap-2.5 rounded-[12px] bg-warning-soft px-3.5 py-3 text-warning">
                <x-ui.icon name="clock" :size="20" class="mt-0.5 shrink-0" />
                <div class="grid min-w-0 flex-1 gap-1 text-[15px] leading-snug">
                    <p class="font-extrabold">{{ $m('renew_waiting') }}</p>
                    <p class="text-[14px] text-ink">{{ $m('renew_waiting_hint') }}</p>
                    @if ($returned->payUrl !== null)
                        <p><a href="{{ $returned->payUrl }}" class="text-[14px] font-bold text-ink underline underline-offset-2">{{ $m('renew_resume', ['amount' => $returned->amount->format($locale)]) }}</a></p>
                    @endif
                </div>
            </div>
        @endif
    @endif

    @if ($membership !== null)
        @php
            $right = $membership['right'];
            $state = $membership['state'];
            $ends = $right->endsOn();
            $pause = $membership['pause'];
            $pill = match (true) {
                $pending && in_array($state, ['active', 'paused'], true) => ['bg-warning-soft text-warning', $m('state.requested')],
                $state === 'active' => ['bg-success-soft text-success', $m('state.active')],
                $state === 'paused' => ['bg-info-soft text-info', $m('state.paused')],
                $state === 'scheduled' => ['bg-surface-sunken text-ink-muted', $m('state.scheduled')],
                default => ['bg-danger-soft text-danger', $m('state.ended')],
            };
            $nextDays = array_sum(array_map(fn ($e): int => $e->endsOn() === null ? 0 : (int) $e->starts_on->diffInDays($e->endsOn()) + 1, $membership['next']));
        @endphp
        <section aria-labelledby="member-title" class="{{ $card }}">
            <div class="flex items-center gap-2">
                <h2 id="member-title" class="me-auto text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('title') }}</h2>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[13px] font-bold {{ $pill[0] }}"><span aria-hidden="true" class="size-1.5 rounded-full bg-current"></span>{{ $pill[1] }}</span>
            </div>
            <div>
                <p class="text-[20px] leading-tight font-extrabold break-words">{{ $right->offer_name }}</p>
                <p class="mt-0.5 text-[14px] text-ink-muted">
                    {{ $branchOf($right) }} ·
                    @switch($state)
                        @case('scheduled') {{ $m('line_scheduled', ['from' => $d($right->starts_on), 'to' => $d($ends)]) }} @break
                        @case('ended') {{ $m('line_ended', ['date' => $d($ends)]) }} @break
                        @default {{ $ends === null ? $m('line_open') : $m('line_until', ['date' => $d($ends)]) }}
                    @endswitch
                </p>
            </div>

            @if ($membership['left'] !== null)
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="text-[52px] leading-[.9] font-extrabold ng-condensed ng-tabular">{{ $membership['left'] }}</span>
                    <span class="text-[16px] font-bold">{{ trans_choice('entitlements::entitlements.member.left', $membership['left']) }}</span>
                    <span class="ms-auto text-[13px] text-ink-muted">{{ $state === 'paused' ? $m('left_after_pause') : $m('left_today') }}</span>
                </div>
                {{-- Déjà passé, ce qui reste, et ce qui est déjà payé ensuite. --}}
                <div aria-hidden="true" class="flex h-3.5 gap-[3px]">
                    @if ($membership['used'] > 0)
                        <span class="min-w-1.5 rounded-s-[4px] bg-[#d6d2c9]" style="flex: {{ $membership['used'] }}"></span>
                    @endif
                    <span @class(['min-w-2 bg-brand', 'rounded-s-[4px]' => $membership['used'] === 0, 'rounded-e-[4px]' => $nextDays === 0, $state === 'paused' ? 'opacity-50' : '']) style="flex: {{ max(1, $membership['left']) }}"></span>
                    @if ($nextDays > 0)
                        <span class="min-w-2 rounded-e-[4px] border-[1.5px] border-brand bg-brand-soft" style="flex: {{ $nextDays }}"></span>
                    @endif
                </div>
            @endif

            @if ($state === 'paused' && $pause !== null)
                <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="pause" :size="18" class="mt-0.5 shrink-0 text-info" /><span>{{ $m('paused_until', ['to' => $d($pause->ends_on), 'back' => $d($pause->ends_on->addDay())]) }}</span></p>
            @elseif ($pause !== null && $state === 'active')
                <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="pause" :size="18" class="mt-0.5 shrink-0 text-ink-muted" /><span>{{ $m('pause_planned', ['from' => $d($pause->starts_on), 'to' => $d($pause->ends_on)]) }}</span></p>
            @endif

            {{-- Fermeture exceptionnelle de la salle : les jours rendus (à cet abonnement ou à ceux déjà payés ensuite), tant qu'elle est récente ou à venir. --}}
            @if ($state !== 'ended')
                @foreach (collect([$right, ...$membership['next']])->flatMap(fn ($e) => $e->closureRights)->filter(fn ($given) => $given->closure->ends_on->gte($membership['today']->subDays(30))) as $given)
                    <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="calendar-x" :size="18" class="mt-0.5 shrink-0 text-ink-muted" /><span>{{ trans_choice('entitlements::entitlements.member.closure', $given->days, ['count' => $given->days, 'dates' => \App\Modules\Entitlements\Actions\CloseBranch::dates($given->closure)]) }}</span></p>
                @endforeach
            @endif

            @foreach ($membership['next'] as $next)
                <p class="text-[14px]"><b>{{ $m('next', ['offer' => $next->offer_name]) }}</b> {{ $m('next_dates', ['from' => $d($next->starts_on, 'D MMM'), 'to' => $d($next->endsOn(), 'D MMM')]) }}</p>
            @endforeach

            @if ($state === 'ended')
                <p class="text-[14px] text-ink-muted">{{ $renew !== null ? $m('ended_hint_renew') : $m('ended_hint') }}</p>
            @elseif ($state === 'active' && $membership['next'] === [] && $membership['left'] !== null && $membership['left'] <= 7)
                <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="calendar-clock" :size="18" class="mt-0.5 shrink-0 text-brand-ink" /><span>{{ $renew !== null ? $m('ending_hint_renew') : $m('ending_hint') }}</span></p>
            @endif

            @if ($request !== null)
                @if ($pending)
                    <div role="status" class="flex items-start gap-2.5 rounded-[10px] bg-warning-soft px-3 py-2.5" x-data="{ sure: false }">
                        <x-ui.icon name="clock" :size="18" class="mt-0.5 shrink-0 text-warning" />
                        <div class="grid min-w-0 flex-1 gap-1.5 text-[14px] leading-snug">
                            <p><b>{{ $m('requested') }}</b> {{ $m('requested_dates', ['from' => $d($request->starts_on, 'D MMM'), 'to' => $d($request->endsOn(), 'D MMM')]) }} {{ $m('requested_wait') }}</p>
                            <p x-show="! sure"><button type="button" x-on:click="sure = true" class="font-bold underline underline-offset-2">{{ $m('withdraw') }}</button></p>
                            <p x-cloak x-show="sure" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span>{{ $m('withdraw_sure') }}</span>
                                <button type="button" wire:click="withdraw" class="font-bold underline underline-offset-2">{{ $m('withdraw_yes') }}</button>
                                <button type="button" x-on:click="sure = false" class="font-bold text-ink-muted">{{ $m('withdraw_no') }}</button>
                            </p>
                        </div>
                    </div>
                @elseif ($request->accepted === true)
                    <p role="status" class="flex items-start gap-2.5 rounded-[10px] bg-success-soft px-3 py-2.5 text-[14px] leading-snug text-success">
                        <x-ui.icon name="check" :size="18" class="mt-0.5 shrink-0" />
                        <span><b>{{ $m('accepted') }}</b> {{ $requestPause !== null
                            ? $m('accepted_dates', ['from' => $d($requestPause->starts_on, 'D MMM'), 'to' => $d($requestPause->ends_on, 'D MMM'), 'back' => $d($requestPause->ends_on->addDay())])
                            : $m('accepted_gone') }}</span>
                    </p>
                @else
                    <p role="status" class="flex items-start gap-2.5 rounded-[10px] bg-surface-sunken px-3 py-2.5 text-[14px] leading-snug">
                        <x-ui.icon name="circle-x" :size="18" class="mt-0.5 shrink-0 text-ink-muted" />
                        <span><b>{{ $m('refused') }}</b> {{ $m('refused_why', ['why' => $request->refusal ?? '']) }}</span>
                    </p>
                @endif
            @endif

            @if ($renew !== null)
                <button type="button" wire:click="openRenewal" class="ng-press flex min-h-[54px] items-center justify-center gap-2 rounded-[10px] bg-brand px-4 text-[17px] font-extrabold text-on-brand">
                    <x-ui.icon name="repeat" :size="20" />{{ $renew['today']->isSameDay($renew['startsOn']) ? $m('renew_now') : $m('renew') }}
                </button>
            @endif

            @if ($askable)
                <button type="button" wire:click="ask" class="ng-press flex min-h-[50px] items-center justify-center gap-2 rounded-[10px] border border-line-control bg-surface px-4 text-[16px] font-bold">
                    <x-ui.icon name="pause" :size="18" />{{ $m('ask') }}
                </button>
            @endif
        </section>
    @endif

    @foreach ($passes as $pass)
        @php
            $bought = (int) $pass->sessionsBought();
            $leftSessions = (int) $pass->sessionsLeft();
        @endphp
        <section aria-label="{{ $pass->offer_name }}" class="{{ $card }}">
            <div class="flex items-center gap-2">
                <h2 class="me-auto text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('pass_title') }}</h2>
                @if ($leftSessions === 0)
                    <span class="rounded-full bg-danger-soft px-2.5 py-1 text-[13px] font-bold text-danger">{{ $m('pass_empty') }}</span>
                @endif
            </div>
            <p class="text-[20px] leading-tight font-extrabold break-words">{{ $pass->offer_name }}</p>
            <div class="flex flex-wrap items-baseline gap-x-2">
                <span class="text-[44px] leading-[.9] font-extrabold ng-condensed ng-tabular">{{ $leftSessions }}</span>
                <span class="text-[16px] font-bold">{{ trans_choice('entitlements::entitlements.member.sessions_left', $leftSessions) }}</span>
                <span class="ms-auto text-[13px] text-ink-muted">{{ $m('sessions_of', ['count' => $bought]) }}</span>
            </div>
            @if ($bought > 0 && $bought <= 30)
                <div aria-hidden="true" class="flex flex-wrap gap-1">
                    @for ($i = 0; $i < $bought; $i++)
                        <span @class(['size-3.5 rounded-full', 'bg-[#d6d2c9]' => $i < $bought - $leftSessions, 'border-2 border-brand bg-brand-soft' => $i >= $bought - $leftSessions])></span>
                    @endfor
                </div>
            @endif
            @if ($leftSessions === 0)
                <p class="text-[14px] text-ink-muted">{{ $m('pass_empty_hint') }}</p>
            @elseif ($pass->endsOn() !== null)
                <p class="text-[14px] text-ink-muted">{{ $m('pass_until', ['date' => $d($pass->endsOn())]) }}</p>
            @endif
        </section>
    @endforeach

    @if ($membership === null && $passes === [])
        <section class="{{ $card }}">
            <h2 class="text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('title') }}</h2>
            <p class="text-[16px] font-bold">{{ $m('none') }}</p>
            <p class="text-[14px] text-ink-muted">{{ $m('none_hint') }}</p>
        </section>
    @endif

    {{-- Feuille « Renouveler » : durée, dates, paiement en ligne. --}}
    @if ($renewSheet !== null)
        @php
            $picked = $renewSheet['picked'];
        @endphp
        <div class="fixed inset-0 z-50 flex flex-col justify-end bg-scrim" wire:key="renew-sheet" x-data x-on:keydown.escape.window="$wire.close()">
            <button type="button" class="flex-1 cursor-default" tabindex="-1" aria-hidden="true" wire:click="close"></button>
            <section role="dialog" aria-modal="true" aria-labelledby="renew-title" x-trap.noscroll="true"
                     class="mx-auto grid max-h-[92dvh] w-full max-w-md gap-4 overflow-y-auto rounded-t-[18px] bg-surface px-[18px] pt-2.5 pb-[max(18px,env(safe-area-inset-bottom))] shadow-sheet">
                <span aria-hidden="true" class="mx-auto h-1 w-10 rounded-full bg-[#d6d2c9]"></span>
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <h2 id="renew-title" class="text-[22px] font-extrabold ng-condensed">{{ $m('renew_title') }}</h2>
                        <p class="text-[14px] text-ink-muted break-words">{{ $picked->offer->offerName !== '' ? $picked->offer->offerName : $picked->offer->name }}</p>
                    </div>
                    <button type="button" wire:click="close" class="ng-press grid size-11 place-items-center rounded-sm" aria-label="{{ $m('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <div role="radiogroup" aria-labelledby="renew-title" class="grid gap-2">
                    @foreach ($renewSheet['rows'] as $row)
                        @php
                            $q = $row['quote'];
                            $on = $q->offer->publicId === $picked->offer->publicId;
                        @endphp
                        <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="$set('pick', '{{ $q->offer->publicId }}')" wire:key="renew-{{ $q->offer->publicId }}"
                                @class(['ng-press flex min-h-[62px] items-center gap-3 rounded-[12px] border-2 px-3.5 py-2 text-start', 'border-ink bg-brand-soft' => $on, 'border-line-control bg-surface' => ! $on])>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[16px] font-extrabold">{{ $q->offer->durationLabel !== '' ? $q->offer->durationLabel : $q->offer->name }}</span>
                                @if ($row['perMonth'] !== null)
                                    <span class="block text-[13px] text-ink-muted">{{ $m('renew_per_month', ['amount' => $row['perMonth']->format($locale)]) }}</span>
                                @endif
                                @if ($q->isReduced())
                                    <span class="block text-[13px] font-semibold text-brand-ink">{{ $q->label }}</span>
                                @endif
                            </span>
                            <span class="shrink-0 text-end">
                                <span class="block text-[18px] font-extrabold ng-tabular">{{ $q->price->format($locale) }}</span>
                                @if ($q->isReduced() && $q->offer->price->greaterThan($q->price))
                                    <span class="block text-[12px] text-ink-muted line-through ng-tabular">{{ $q->offer->price->format($locale) }}</span>
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>

                <p class="flex items-start gap-2 rounded-[10px] bg-success-soft px-3 py-2.5 text-[14px] leading-snug font-semibold text-success">
                    <x-ui.icon name="calendar" :size="18" class="mt-0.5 shrink-0" />
                    <span>{{ $renewSheet['today'] ? $m('renew_starts_today') : $m('renew_starts', ['date' => $d($renewSheet['startsOn'])]) }}
                        @if ($renewSheet['endsOn'] !== null) {{ $m('renew_until', ['date' => $d($renewSheet['endsOn'])]) }} @endif</span>
                </p>

                @if ($error !== '')
                    <p role="alert" class="text-[14px] font-semibold text-danger">{{ $error }}</p>
                @endif

                <button type="button" wire:click="renew" wire:loading.attr="disabled" wire:target="renew"
                        class="ng-press flex min-h-[56px] items-center justify-center gap-2 rounded-[10px] bg-brand px-4 text-[17px] font-extrabold text-on-brand disabled:opacity-60">
                    <span wire:loading.remove wire:target="renew">{{ $m('renew_pay', ['amount' => $picked->price->format($locale)]) }}</span>
                    <span wire:loading wire:target="renew">{{ $m('renew_going') }}</span>
                </button>
                <p class="text-center text-[12px] leading-snug text-ink-muted">{{ $m('renew_how') }} {{ $email !== '' ? $m('renew_receipt_mail') : $m('renew_receipt_here') }}</p>
            </section>
        </div>
    @endif

    {{-- Feuille « Demander une pause ». --}}
    @if ($sheet !== null)
        @php
            $outcome = $sheet['outcome'];
            $refusal = $outcome['refusal'];
        @endphp
        <div class="fixed inset-0 z-50 flex flex-col justify-end bg-scrim" wire:key="pause-sheet" x-data x-on:keydown.escape.window="$wire.close()">
            <button type="button" class="flex-1 cursor-default" tabindex="-1" aria-hidden="true" wire:click="close"></button>
            <section role="dialog" aria-modal="true" aria-labelledby="sheet-title" x-trap.noscroll="true"
                     class="mx-auto grid max-h-[92dvh] w-full max-w-md gap-4 overflow-y-auto rounded-t-[18px] bg-surface px-[18px] pt-2.5 pb-[max(18px,env(safe-area-inset-bottom))] shadow-sheet">
                <span aria-hidden="true" class="mx-auto h-1 w-10 rounded-full bg-[#d6d2c9]"></span>
                <div class="flex items-center gap-2">
                    <h2 id="sheet-title" class="flex-1 text-[22px] font-extrabold ng-condensed">{{ $m('sheet_title') }}</h2>
                    <button type="button" wire:click="close" class="ng-press grid size-11 place-items-center rounded-sm" aria-label="{{ $m('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('from') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($sheet['starts'] as $key => $day)
                            <button type="button" wire:click="$set('from', '{{ $key }}')" aria-pressed="{{ $key === $sheet['from'] ? 'true' : 'false' }}" class="{{ $chip }}">
                                {{ $key === $sheet['tomorrow'] ? $m('tomorrow') : \Illuminate\Support\Str::ucfirst($d($day)) }}
                            </button>
                        @endforeach
                    </div>
                    @if ($sheet['inNext'])
                        <p class="text-[13px] text-ink-muted">{{ $m('in_next', ['offer' => $sheet['right']->offer_name]) }}</p>
                    @endif
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('during') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($sheet['lengths'] as $n)
                            <button type="button" wire:click="$set('days', '{{ $n }}')" aria-pressed="{{ $n === $sheet['days'] ? 'true' : 'false' }}" class="{{ $chip }}">{{ trans_choice('entitlements::entitlements.pause.days_chip', $n, ['count' => $n]) }}</button>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-[13px] font-extrabold tracking-[.06em] text-ink-muted uppercase">{{ $m('why') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($sheet['reasons'] as $reason)
                            <button type="button" wire:click="$set('why', '{{ $reason->value }}')" aria-pressed="{{ $reason->value === $why ? 'true' : 'false' }}" class="{{ $chip }}">{{ $reason->label() }}</button>
                        @endforeach
                    </div>
                    @if ($why === 'health' && $sheet['rules']->medical)
                        <p class="text-[13px] text-ink-muted">{{ $m('health_hint', ['max' => $sheet['rules']->max]) }}</p>
                    @endif
                </fieldset>

                @if ($refusal !== null)
                    <p role="alert" class="flex items-start gap-2 rounded-[10px] bg-danger-soft px-3 py-2.5 text-[14px] leading-snug font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="mt-0.5 shrink-0" />{{ $refusal }}</p>
                @else
                    <div class="grid gap-1 rounded-[10px] border border-line bg-ground px-3 py-2.5 text-[14px] leading-snug">
                        <p><b>{{ $m('back', ['date' => $d($outcome['back'])]) }}</b> {{ $outcome['newEnd'] !== null ? $m('new_end', ['offer' => $sheet['right']->offer_name, 'new' => $d($outcome['newEnd']), 'old' => $d($outcome['oldEnd'], 'D MMM')]) : '' }}</p>
                        @foreach ($outcome['shifted'] as $shifted)
                            <p class="text-ink-muted">{{ $m('shifted', ['offer' => $shifted['name'], 'from' => $d($shifted['from'], 'D MMM'), 'to' => $d($shifted['to'], 'D MMM')]) }}</p>
                        @endforeach
                    </div>
                @endif

                @if ($error !== '')
                    <p role="alert" class="text-[14px] font-semibold text-danger">{{ $error }}</p>
                @endif

                <button type="button" wire:click="send" wire:loading.attr="disabled" @disabled($refusal !== null || $sheet['phoneOff'])
                        class="ng-press min-h-[54px] rounded-[10px] bg-ink px-4 text-[16px] font-extrabold text-ink-inverse disabled:opacity-40">{{ $m('send') }}</button>
                <p class="text-center text-[12px] text-ink-muted">{{ $sheet['rules']->onePerMonth
                    ? $m('rules_month', ['min' => $sheet['rules']->min, 'max' => $sheet['rules']->max])
                    : $m('rules', ['min' => $sheet['rules']->min, 'max' => $sheet['rules']->max]) }}</p>
            </section>
        </div>
    @endif
</div>
