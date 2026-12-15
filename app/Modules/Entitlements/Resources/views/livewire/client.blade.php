{{-- Abonnements de la fiche client : la frise (avant, en cours, en pause, déjà payé, venues), le
     détail de celui qu'on touche et ses gestes, les carnets et leurs séances, puis l'historique
     replié. « Entrée » note une venue sans carte. --}}
@php
    $S = \App\Modules\Entitlements\Enums\EntitlementStatus::class;
    $t = fn (string $key, array $replace = []): string => __('entitlements::entitlements.timeline.'.$key, $replace);
    $day = fn ($d): string => $d->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
    $short = fn ($d): string => $d->settings(['locale' => $locale])->isoFormat('D MMM');
    $wday = fn ($d): string => $d->settings(['locale' => $locale])->isoFormat('ddd D MMM');
    $btn = 'ng-press inline-flex h-10 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 text-sm font-bold hover:border-ink';
    $isCurrent = fn ($e): bool => $e->cancelled_at === null && ! ($e->countsSessions() && $e->isExhausted())
        && in_array($e->statusOn($todayFor($e->branch_id)), [$S::Active, $S::Paused, $S::Scheduled], true);
    $en = fn (string $key, array $replace = []): string => __('entitlements::entitlements.entries.'.$key, $replace);
    $hm = fn ($at): string => $at->format('H:i');
    $past = $entitlements->reject($isCurrent)->values();
    $segTone = [
        'past' => 'bg-line text-ink [--ng-halo:var(--ng-line)]',
        'current' => 'bg-brand text-on-brand [--ng-halo:var(--ng-brand)]',
        'paused' => 'bg-brand text-on-brand [--ng-halo:var(--ng-brand)]',
        'next' => 'border-2 border-brand bg-brand-soft text-ink [--ng-halo:var(--ng-brand-soft)]',
    ];
@endphp
<section aria-labelledby="ent-title" class="rounded-md border border-line bg-surface">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-4 py-3 sm:px-5">
        <h2 id="ent-title" class="me-auto text-lg font-extrabold">{{ $t('title') }}</h2>
        @if ($frise && $frise['lanes'] !== [])
            <ul class="order-last flex basis-full flex-wrap items-center gap-x-3.5 gap-y-1 text-[12px] text-ink-muted md:order-none md:basis-auto" aria-label="{{ $t('legend') }}">
                <li class="flex items-center gap-1.5"><span class="h-2.5 w-4 rounded-[3px] bg-brand" aria-hidden="true"></span>{{ $t('legend_current') }}</li>
                <li class="flex items-center gap-1.5"><span class="h-2.5 w-4 rounded-[3px] border-2 border-brand bg-brand-soft" aria-hidden="true"></span>{{ $t('legend_next') }}</li>
                <li class="flex items-center gap-1.5"><span class="h-2.5 w-4 rounded-[3px] border border-line-control text-ink ng-hatch" aria-hidden="true"></span>{{ $t('legend_pause') }}</li>
                <li class="flex items-center gap-1.5"><span class="h-2.5 w-4 rounded-[3px] bg-line" aria-hidden="true"></span>{{ $t('legend_past') }}</li>
                @if ($frise['visits'] !== [])
                    <li class="flex items-center gap-1.5"><span class="h-3 w-0.5 rounded-full bg-ink" aria-hidden="true"></span>{{ $t('legend_visit') }}</li>
                @endif
            </ul>
        @endif
        @if ($enterable)
            {{-- Pas de carte sur lui : l'accueil note l'entrée ici, avec la même règle qu'au scan. --}}
            <button type="button" wire:click="enter" wire:loading.attr="disabled" title="{{ $en('desk.hint') }}"
                    class="ng-press inline-flex h-10 items-center gap-1.5 rounded-sm bg-brand px-3.5 text-sm font-bold text-on-brand hover:bg-brand-strong">
                <x-ui.icon name="log-in" :size="16" />{{ $en('desk.enter') }}
            </button>
        @endif
    </div>
    @if ($last)
        @php
            $lastUndo = $last->undoable() && $canEnter;
            $lastText = match (true) {
                $last->undoneAt !== null => $last->counted ? $en('desk.undone_session') : $en('desk.undone'),
                $last->repeat => $en('desk.repeat', ['time' => $hm($last->enteredAt->setTimezone($zone))]),
                $last->counted => $en('desk.counted', ['session' => (int) $last->session, 'total' => (int) $last->sessionsTotal]),
                default => $en('desk.entered'),
            };
        @endphp
        <div wire:key="last-{{ $last->id }}" role="status" @class(['mx-4 mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-sm border px-3 py-2.5 sm:mx-5',
                'border-success bg-success-soft' => $last->undoneAt === null,
                'border-line bg-surface-sunken' => $last->undoneAt !== null])>
            <x-ui.icon :name="$last->undoneAt === null ? 'log-in' : 'undo-2'" :size="18" @class(['shrink-0', 'text-success' => $last->undoneAt === null]) />
            <p class="min-w-0 text-sm font-bold">{{ $lastText }}@if ($last->counted && $last->undoneAt === null && $last->sessionsLeft !== null)<span class="font-semibold text-ink-muted"> · {{ trans_choice('entitlements::entitlements.entries.left', $last->sessionsLeft, ['count' => $last->sessionsLeft]) }}</span>@endif</p>
            @if ($lastUndo)
                <button type="button" wire:click="undoEntry('{{ $last->id }}')" class="ng-press ms-auto inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 py-1 text-sm font-bold hover:border-ink">
                    <x-ui.icon name="undo-2" :size="15" />{{ $en('desk.undo', ['time' => $hm($last->undoUntil->setTimezone($zone))]) }}
                </button>
            @endif
        </div>
    @endif
    @if ($error !== '')
        <div class="px-4 pt-4 sm:px-5"><x-ui.alert tone="danger">{{ $error }}</x-ui.alert></div>
    @endif
    @if ($done !== '')
        {{-- Jours offerts : la nouvelle fin, et le message prêt pour prévenir le client. --}}
        <div role="status" class="mx-4 mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-sm border border-success bg-success-soft px-3 py-2.5 sm:mx-5">
            <x-ui.icon :name="$doneOpen !== null ? 'arrow-right-left' : 'gift'" :size="18" class="shrink-0 text-success" />
            <p class="min-w-0 flex-1 text-sm font-bold">{{ $done }}</p>
            <div class="flex flex-wrap gap-2">
                @if ($doneOpen !== null)
                    <a href="{{ $doneOpen }}" wire:navigate class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm bg-ink px-3 py-1 text-sm font-bold text-ink-inverse"><x-ui.icon name="user" :size="15" />{{ __('entitlements::entitlements.transfer.open') }}</a>
                @endif
                @if ($doneLink !== null)
                    <a href="{{ $doneLink }}" target="_blank" rel="noopener" class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm bg-ink px-3 py-1 text-sm font-bold text-ink-inverse"><x-ui.icon name="message-circle" :size="15" />{{ __('entitlements::entitlements.gift.tell') }}</a>
                @endif
                <button type="button" wire:click="dismissDone" class="ng-press inline-flex min-h-9 items-center rounded-sm border border-line-control bg-surface px-3 py-1 text-sm font-bold hover:border-ink">{{ __('entitlements::entitlements.requests.ok') }}</button>
            </div>
        </div>
    @endif

    @if ($blocked)
        {{-- Accès bloqué : le scan refuse partout, les jours continuent de compter. --}}
        <div role="status" class="mx-4 mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-sm border border-danger bg-danger-soft px-3 py-2.5 sm:mx-5">
            <x-ui.icon name="ban" :size="18" class="shrink-0 text-danger" />
            {{-- Base de 14rem : au téléphone, le bouton passe dessous au lieu d'écraser le texte. --}}
            <div class="min-w-0 grow basis-56">
                <p class="text-sm font-extrabold text-danger">{{ __('entitlements::entitlements.block.banner', ['reason' => $blocked['reason']]) }}</p>
                <p class="text-[13px] text-ink">{{ $blocked['by'] !== null ? __('entitlements::entitlements.block.banner_by', ['who' => $blocked['by'], 'date' => $blocked['on'], 'branch' => $blocked['branch']]) : __('entitlements::entitlements.block.banner_on', ['date' => $blocked['on'], 'branch' => $blocked['branch']]) }} {{ __('entitlements::entitlements.block.days_count') }}</p>
            </div>
            @if ($canBlock)
                <button type="button" wire:click="unblock" wire:loading.attr="disabled" class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 py-1 text-sm font-bold hover:border-ink"><x-ui.icon name="play" :size="15" />{{ __('entitlements::entitlements.block.lift') }}</button>
            @endif
        </div>
    @endif

    @if ($frise === null)
        <p class="px-4 py-5 text-ink-muted sm:px-5">{{ $entitlements->isEmpty() ? __('entitlements::entitlements.panel.none') : __('entitlements::entitlements.panel.none_current') }}</p>
    @endif

    @if ($frise && $frise['lanes'] !== [])
        {{-- La frise : une ligne par abonnement qui en chevauche un autre ; aujourd'hui en trait noir. --}}
        <div class="overflow-x-auto px-4 pt-3 pb-1 sm:px-5">
            <div class="relative min-w-[34rem]">
                <div class="relative h-6 border-b border-line" aria-hidden="true">
                    @foreach ($frise['months'] as $m)
                        <span class="absolute top-0 bottom-0 border-l border-line pl-1.5 text-[11px] font-bold uppercase tracking-wider text-ink-muted" style="left: {{ $m['left'] }}%">{{ $m['label'] }}</span>
                    @endforeach
                </div>
                <div class="relative grid gap-1.5 py-2.5">
                    @foreach ($frise['lanes'] as $lane)
                        <div class="relative h-12">
                            @foreach ($lane as $seg)
                                @php
                                    $sel = $chosen?->public_id === $seg['id'];
                                    $range = $short($seg['from']).' → '.$short($seg['to']);
                                @endphp
                                <button type="button" wire:key="seg-{{ $seg['id'] }}" wire:click="select('{{ $seg['id'] }}')" aria-pressed="{{ $sel ? 'true' : 'false' }}"
                                        aria-label="{{ $t('segment', ['offer' => $seg['name'], 'from' => $day($seg['from']), 'to' => $day($seg['to']), 'state' => $t('state_'.$seg['state'])]) }}"
                                        @class(['ng-press absolute top-0 flex h-12 min-w-0 flex-col justify-center overflow-hidden rounded-sm px-2 text-left', $segTone[$seg['state']], 'ring-2 ring-ink ring-offset-2 ring-offset-surface' => $sel])
                                        style="left: {{ $seg['left'] }}%; width: {{ $seg['width'] }}%">
                                    @foreach ($seg['pauses'] as $p)
                                        <span class="pointer-events-none absolute inset-y-0 bg-surface/70 text-ink ng-hatch" style="left: {{ $p['left'] }}%; width: {{ $p['width'] }}%" aria-hidden="true"></span>
                                    @endforeach
                                    <span @class(['relative truncate text-[13px] font-extrabold leading-tight', 'ng-halo' => $seg['pauses'] !== []])>{{ $seg['name'] }}@if ($seg['state'] === 'next') · {{ $t('paid') }}@endif</span>
                                    <span @class(['relative truncate text-[12px] leading-tight', 'ng-halo font-semibold' => $seg['pauses'] !== [], 'opacity-85' => $seg['pauses'] === []])>{{ $range }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                    @if ($frise['visits'] !== [])
                        {{-- Les venues : un trait par jour où le client est entré. --}}
                        <div class="relative h-4" role="img" aria-label="{{ trans_choice('entitlements::entitlements.timeline.visits', count($frise['visits']), ['count' => count($frise['visits'])]) }}">
                            @foreach ($frise['visits'] as $v)
                                <span class="absolute top-0.5 h-3 w-0.5 -translate-x-1/2 rounded-full bg-ink/70" style="left: {{ $v['left'] }}%" title="{{ $wday($v['day']) }}"></span>
                            @endforeach
                        </div>
                    @endif
                    <span class="pointer-events-none absolute top-0 bottom-0 w-0.5 bg-ink" style="left: {{ $frise['today'] }}%" aria-hidden="true"></span>
                </div>
                <div class="relative h-6" aria-hidden="true">
                    <span class="absolute top-0 -translate-x-1/2 rounded-xs bg-ink px-1.5 py-0.5 text-[11px] font-bold whitespace-nowrap text-ink-inverse" style="left: {{ $frise['today'] }}%">{{ $t('today', ['date' => $short($todayFor($entitlements->first()->branch_id))]) }}</span>
                </div>
            </div>
        </div>
    @endif

    @if ($frise && $frise['passes'] !== [])
        {{-- Les carnets, à part : ils se consomment à l'entrée, pas au calendrier. --}}
        <div class="grid gap-2 px-4 pt-2 pb-3 sm:px-5">
            <p class="text-[12px] font-bold uppercase tracking-wider text-ink-muted">{{ $t('passes') }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($frise['passes'] as $pass)
                    @php
                        $sel = $chosen?->public_id === $pass->public_id;
                        $pLeft = (int) $pass->sessionsLeft();
                    @endphp
                    <button type="button" wire:key="pass-{{ $pass->public_id }}" wire:click="select('{{ $pass->public_id }}')" aria-pressed="{{ $sel ? 'true' : 'false' }}"
                            @class(['ng-press grid min-w-44 gap-0.5 rounded-sm border-2 px-3 py-2 text-left', 'border-ink bg-brand-soft/50' => $sel, 'border-line hover:border-line-control' => ! $sel])>
                        <span class="flex items-center gap-1.5 text-[14px] font-extrabold"><x-ui.icon name="ticket" :size="15" />{{ $pass->offer_name }}</span>
                        <span @class(['text-[13px] font-bold', 'text-warning' => $pLeft <= 2, 'text-ink' => $pLeft > 2])>{{ trans_choice('entitlements::entitlements.entries.left_of', $pLeft, ['count' => $pLeft, 'total' => (int) $pass->sessionsBought()]) }}</span>
                        <span class="text-[12px] text-ink-muted">{{ $pass->endsOn() ? $t('until', ['date' => $short($pass->endsOn())]) : $t('no_end') }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($chosen)
        @php
            $e = $chosen;
            $today = $todayFor($e->branch_id);
            $status = $e->statusOn($today);
            $ends = $e->endsOn();
            $pausing = $e->pauses->first(fn ($p) => $p->ends_on->gte($today));
            $mine = $currentBranch === null || $currentBranch === $e->branch_id;
            $live = in_array($status, [$S::Active, $S::Paused, $S::Scheduled], true);
            $total = $ends ? (int) $e->starts_on->diffInDays($ends) + 1 : null;
            $done = $total && in_array($status, [$S::Active, $S::Paused], true) ? min($total, (int) $e->starts_on->diffInDays($today) + 1) : 0;
            $remaining = $ends ? (int) $today->diffInDays($ends, false) + 1 : null;
            $nextPaid = $next !== null && $next->statusOn($todayFor($next->branch_id)) === $S::Scheduled;
        @endphp
        <div wire:key="detail-{{ $e->public_id }}" class="grid gap-3 border-t border-line bg-surface-sunken/40 px-4 py-4 sm:px-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="text-[17px] font-extrabold">{{ $e->offer_name }}</span>
                        <x-ui.badge :tone="$e->transferOut ? 'neutral' : $status->tone()">{{ $e->transferOut ? __('entitlements::entitlements.transfer.badge') : __('entitlements::entitlements.status.'.$status->value) }}</x-ui.badge>
                        @if ($blocked && $live)
                            <x-ui.badge tone="danger">{{ __('entitlements::entitlements.block.badge') }}</x-ui.badge>
                        @endif
                        @if ($e->all_branches)
                            <x-ui.badge tone="brand">{{ __('entitlements::entitlements.panel.all_branches') }}</x-ui.badge>
                        @endif
                    </p>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ $branches[$e->branch_id] ?? '' }} ·
                        {{ $ends ? __('entitlements::entitlements.panel.period', ['from' => $wday($e->starts_on), 'to' => $wday($ends)]) : __('entitlements::entitlements.panel.from', ['from' => $wday($e->starts_on)]) }}
                        @if ($e->countsSessions())
                            · {{ trans_choice('entitlements::entitlements.panel.sessions', (int) $e->sessionsBought(), ['count' => (int) $e->sessionsBought()]) }}
                        @endif
                        @if ($e->giftedDays() > 0)
                            · {{ trans_choice('entitlements::entitlements.gift.included', $e->giftedDays(), ['count' => $e->giftedDays()]) }}
                        @endif
                        @if ($e->closureDays() > 0)
                            · {{ trans_choice('entitlements::entitlements.closures.included', $e->closureDays(), ['count' => $e->closureDays()]) }}
                        @endif
                    </p>
                    <p class="mt-0.5 text-sm">
                        @if (isset($transfers[$e->id]) && $e->transferOut)
                            <span class="flex items-center gap-1.5 font-semibold"><x-ui.icon name="arrow-right-left" :size="14" />{{ $transfers[$e->id] }}</span>
                        @elseif ($e->cancelled_at)
                            <span class="text-ink-muted">{{ __('entitlements::entitlements.panel.cancelled', ['reason' => $e->cancel_reason]) }}</span>
                        @elseif ($status === $S::Scheduled)
                            @php $in = (int) $today->diffInDays($e->starts_on); @endphp
                            <span class="font-semibold">{{ trans_choice('entitlements::entitlements.timeline.starts_in', $in, ['count' => $in, 'date' => $wday($e->starts_on)]) }}</span>
                        @elseif ($status === $S::Paused && $pausing)
                            <span class="font-semibold">{{ $t('paused_until', ['date' => $wday($pausing->ends_on), 'back' => $wday($pausing->ends_on->addDay())]) }}</span>
                        @elseif ($status === $S::Active && $remaining !== null)
                            <span class="font-semibold">{{ trans_choice('entitlements::entitlements.timeline.left', $remaining, ['count' => $remaining]) }}</span>
                        @elseif ($status === $S::Expired && $ends)
                            <span class="text-ink-muted">{{ $t('ended', ['date' => $wday($ends)]) }}</span>
                        @endif
                        @if ($live && $e->kind === \App\Modules\Catalog\Enums\OfferKind::Membership)
                            <span class="text-ink-muted">· {{ $nextPaid ? $t('then_paid', ['offer' => $next->offer_name]) : $t('then_none') }}</span>
                        @endif
                    </p>
                    @if (isset($transfers[$e->id]) && $e->transferIn)
                        <p class="mt-0.5 flex items-center gap-1.5 text-[13px] text-ink-muted"><x-ui.icon name="arrow-right-left" :size="14" />{{ $transfers[$e->id] }}</p>
                    @endif
                    @if ($e->pausedDays() > 0)
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ trans_choice('entitlements::entitlements.panel.paused_days', $e->pausedDays(), ['count' => $e->pausedDays()]) }} : {{ $e->pauses->map(fn ($p) => $short($p->starts_on).' → '.$short($p->ends_on).($p->medical ? ' ('.__('entitlements::entitlements.pause.medical_short').')' : ($p->reason_code ? ' ('.$p->reason_code->label().')' : '')))->implode(', ') }}</p>
                    @endif
                    @if (! $e->countsSessions() && in_array($status, [$S::Active, $S::Paused, $S::Expired], true))
                        @php $came = $e->entries->reject(fn ($x) => $x->isUndone()); @endphp
                        <p class="mt-0.5 flex items-center gap-1.5 text-[13px] text-ink-muted"><x-ui.icon name="log-in" :size="14" />{{ trans_choice('entitlements::entitlements.entries.visits', $came->count(), ['count' => $came->count()]) }}@if ($came->isNotEmpty()) · {{ $en('last_visit', ['date' => $wday($local($came->first()))]) }}@endif</p>
                    @endif
                </div>

                @php $transferable = $canTransfer && in_array($e->kind, [\App\Modules\Catalog\Enums\OfferKind::Membership, \App\Modules\Catalog\Enums\OfferKind::Pass], true); @endphp
                @if ($live && (($mine && ($canPause || $canCancel || $canGift)) || ($canBlock && ! $blocked) || $transferable))
                    <div class="flex flex-wrap gap-2">
                        @if ($mine)
                        @if ($canPause && $status === $S::Scheduled)
                            <button type="button" wire:click="startToday('{{ $e->public_id }}')" class="{{ $btn }}"><x-ui.icon name="play" :size="15" />{{ __('entitlements::entitlements.actions.start_today') }}</button>
                        @endif
                        @if ($canPause && $e->isPausable())
                            @if ($pausing)
                                <button type="button" wire:click="resume('{{ $e->public_id }}')" class="{{ $btn }}"><x-ui.icon name="refresh-cw" :size="15" />{{ $pausing->starts_on->gt($today) ? __('entitlements::entitlements.actions.cancel_pause') : __('entitlements::entitlements.actions.resume') }}</button>
                            @else
                                <button type="button" wire:click="open('{{ $e->public_id }}', 'pause')" class="{{ $btn }}"><x-ui.icon name="pause" :size="15" />{{ __('entitlements::entitlements.actions.pause') }}</button>
                            @endif
                        @endif
                        @if ($canGift && $e->kind === \App\Modules\Catalog\Enums\OfferKind::Membership && $ends !== null)
                            <button type="button" wire:click="open('{{ $e->public_id }}', 'gift')" class="{{ $btn }}"><x-ui.icon name="gift" :size="15" />{{ __('entitlements::entitlements.gift.action') }}</button>
                        @endif
                        @if ($canCancel)
                            <button type="button" wire:click="open('{{ $e->public_id }}', 'cancel')" class="{{ $btn }} text-danger hover:border-danger"><x-ui.icon name="circle-x" :size="15" />{{ __('entitlements::entitlements.actions.cancel') }}</button>
                        @endif
                        @endif
                        @if ($transferable)
                            <button type="button" x-on:click="$dispatch('transfer-open', { id: '{{ $e->public_id }}' })" class="{{ $btn }}"><x-ui.icon name="arrow-right-left" :size="15" />{{ __('entitlements::entitlements.transfer.action') }}</button>
                        @endif
                        @if ($canBlock && ! $blocked)
                            <button type="button" wire:click="toggleBlock" aria-expanded="{{ $blockAsk ? 'true' : 'false' }}" aria-controls="block-ask" class="{{ $btn }} text-danger hover:border-danger"><x-ui.icon name="ban" :size="15" />{{ __('entitlements::entitlements.block.action') }}</button>
                        @endif
                    </div>
                @endif
            </div>

            @if ($blockAsk && $canBlock && ! $blocked && $live)
                {{-- Un motif choisi bloque tout de suite ; « Débloquer » le défait. --}}
                <div id="block-ask" class="grid gap-2.5 rounded-sm border border-danger/40 bg-surface px-3.5 py-3">
                    <p class="text-[15px] font-extrabold">{{ $firstName !== '' ? __('entitlements::entitlements.block.ask', ['name' => $firstName]) : __('entitlements::entitlements.block.ask_plain') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($blockReasons as $r)
                            <button type="button" wire:key="block-{{ $r->value }}" wire:click="block('{{ $r->value }}')" wire:loading.attr="disabled" class="ng-press inline-flex min-h-10 items-center rounded-sm border border-line-control bg-surface px-3 py-1.5 text-sm font-bold hover:border-danger hover:text-danger">{{ $r->label() }}</button>
                        @endforeach
                        <button type="button" wire:click="toggleBlock" class="ng-press inline-flex min-h-10 items-center rounded-sm px-3 py-1.5 text-sm font-semibold text-ink-muted hover:text-ink">{{ __('entitlements::entitlements.block.keep') }}</button>
                    </div>
                    <p class="text-[13px] text-ink-muted">{{ __('entitlements::entitlements.block.hint') }}</p>
                </div>
            @endif

            @if ($e->countsSessions())
                @php
                    $bought = (int) $e->sessionsBought();
                    $sLeft = (int) $e->sessionsLeft();
                    $used = $e->entries->filter(fn ($x) => $x->counted)->values();
                    $rank = $used->reject(fn ($x) => $x->isUndone())->sortBy([['entered_at', 'asc'], ['id', 'asc']])->values()->pluck('id')->flip();
                @endphp
                {{-- Les séances du carnet : orange = restantes, gris = utilisées ; puis chaque séance, annulable. --}}
                <div class="grid gap-3">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        @if ($bought <= 30)
                            <span class="flex flex-wrap gap-1" role="img" aria-label="{{ trans_choice('entitlements::entitlements.entries.dots', $sLeft, ['count' => $sLeft, 'total' => $bought]) }}">
                                @for ($i = 0; $i < $bought; $i++)
                                    <span @class(['size-3.5 rounded-full border-2', 'border-line bg-line' => $i < $bought - $sLeft, 'border-brand-ink bg-brand' => $i >= $bought - $sLeft])></span>
                                @endfor
                            </span>
                        @endif
                        <span @class(['text-[15px] font-extrabold', 'text-danger' => $sLeft === 0, 'text-warning' => $sLeft > 0 && $sLeft <= 2])>{{ trans_choice('entitlements::entitlements.entries.left_of', $sLeft, ['count' => $sLeft, 'total' => $bought]) }}</span>
                    </div>
                    @if ($used->isEmpty())
                        <p class="text-sm text-ink-muted">{{ $en('none_yet') }}</p>
                    @else
                        {{-- Les 5 dernières séances ; les plus anciennes sous un repli. --}}
                        @foreach ([$used->take(5), $used->slice(5)] as $part => $rows)
                            @continue($rows->isEmpty())
                            @if ($part === 1)
                                <details wire:ignore.self class="group" @if ($openAction === 'undo' && $rows->contains('public_id', $openId)) open @endif>
                                    <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-sm font-semibold text-brand-ink">
                                        <x-ui.icon name="chevron-right" :size="16" class="transition-transform group-open:rotate-90" />{{ trans_choice('entitlements::entitlements.entries.earlier', $rows->count(), ['count' => $rows->count()]) }}
                                    </summary>
                            @endif
                            <ul @class(['divide-y divide-line rounded-sm border border-line bg-surface', 'mt-2' => $part === 1]) aria-label="{{ $en('sessions_title') }}">
                                @foreach ($rows as $u)
                                    @php
                                        $at = $local($u);
                                        $undone = $u->isUndone();
                                        $soon = ! $undone && now()->lte($u->undoUntil());
                                        $sameBranch = $currentBranch === null || $currentBranch === $u->branch_id;
                                    @endphp
                                    <li wire:key="use-{{ $u->public_id }}" class="grid gap-2 px-3 py-2.5">
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                            <span @class(['text-sm font-bold', 'text-ink-muted line-through' => $undone])>{{ $undone ? $en('row_given_back') : $en('row_session', ['n' => $rank[$u->id] + 1]) }}</span>
                                            <span class="text-sm text-ink-muted">{{ $en('row_at', ['date' => $wday($at), 'time' => $hm($at)]) }} · {{ $branches[$u->branch_id] ?? '' }} · {{ $en('source.'.$u->source->value) }}</span>
                                            @if (! $undone && $sameBranch && (($soon && $canEnter) || (! $soon && $canUndoLate)))
                                                <button type="button" wire:click="undoEntry('{{ $u->public_id }}')" class="ng-press ms-auto inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 py-1 text-sm font-bold hover:border-ink">
                                                    <x-ui.icon name="undo-2" :size="15" />{{ $soon ? $en('undo_now') : $en('give_back') }}
                                                </button>
                                            @endif
                                        </div>
                                        @if ($undone && $u->undo_reason)
                                            <p class="text-[13px] text-ink-muted">{{ $u->undo_reason }}</p>
                                        @endif
                                        @if ($openId === $u->public_id && $openAction === 'undo')
                                            <form wire:submit="undoEntry('{{ $u->public_id }}')" class="grid gap-3 rounded-sm border border-line bg-surface-sunken/50 p-3">
                                                <x-ui.input name="reason" wire:model="reason" :label="$en('give_back_reason')" :hint="$en('give_back_hint')" />
                                                <div class="flex flex-wrap gap-3">
                                                    <x-ui.button type="submit">{{ $en('confirm_give_back') }}</x-ui.button>
                                                    <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                                                </div>
                                            </form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($part === 1)
                                </details>
                            @endif
                        @endforeach
                    @endif
                </div>
            @endif

            @if ($total && $done > 0 && ! $e->countsSessions())
                {{-- Où en est l'abonnement : jours écoulés sur la durée, orange dans la dernière semaine. --}}
                <div class="h-2 max-w-md overflow-hidden rounded-full bg-line" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-label="{{ __('entitlements::entitlements.panel.progress', ['done' => $done, 'total' => $total]) }}">
                    <div @class(['h-full rounded-full', 'bg-warning' => $remaining !== null && $remaining <= 7, 'bg-brand' => $remaining === null || $remaining > 7]) style="width: {{ max(2, (int) round($done * 100 / $total)) }}%"></div>
                </div>
            @endif

            @if ($openId === $e->public_id && $openAction === 'start')
                <div role="alert" class="grid gap-3 rounded-sm border border-danger bg-danger-soft p-4">
                    <p class="text-sm font-bold text-danger">{{ trans_choice('entitlements::entitlements.timeline.start_lost', $lostIfStart, ['count' => $lostIfStart]) }}</p>
                    <div class="flex flex-wrap gap-3">
                        <x-ui.button type="button" variant="danger" wire:click="startToday('{{ $e->public_id }}', true)">{{ $t('start_anyway') }}</x-ui.button>
                        <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                    </div>
                </div>
            @endif
            @if ($openId === $e->public_id && $openAction === 'cancel')
                <form wire:submit="cancel" class="grid gap-3 rounded-sm border border-line bg-surface p-4">
                    <x-ui.input name="reason" wire:model="reason" :label="__('entitlements::entitlements.cancel.reason')" :hint="__('entitlements::entitlements.cancel.hint')" />
                    <div class="flex gap-3">
                        <x-ui.button type="submit" variant="danger">{{ __('entitlements::entitlements.actions.confirm_cancel') }}</x-ui.button>
                        <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    @if ($past->isNotEmpty())
        <details class="group border-t border-line">
            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold text-brand-ink hover:bg-surface-sunken/60 sm:px-5">
                <x-ui.icon name="chevron-right" :size="16" class="transition-transform group-open:rotate-90" />{{ trans_choice('entitlements::entitlements.panel.past', $past->count(), ['count' => $past->count()]) }}
            </summary>
            <ul class="divide-y divide-line border-t border-line">
                @foreach ($past as $p)
                    @php $pStatus = $p->statusOn($todayFor($p->branch_id)); @endphp
                    <li wire:key="past-{{ $p->public_id }}">
                        <button type="button" wire:click="select('{{ $p->public_id }}')" class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-left text-sm hover:bg-surface-sunken/60 sm:px-5">
                            <span class="font-semibold">{{ $p->offer_name }}</span>
                            <span class="text-ink-muted">{{ $p->endsOn() ? __('entitlements::entitlements.panel.period', ['from' => $day($p->starts_on), 'to' => $day($p->endsOn())]) : __('entitlements::entitlements.panel.from', ['from' => $day($p->starts_on)]) }}</span>
                            <x-ui.badge :tone="$p->transferOut ? 'neutral' : $pStatus->tone()">{{ $p->transferOut ? __('entitlements::entitlements.transfer.badge') : __('entitlements::entitlements.status.'.$pStatus->value) }}</x-ui.badge>
                            @if (isset($transfers[$p->id]))<span class="basis-full text-[13px] text-ink-muted">{{ $transfers[$p->id] }}</span>
                            @elseif ($p->cancelled_at)<span class="basis-full text-[13px] text-ink-muted">{{ __('entitlements::entitlements.panel.cancelled', ['reason' => $p->cancel_reason]) }}</span>@endif
                        </button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($drawer)
        {{-- Tiroir « Mettre en pause » : à droite sur ordinateur, en bas sur téléphone. Les règles de la
             succursale s'appliquent seules ; ce qui change (ou pourquoi c'est impossible) se lit avant
             de confirmer. --}}
        @php
            $d = $drawer;
            $p = fn (string $key, array $replace = []): string => __('entitlements::entitlements.pause.'.$key, $replace);
            $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
            $on = 'border-ink bg-ink text-ink-inverse';
            $off = 'border-line-control bg-surface hover:border-ink';
            $r = $d['rules'];
            // Une date ne se coupe pas en fin de ligne (« 17 / déc. »).
            $nb = fn (string $text): string => str_replace(' ', "\u{00A0}", $text);
        @endphp
        <div wire:key="pause-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="pause-title" x-on:keydown.escape.window="$wire.close()">
            <form wire:submit="pause" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="pause-title" class="text-xl font-extrabold">{{ $p('title') }}</h2>
                        <p class="mt-0.5 truncate text-[13px] text-ink-muted">{{ $d['right']->offer_name }} · {{ $d['branch'] }}</p>
                    </div>
                    <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('entitlements::entitlements.actions.close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $p('from') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['today', 'tomorrow', 'date'] as $from)
                                <button type="button" wire:click="$set('pauseFrom', '{{ $from }}')" aria-pressed="{{ $pauseFrom === $from ? 'true' : 'false' }}" class="{{ $chip }} {{ $pauseFrom === $from ? $on : $off }}">{{ $p('from_'.$from) }}</button>
                            @endforeach
                        </div>
                        @if ($pauseFrom === 'date')
                            <input type="date" wire:model.live="pauseStart" min="{{ $d['today']->toDateString() }}" aria-label="{{ $p('from_date') }}"
                                   class="h-11 w-full max-w-56 rounded-sm border border-line-control bg-surface px-3 text-base">
                        @else
                            <p class="text-[13px] text-ink-muted">{{ $wday($d['start']) }}</p>
                        @endif
                    </fieldset>

                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $p('why') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($reasons as $why)
                                <button type="button" wire:click="$set('pauseWhy', '{{ $why->value }}')" aria-pressed="{{ $pauseWhy === $why->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $pauseWhy === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                            @endforeach
                        </div>
                        @if ($pauseWhy === 'health' && $r->medical)
                            @if ($d['medical'])
                                <p class="flex items-start gap-2 text-[13px] font-semibold text-success"><x-ui.icon name="circle-check" :size="16" class="mt-0.5 shrink-0" />{{ $p('certificate', ['date' => $short($d['certificate']), 'max' => $r->medicalMax]) }}</p>
                            @elseif (! $d['canException'])
                                <p class="text-[13px] text-ink-muted">{{ $p('ask_manager') }}</p>
                            @else
                                <p class="text-[13px] text-ink-muted">{{ $p('need_certificate') }}</p>
                            @endif
                        @endif
                    </fieldset>

                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $p('days') }}</legend>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach ($d['lengths'] as $n)
                                <button type="button" wire:click="$set('pauseDays', '{{ $n }}')" aria-pressed="{{ $d['days'] === $n ? 'true' : 'false' }}" class="{{ $chip }} {{ $d['days'] === $n ? $on : $off }}">{{ trans_choice('entitlements::entitlements.pause.days_chip', $n, ['count' => $n]) }}</button>
                            @endforeach
                            <label class="flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-sm focus-within:border-ink">
                                <span class="text-ink-muted">{{ $p('days_other') }}</span>
                                <input type="number" inputmode="numeric" min="1" max="365" wire:model.live.debounce.400ms="pauseDays" class="w-14 [appearance:textfield] bg-transparent text-right font-bold tabular-nums outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                            </label>
                        </div>
                        <p class="text-[13px] text-ink-muted">{{ $d['medical'] ? $p('rule_medical', ['max' => $r->medicalMax]) : ($r->onePerMonth ? $p('rule_month', ['branch' => $d['branch'], 'min' => $r->min, 'max' => $r->max]) : $p('rule', ['branch' => $d['branch'], 'min' => $r->min, 'max' => $r->max])) }}</p>
                    </fieldset>

                    <x-ui.input name="reason" wire:model="reason" :label="$p('detail')" maxlength="255" />

                    @if ($d['refusal'] !== null)
                        <div role="alert" class="grid gap-1 rounded-sm border border-danger/40 bg-danger-soft p-4 text-[14px] text-danger">
                            <p class="font-extrabold">{{ $p('blocked') }}</p>
                            <p>{{ $d['refusal'] }}</p>
                        </div>
                    @elseif ($d['preview'] !== null)
                        @php $v = $d['preview']; @endphp
                        <div class="grid gap-1.5 rounded-sm border border-line bg-surface-sunken/50 p-4 text-[14px]" aria-live="polite">
                            <p class="font-extrabold">{{ $p('changes') }}</p>
                            <ul class="grid list-disc gap-1 pl-5 text-ink-muted marker:text-line-control">
                                <li>{{ $p('back', ['date' => $nb($wday($v['back']))]) }}</li>
                                @if ($v['newEnd'] !== null)
                                    <li>{{ $p('ends', ['offer' => $d['right']->offer_name, 'date' => $nb($wday($v['newEnd'])), 'old' => $nb($short($v['oldEnd']))]) }}</li>
                                @endif
                                @forelse ($v['shifted'] as $f)
                                    <li>{{ $p('shifted', ['offer' => $f['name'], 'from' => $nb($short($f['from'])), 'to' => $f['to'] ? $nb($short($f['to'])) : '…']) }}</li>
                                @empty
                                    <li>{{ $p('no_loss') }}</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                    @error('pauseDays') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    @error('pauseStart') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line px-5 py-4">
                    <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                    <x-ui.button type="submit" :disabled="$d['refusal'] !== null || $d['days'] < 1">{{ trans_choice('entitlements::entitlements.pause.confirm', max(1, $d['days']), ['count' => max(1, $d['days'])]) }}</x-ui.button>
                </div>
            </form>
        </div>
    @endif

    @if ($giftDrawer)
        @include('entitlements::livewire.client-gift-drawer', ['g' => $giftDrawer])
    @endif

    @if ($canTransfer)
        <livewire:entitlements.client-transfer :person-id="$personId" wire:key="transfer-{{ $personId }}" />
    @endif
</section>
